<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\Prospect;
use App\Models\User;
use App\Support\InstallationBucket;
use App\Support\InstallationCode;
use App\Support\InstallationPresenter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

class InstallationService
{
    public function __construct(
        private readonly IpPoolService $ipPoolService,
        private readonly MikrotikRouterPppoeService $mikrotikPppoe,
        private readonly ProportionalInvoiceService $proportionalInvoice,
        private readonly ProspectService $prospectService,
        private readonly ClientOperationalCleanupService $cleanup,
        private readonly InstallationClientSyncService $clientSync,
    ) {}

    public function summary(?User $forUser = null): array
    {
        if ($forUser?->isTecnico()) {
            $stats = $this->summaryForTechnician($forUser);

            return [
                'pendientes_count' => $stats['pendientes'] + $stats['en_camino'] + $stats['en_proceso'],
                'items'            => [],
            ];
        }

        $solicitudes = Client::query()
            ->with([
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
            ])
            ->whereIn('estado', ['pendiente_instalacion', 'programada', 'en_proceso', 'instalada'])
            ->whereHas('installations', function ($q) {
                $q->whereNotIn('estado', ['finalizado', 'completado', 'observado']);
            })
            ->orderByDesc('created_at')
            ->get()
            ->filter(fn (Client $c) => InstallationBucket::matches(
                $c,
                $c->installations->first(),
                'solicitudes',
            ))
            ->values();

        return [
            'pendientes_count' => $solicitudes->count(),
            'items'            => $solicitudes->take(10)->map(fn (Client $c) => $this->formatListItem($c))->values(),
        ];
    }

    public function summaryForTechnician(User $technician): array
    {
        $today = Carbon::now('America/Lima')->toDateString();
        $base = $this->assignedInstallationQuery($technician);

        return [
            'asignadas_hoy'   => (clone $base)
                ->where(function (Builder $q) use ($today) {
                    $q->whereDate('fecha_programada_instalacion', $today)
                        ->orWhere(function (Builder $inner) use ($today) {
                            $inner->whereNull('fecha_programada_instalacion')->whereDate('fecha', $today);
                        });
                })
                ->count(),
            'pendientes'      => (clone $base)->where('estado', 'pendiente')->count(),
            'en_camino'       => (clone $base)->where('estado', 'en_camino')->count(),
            'en_proceso'      => (clone $base)->where('estado', 'en_proceso')->count(),
            'observadas'      => (clone $base)->where('estado', 'observado')->count(),
            'finalizadas_dia' => (clone $base)
                ->whereIn('estado', ['finalizado', 'completado'])
                ->where(function (Builder $q) use ($today) {
                    $q->whereDate('instalado_at', $today)
                        ->orWhere(function (Builder $inner) use ($today) {
                            $inner->whereNull('instalado_at')
                                ->whereDate('updated_at', $today)
                                ->where('estado', 'finalizado');
                        });
                })
                ->count(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function listForTechnician(User $technician, array $filters = []): array
    {
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));

        $query = Client::query()
            ->with([
                'router:id,name',
                'pppoePlan:id,nombre,precio_total',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
                'installations.finalizedBy:id,name',
            ])
            ->whereNotIn('estado', ['rechazada', 'cancelada', 'baja'])
            ->whereHas('installations', function (Builder $install) use ($technician) {
                $install->where('tecnico_id', $technician->id);
            });

        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $query->where(function (Builder $q) use ($like) {
                $q->where('nombres', 'ilike', $like)
                    ->orWhere('apellidos', 'ilike', $like)
                    ->orWhere('dni', 'ilike', $like)
                    ->orWhere('telefono_1', 'ilike', $like)
                    ->orWhere('direccion', 'ilike', $like)
                    ->orWhere('codigo', 'ilike', $like);
            });
        }

        return $query
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (Client $client) => $this->formatTechnicianListItem($client))
            ->values()
            ->all();
    }

    public function profileStatsForTechnician(User $technician): array
    {
        $today = Carbon::now('America/Lima');
        $monthStart = $today->copy()->startOfMonth();
        $base = $this->assignedInstallationQuery($technician);

        return [
            'total_asignadas' => (clone $base)->count(),
            'instaladas_mes'  => (clone $base)
                ->whereIn('estado', ['finalizado', 'completado'])
                ->where(function (Builder $q) use ($monthStart) {
                    $q->where('instalado_at', '>=', $monthStart)
                        ->orWhere(function (Builder $inner) use ($monthStart) {
                            $inner->whereNull('instalado_at')
                                ->where('updated_at', '>=', $monthStart)
                                ->whereIn('estado', ['finalizado', 'completado']);
                        });
                })
                ->count(),
            'activas' => (clone $base)
                ->whereIn('estado', ['pendiente', 'en_camino', 'en_proceso', 'observado'])
                ->count(),
            'resumen_dia' => $this->summaryForTechnician($technician),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function recentCompletedForTechnician(User $technician, int $limit = 10): array
    {
        $installations = Installation::query()
            ->where('tecnico_id', $technician->id)
            ->whereIn('estado', ['finalizado', 'completado'])
            ->with(['client.pppoePlan:id,nombre'])
            ->orderByDesc('instalado_at')
            ->orderByDesc('updated_at')
            ->limit($limit)
            ->get();

        return $installations
            ->map(function (Installation $installation) {
                $client = $installation->client;
                if (! $client) {
                    return null;
                }

                $codes = InstallationCode::resolveForClient($installation, $client);

                return [
                    'id'         => $installation->id,
                    'client_id'  => $client->id,
                    'cliente'    => $this->resolveClientFullName($client),
                    'codigo'     => $codes['codigo'],
                    'ot_code'    => $codes['ot_code'],
                    'plan'       => $client->pppoePlan?->nombre,
                    'instalado_at' => $installation->instalado_at?->toIso8601String(),
                ];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function showForUser(Client $client, User $user): array
    {
        $this->assertCanAccessClient($client, $user);

        return $this->show($client);
    }

    public function show(Client $client): array
    {
        $client->load([
            'router:id,name,host,port,is_active',
            'pppoePlan:id,nombre,perfil_mikrotik,precio_total,tecnologia',
            'ipPoolAddress:id,ip,estado',
            'installations' => fn ($q) => $q->latest('id')->limit(1),
            'installations.tecnico:id,name',
            'installations.finalizedBy:id,name',
        ]);

        return $this->formatDetail($client);
    }

    public function iniciar(Client $client, User $user): array
    {
        $this->assertCanAccessClient($client, $user);

        if (in_array($client->estado, ['activo', 'rechazada', 'cancelada'], true)) {
            throw new RuntimeException('Esta instalación no puede iniciarse en su estado actual.');
        }

        $installation = $client->installations()->latest('id')->first();
        if ($installation && in_array($installation->estado, ['finalizado', 'completado'], true)) {
            throw new RuntimeException('Esta instalación ya está en gestión técnica o finalizada.');
        }

        if ($installation?->estado === 'en_camino' && $user->isTecnico()) {
            return DB::transaction(function () use ($client, $installation, $user) {
                $installation->update([
                    'estado'     => 'en_proceso',
                    'tecnico_id' => $user->id,
                    'user_id'    => $user->id,
                ]);
                $client->update(['estado' => 'en_proceso']);

                return $this->formatDetail($client->fresh([
                    'router', 'pppoePlan', 'ipPoolAddress',
                    'installations' => fn ($q) => $q->latest('id')->limit(1),
                    'installations.tecnico:id,name',
                    'installations.finalizedBy:id,name',
                ]));
            });
        }

        if ($installation && in_array($installation->estado, ['en_camino', 'en_proceso'], true) && ! $user->isTecnico()) {
            throw new RuntimeException('Esta instalación ya está en gestión técnica o finalizada.');
        }

        if ($installation?->estado === 'en_proceso') {
            return $this->formatDetail($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
                'installations.finalizedBy:id,name',
            ]));
        }

        return DB::transaction(function () use ($client, $user) {
            $installation = $this->resolveInstallation($client, $user);

            $installation->update([
                'estado'     => 'en_proceso',
                'tecnico_id' => $user->isTecnico() ? $user->id : $installation->tecnico_id,
                'user_id'    => $user->id,
            ]);
            $client->update(['estado' => 'en_proceso']);

            return $this->formatDetail($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.user:id,name',
            ]));
        });
    }

    public function markEnCamino(Client $client, User $user): array
    {
        $this->assertCanAccessClient($client, $user);
        $installation = $this->getLatestInstallation($client);
        $this->assertStateTransition($installation, ['pendiente'], 'en_camino');

        $installation->update(['estado' => 'en_camino']);
        $client->update(['estado' => 'programada']);

        return $this->show($client->fresh([
            'router', 'pppoePlan', 'ipPoolAddress',
            'installations' => fn ($q) => $q->latest('id')->limit(1),
            'installations.tecnico:id,name',
            'installations.finalizedBy:id,name',
        ]));
    }

    public function markObservado(Client $client, User $user, string $motivo): array
    {
        $this->assertCanAccessClient($client, $user);
        $installation = $this->getLatestInstallation($client);

        if (in_array($installation->estado, ['finalizado', 'completado'], true)) {
            throw new RuntimeException('No se puede observar una instalación ya finalizada.');
        }

        $motivo = trim($motivo);
        if ($motivo === '') {
            throw new RuntimeException('El motivo de observación técnica es obligatorio.');
        }

        $wizard = $installation->wizard_data ?? [];
        $wizard['motivo_observacion_tecnica'] = $motivo;
        $wizard['observado_at'] = now()->toIso8601String();
        $wizard['observado_por_id'] = $user->id;
        $wizard['observado_por_nombre'] = $user->name;

        $installation->update([
            'estado'      => 'observado',
            'wizard_data' => $wizard,
        ]);

        return $this->show($client->fresh([
            'router', 'pppoePlan', 'ipPoolAddress',
            'installations' => fn ($q) => $q->latest('id')->limit(1),
            'installations.tecnico:id,name',
            'installations.finalizedBy:id,name',
        ]));
    }

    public function finalizarCampo(Client $client, User $user, array $data = []): array
    {
        $this->assertCanAccessClient($client, $user);
        $installation = $this->getLatestInstallation($client);
        $comentario = trim((string) ($data['comentario_final'] ?? $installation->comentario_final ?? ''));

        if ($installation->estado === 'finalizado') {
            $this->clientSync->onTechnicianFinalized($installation, $user);

            return $this->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
                'installations.finalizedBy:id,name',
            ]));
        }

        if ($comentario === '') {
            throw new RuntimeException('El comentario final del técnico es obligatorio.');
        }

        $this->assertStateTransition($installation, ['en_proceso'], 'finalizado');

        return DB::transaction(function () use ($client, $installation, $user, $comentario) {
            $wizard = $installation->wizard_data ?? [];
            $wizard['finalized_at'] = now()->toIso8601String();
            $wizard['finalized_by_id'] = $user->id;
            $wizard['finalized_by_nombre'] = $user->name;

            $now = now();

            $installation->update([
                'estado'           => 'finalizado',
                'comentario_final' => $comentario,
                'instalado_at'     => $now,
                'finalized_at'     => $now,
                'finalized_by_id'  => $user->id,
                'tecnico_id'       => $user->isTecnico() ? $user->id : $installation->tecnico_id,
                'user_id'          => $user->id,
                'wizard_data'      => $wizard,
            ]);

            $this->clientSync->onTechnicianFinalized($installation->fresh(), $user);

            return $this->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
                'installations.finalizedBy:id,name',
            ]));
        });
    }

    public function savePaso1(Client $client, array $data, ?User $user = null): array
    {
        if ($user) {
            $this->assertCanAccessClient($client, $user);
        }

        $installation = $this->getLatestInstallation($client);
        $wizard = $installation->wizard_data ?? [];
        $wizard['planta_externa'] = [
            'mufa'            => $data['mufa'] ?? null,
            'caja_nap'        => $data['caja_nap'] ?? null,
            'puerto'          => $data['puerto'] ?? null,
            'etiqueta_cliente' => $data['etiqueta_cliente'] ?? null,
        ];
        $installation->update(['wizard_data' => $wizard]);

        return $this->show($client);
    }

    public function savePaso2(Client $client, array $data, ?User $user = null): array
    {
        if ($user) {
            $this->assertCanAccessClient($client, $user);
        }

        if ($client->tecnologia === 'pppoe') {
            $usuario = $data['usuario_pppoe'] ?? $client->mikrotik_user;
            $password = $data['password_pppoe'] ?? $client->mikrotik_password;
            $perfil = $data['perfil_pppoe'] ?? $client->mikrotik_profile;
            $routerId = $data['router_id'] ?? $client->mikrotik_router_id;

            if (empty($usuario) || empty($password) || empty($perfil) || empty($routerId)) {
                throw new RuntimeException('Complete usuario, contraseña, perfil y router PPPoE.');
            }
        }

        return DB::transaction(function () use ($client, $data) {
            $installation = $this->getLatestInstallation($client);
            $wizard = $installation->wizard_data ?? [];
            $wizard['red_pppoe'] = $data;

            $clientUpdates = [];
            if (! empty($data['usuario_pppoe'])) {
                $clientUpdates['mikrotik_user'] = $data['usuario_pppoe'];
            }
            if (! empty($data['password_pppoe'])) {
                $clientUpdates['mikrotik_password'] = $data['password_pppoe'];
            }
            if (! empty($data['perfil_pppoe'])) {
                $clientUpdates['mikrotik_profile'] = $data['perfil_pppoe'];
            }
            if (! empty($data['ip_fija'])) {
                $clientUpdates['ip_address'] = $data['ip_fija'];
            }
            if (! empty($data['router_id'])) {
                $clientUpdates['mikrotik_router_id'] = $data['router_id'];
            }

            if ($clientUpdates) {
                $client->update($clientUpdates);
            }

            $installation->update(['wizard_data' => $wizard]);

            return $this->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
            ]));
        });
    }

    public function savePaso3(Client $client, array $data, ?User $user = null): array
    {
        if ($user) {
            $this->assertCanAccessClient($client, $user);
        }

        $installation = $this->getLatestInstallation($client);
        $wizard = $installation->wizard_data ?? [];
        $wizard['equipos'] = $data;
        $installation->update(['wizard_data' => $wizard]);

        return $this->show($client);
    }

    public function savePaso4(Client $client, array $data, ?User $user = null): array
    {
        if ($user) {
            $this->assertCanAccessClient($client, $user);
        }

        if (empty(trim((string) ($data['comentario_final'] ?? '')))) {
            throw new RuntimeException('El comentario final del técnico es obligatorio.');
        }

        $installation = $this->getLatestInstallation($client);
        $installation->update([
            'comentario_final'      => $data['comentario_final'],
            'latitud_instalacion'   => $data['latitud'] ?? null,
            'longitud_instalacion'  => $data['longitud'] ?? null,
            'codigo_informado'      => $data['codigo_informado'] ?? null,
            'fecha'                 => isset($data['fecha_instalacion'])
                ? $data['fecha_instalacion']
                : $installation->fecha,
            'hora_inicio'           => $data['hora_instalacion'] ?? $installation->hora_inicio,
        ]);

        return $this->show($client);
    }

    public function completar(Client $client, User $user): array
    {
        $client->load(['router', 'pppoePlan', 'ipPoolAddress']);
        $installation = $this->getLatestInstallation($client);

        if ($installation->estado === 'completado' && $client->estado === 'activo') {
            return $this->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress', 'billingCycle',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.user:id,name',
            ]));
        }

        if (empty(trim((string) $installation->comentario_final))) {
            throw new RuntimeException('El comentario final del técnico es obligatorio.');
        }

        if ($client->tecnologia === 'pppoe') {
            if (empty($client->mikrotik_user) || empty($client->mikrotik_password) || empty($client->mikrotik_profile)) {
                throw new RuntimeException('Complete usuario, contraseña y perfil PPPoE antes de finalizar.');
            }
            if (! $client->router) {
                throw new RuntimeException('No hay router asignado al cliente.');
            }
        }

        $pppoeComment = mb_strtoupper(trim($client->nombre_completo));

        return DB::transaction(function () use ($client, $installation, $user, $pppoeComment) {
            $installation->update(['error_mikrotik' => null]);
            $facturacion = null;

            try {
                if ($client->tecnologia === 'pppoe' && $client->router) {
                    if ($this->mikrotikPppoe->secretExists($client->router, $client->mikrotik_user)) {
                        $this->mikrotikPppoe->updatePppoeSecret(
                            $client->router,
                            $client->mikrotik_user,
                            $client->mikrotik_password,
                            $client->mikrotik_profile,
                            $client->ip_address,
                            $pppoeComment,
                        );
                    } else {
                        $this->mikrotikPppoe->createPppoeSecret(
                            $client->router,
                            $client->mikrotik_user,
                            $client->mikrotik_password,
                            $client->mikrotik_profile,
                            $client->ip_address,
                            $pppoeComment,
                        );
                    }
                }

                if ($client->ipPoolAddress && $client->ipPoolAddress->estado === 'reservado') {
                    $this->ipPoolService->ocupar($client->ipPoolAddress, [
                        'cliente_id'    => $client->id,
                        'usuario_pppoe' => $client->mikrotik_user,
                        'ocupado_por'   => $client->nombre_completo,
                        'notas'         => 'Instalación completada',
                    ]);
                }

                $installation->update([
                    'estado'       => 'completado',
                    'instalado_at' => now(),
                    'user_id'      => $user->id,
                    'error_mikrotik' => null,
                ]);

                $client->update([
                    'estado'          => 'activo',
                    'service_status'  => 'activo',
                ]);

                $fechaInstalacion = Carbon::parse($installation->fecha ?? now()->toDateString())->startOfDay();
                $facturacion = $this->proportionalInvoice->createOnInstallationComplete(
                    $client->fresh(['pppoePlan']),
                    $installation,
                    $fechaInstalacion,
                );

                $this->prospectService->markAsFinalizedForClient($client->fresh());
            } catch (\Throwable $e) {
                $installation->update([
                    'estado'         => 'en_proceso',
                    'error_mikrotik' => $e->getMessage(),
                ]);
                $client->update(['estado' => 'en_proceso']);

                throw new RuntimeException($e->getMessage());
            }

            $detail = $this->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress', 'billingCycle',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.user:id,name',
            ]));
            $detail['facturacion_proporcional'] = $facturacion;

            return $detail;
        });
    }

    public function eliminar(Client $client): void
    {
        $client->load(['ipPoolAddress', 'installations']);

        if ($this->isCompletedInstallation($client)) {
            throw new RuntimeException(
                'Esta instalación ya está completada. Para retirar el servicio use Clientes activos > Herramientas > Cancelar cliente o Eliminar sistema + MikroTik.'
            );
        }

        if (! $this->isDeletablePreInstalacion($client)) {
            throw new RuntimeException('Esta instalación no puede eliminarse desde este módulo.');
        }

        if ($client->ipPoolAddress) {
            $address = $client->ipPoolAddress;
            if ($address->estado === 'ocupado') {
                throw new RuntimeException('No se puede eliminar: la IP ya está ocupada por un servicio activo.');
            }
            if ($address->estado === 'reservado') {
                $this->ipPoolService->liberar($address);
            }
        }

        $this->cleanup->purgeClient($client->id);
    }

    public function programar(Client $client, User $user, array $data): array
    {
        if ($user->isTecnico()) {
            throw new AccessDeniedHttpException('Solo oficina puede programar instalaciones.');
        }

        if (in_array($client->estado, ['activo', 'rechazada', 'cancelada', 'baja'], true)) {
            throw new RuntimeException('Esta solicitud no puede programarse en su estado actual.');
        }

        $installation = $client->installations()->latest('id')->first();
        if ($installation && in_array($installation->estado, ['finalizado', 'completado'], true)) {
            throw new RuntimeException('Esta instalación ya está finalizada.');
        }

        return DB::transaction(function () use ($client, $user, $data, $installation) {
            $installation = $installation ?? $this->resolveInstallation($client, $user);
            $factibilidad = $data['factibilidad'] ?? 'pendiente';
            $updates = $this->schedulingUpdates($data);

            if (! empty($data['notas'])) {
                $updates['observacion_instalacion'] = trim((string) $data['notas']);
            }

            if ($factibilidad === 'no_factible') {
                $motivo = trim((string) ($data['notas'] ?? 'No factible'));
                $updates['observacion_instalacion'] = $motivo;
                $installation->update($updates);
                $client->update(['estado' => 'rechazada']);

                return $this->show($client->fresh([
                    'router', 'pppoePlan', 'ipPoolAddress',
                    'installations' => fn ($q) => $q->latest('id')->limit(1),
                    'installations.tecnico:id,name',
                    'installations.finalizedBy:id,name',
                ]));
            }

            if ($factibilidad === 'factible') {
                if (empty($data['fecha_programada_instalacion'])) {
                    throw new RuntimeException('Indique la fecha programada para marcar como factible.');
                }

                $installation->update(array_merge($updates, ['estado' => 'pendiente']));
                $client->update(['estado' => 'programada']);
            } else {
                $installation->update($updates);
            }

            return $this->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
                'installations.finalizedBy:id,name',
            ]));
        });
    }

    public function reprogramar(Client $client, User $user, array $data): array
    {
        if ($user->isTecnico()) {
            throw new AccessDeniedHttpException('Solo oficina puede reprogramar instalaciones.');
        }

        if (in_array($client->estado, ['activo', 'rechazada', 'cancelada', 'baja'], true)) {
            throw new RuntimeException('Esta solicitud no puede reprogramarse.');
        }

        $installation = $this->getLatestInstallation($client);
        if (! in_array($installation->estado, ['pendiente', 'en_camino'], true)) {
            throw new RuntimeException('Solo se pueden reprogramar instalaciones pendientes o en camino.');
        }

        return DB::transaction(function () use ($client, $data, $installation) {
            $updates = $this->schedulingUpdates($data);

            if (! empty($data['motivo'])) {
                $prev = trim((string) ($installation->observacion_instalacion ?? ''));
                $motivo = trim((string) $data['motivo']);
                $updates['observacion_instalacion'] = $prev !== ''
                    ? $prev . "\nReprogramación: " . $motivo
                    : 'Reprogramación: ' . $motivo;
            }

            $installation->update($updates);

            if ($client->estado === 'pendiente_instalacion') {
                $client->update(['estado' => 'programada']);
            }

            return $this->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
                'installations.finalizedBy:id,name',
            ]));
        });
    }

    public function rechazar(Client $client, User $user, string $motivo): array
    {
        if ($user->isTecnico()) {
            throw new AccessDeniedHttpException('Solo oficina puede rechazar solicitudes.');
        }

        if ($this->isCompletedInstallation($client)) {
            throw new RuntimeException('No se puede rechazar una instalación ya completada.');
        }

        if (in_array($client->estado, ['rechazada', 'cancelada', 'baja'], true)) {
            throw new RuntimeException('Esta solicitud ya está cerrada.');
        }

        return DB::transaction(function () use ($client, $motivo) {
            $installation = $this->getLatestInstallation($client);
            $prev = trim((string) ($installation->observacion_instalacion ?? ''));
            $installation->update([
                'observacion_instalacion' => $prev !== ''
                    ? $prev . "\nRechazada: " . $motivo
                    : 'Rechazada: ' . $motivo,
            ]);

            $this->liberarIpReservada($client);
            $client->update(['estado' => 'rechazada']);

            return $this->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
                'installations.finalizedBy:id,name',
            ]));
        });
    }

    public function cancelar(Client $client, User $user, ?string $motivo = null): array
    {
        if ($user->isTecnico()) {
            throw new AccessDeniedHttpException('Solo oficina puede cancelar solicitudes.');
        }

        if ($this->isCompletedInstallation($client)) {
            throw new RuntimeException('No se puede cancelar una instalación ya completada.');
        }

        if (in_array($client->estado, ['rechazada', 'cancelada', 'baja'], true)) {
            throw new RuntimeException('Esta solicitud ya está cerrada.');
        }

        return DB::transaction(function () use ($client, $motivo) {
            $installation = $this->getLatestInstallation($client);
            if ($motivo) {
                $prev = trim((string) ($installation->observacion_instalacion ?? ''));
                $installation->update([
                    'observacion_instalacion' => $prev !== ''
                        ? $prev . "\nCancelada: " . $motivo
                        : 'Cancelada: ' . $motivo,
                ]);
            }

            $this->liberarIpReservada($client);
            $client->update(['estado' => 'cancelada']);

            return $this->show($client->fresh([
                'router', 'pppoePlan', 'ipPoolAddress',
                'installations' => fn ($q) => $q->latest('id')->limit(1),
                'installations.tecnico:id,name',
                'installations.finalizedBy:id,name',
            ]));
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function schedulingUpdates(array $data): array
    {
        $updates = [];

        if (! empty($data['fecha_programada_instalacion'])) {
            $updates['fecha_programada_instalacion'] = $data['fecha_programada_instalacion'];
            $updates['fecha'] = $data['fecha_programada_instalacion'];
        }

        if (! empty($data['hora_inicio'])) {
            $updates['hora_inicio'] = strlen((string) $data['hora_inicio']) === 5
                ? $data['hora_inicio'] . ':00'
                : $data['hora_inicio'];
        }

        if (! empty($data['hora_fin'])) {
            $updates['hora_fin'] = strlen((string) $data['hora_fin']) === 5
                ? $data['hora_fin'] . ':00'
                : $data['hora_fin'];
        }

        if (array_key_exists('tecnico_id', $data) && $data['tecnico_id'] !== null && $data['tecnico_id'] !== '') {
            $updates['tecnico_id'] = (int) $data['tecnico_id'];
        }

        if (! empty($data['turno_instalacion'])) {
            $updates['turno_instalacion'] = $data['turno_instalacion'];
        }

        return $updates;
    }

    private function liberarIpReservada(Client $client): void
    {
        $client->loadMissing('ipPoolAddress');
        $address = $client->ipPoolAddress;

        if ($address && $address->estado === 'reservado') {
            $this->ipPoolService->liberar($address);
        }
    }

    private function isCompletedInstallation(Client $client): bool
    {
        if (in_array($client->estado, ['activo', 'instalada'], true)) {
            return true;
        }

        if ($client->service_status === 'activo') {
            return true;
        }

        $installation = $client->installations()->latest('id')->first();

        return $installation?->estado === 'completado';
    }

    private function isDeletablePreInstalacion(Client $client): bool
    {
        if ($this->isCompletedInstallation($client)) {
            return false;
        }

        return in_array($client->estado, [
            'pendiente_instalacion',
            'programada',
            'en_proceso',
            'rechazada',
            'cancelada',
        ], true);
    }

    private function resolveInstallation(Client $client, User $user): Installation
    {
        $installation = $client->installations()->latest('id')->first();

        if (! $installation) {
            $installation = Installation::create([
                'client_id'   => $client->id,
                'user_id'     => $user->id,
                'fecha'       => now()->toDateString(),
                'hora_inicio' => '09:00:00',
                'hora_fin'    => '11:00:00',
                'duracion'    => 2,
                'estado'      => 'pendiente',
            ]);
        }

        return $installation;
    }

    private function getLatestInstallation(Client $client): Installation
    {
        $installation = $client->installations()->latest('id')->first();
        if (! $installation) {
            throw new RuntimeException('No hay registro de instalación para este cliente.');
        }

        return $installation;
    }

    public function assertCanAccessClient(Client $client, User $user): void
    {
        if (! $user->isTecnico()) {
            return;
        }

        $installation = $client->installations()->latest('id')->first();

        if (! $installation || $installation->tecnico_id === null) {
            throw new AccessDeniedHttpException('Esta instalación no tiene técnico asignado.');
        }

        if ((int) $installation->tecnico_id !== (int) $user->id) {
            throw new AccessDeniedHttpException('Esta instalación no está asignada a usted.');
        }
    }

    public function assertCanAccessInstallation(Installation $installation, User $user): void
    {
        if (! $user->isTecnico()) {
            return;
        }

        if ($installation->tecnico_id === null) {
            throw new AccessDeniedHttpException('Esta instalación no tiene técnico asignado.');
        }

        if ((int) $installation->tecnico_id !== (int) $user->id) {
            throw new AccessDeniedHttpException('Esta instalación no está asignada a usted.');
        }
    }

    public static function scopeClientsForTechnician(Builder $query, User $technician): Builder
    {
        return $query->whereHas('installations', function (Builder $install) use ($technician) {
            $install->where('tecnico_id', $technician->id);
        });
    }

    private function assignedInstallationQuery(User $technician): Builder
    {
        return Installation::query()
            ->where('tecnico_id', $technician->id)
            ->whereHas('client', function (Builder $client) {
                $client->whereNotIn('estado', ['rechazada', 'cancelada', 'baja']);
            });
    }

    private function assertStateTransition(Installation $installation, array $fromStates, string $toState): void
    {
        if (! in_array($installation->estado, $fromStates, true)) {
            $actual = $installation->estado;
            throw new RuntimeException("No se puede cambiar de «{$actual}» a «{$toState}».");
        }
    }

    private function resolveClientFullName(Client $client): string
    {
        return trim($client->nombres . ' ' . ($client->apellidos ?? ''));
    }

    /**
     * @return array<string, mixed>
     */
    private function formatTechnicianListItem(Client $client): array
    {
        $installation = $client->installations->first();
        $prospect = Prospect::query()
            ->where('client_id', $client->id)
            ->whereNotNull('fecha_tentativa_instalacion')
            ->latest('id')
            ->first();

        $codes = InstallationCode::resolveForClient($installation, $client);

        return [
            'id'                         => $client->id,
            'codigo'                     => $codes['codigo'],
            'ot_code'                    => $codes['ot_code'],
            'nombre_razon_social'        => $this->resolveClientFullName($client),
            'tipo_documento'             => $client->tipo_documento,
            'documento'                  => $client->dni,
            'email'                      => $client->email,
            'telefono_1'                 => $client->telefono_1,
            'direccion'                  => $client->direccion,
            'distrito'                   => $client->distrito,
            'estado'                     => $client->estado,
            'service_status'             => $client->service_status,
            'tecnologia'                 => $client->tecnologia,
            'modo_cobro'                 => $client->modo_cobro,
            'precio_referencia'          => $client->precio_referencia ? (float) $client->precio_referencia : null,
            'usuario_pppoe'              => $client->mikrotik_user,
            'ip_address'                 => $client->ip_address,
            'router'                     => $client->router ? ['id' => $client->router->id, 'name' => $client->router->name] : null,
            'plan'                       => $client->pppoePlan ? [
                'id'     => $client->pppoePlan->id,
                'nombre' => $client->pppoePlan->nombre,
            ] : null,
            'installation'               => InstallationPresenter::embed($installation),
            'fecha_tentativa_ventas'     => $prospect?->fecha_tentativa_instalacion?->format('d/m/Y'),
            'fecha_tentativa_ventas_iso' => $prospect?->fecha_tentativa_instalacion?->toDateString(),
            'turno_tentativa_ventas'     => $prospect?->turno_tentativo_instalacion,
            'turno_tentativa_ventas_label' => Installation::turnoLabel($prospect?->turno_tentativo_instalacion),
            'created_at'                 => $client->created_at?->toIso8601String(),
        ];
    }

    private function formatListItem(Client $client): array
    {
        $installation = $client->installations->first();

        $codes = InstallationCode::resolveForClient($installation, $client);

        return [
            'id'                  => $client->id,
            'codigo'              => $codes['codigo'],
            'ot_code'             => $codes['ot_code'],
            'nombre_razon_social' => $this->resolveClientFullName($client),
            'documento'           => $client->dni,
            'estado'              => $client->estado,
            'programada'          => $installation?->fechaProgramada()?->toDateString(),
            'installation_estado' => $installation?->estado,
            'installation_estado_label' => $installation
                ? Installation::estadoOperativoLabel($installation->estado)
                : null,
            'hora_inicio'         => $installation && $installation->hora_inicio
                ? substr((string) $installation->hora_inicio, 0, 5)
                : null,
            'tecnico_id'          => $installation?->tecnico_id,
            'tecnico'             => $installation?->tecnico ? [
                'id'   => $installation->tecnico->id,
                'name' => $installation->tecnico->name,
            ] : null,
            'installation'        => $installation ? [
                'id'       => $installation->id,
                'estado'   => $installation->estado,
                'tecnico'  => $installation->tecnico ? [
                    'id'   => $installation->tecnico->id,
                    'name' => $installation->tecnico->name,
                ] : null,
            ] : null,
        ];
    }

    private function formatDetail(Client $client): array
    {
        $installation = $client->installations->first();
        $wizard = $installation?->wizard_data ?? [];
        $installationPayload = InstallationPresenter::embed($installation);

        $codes = InstallationCode::resolveForClient($installation, $client);

        return [
            'id'                  => $client->id,
            'codigo'              => $codes['codigo'],
            'ot_code'             => $codes['ot_code'],
            'nombre_razon_social' => $this->resolveClientFullName($client),
            'tipo_documento'      => $client->tipo_documento,
            'documento'           => $client->dni,
            'telefono_1'          => $client->telefono_1,
            'direccion'           => $client->direccion,
            'latitud'             => $client->latitud,
            'longitud'            => $client->longitud,
            'estado'              => $client->estado,
            'service_status'      => $client->service_status,
            'tecnologia'          => $client->tecnologia,
            'precio_referencia'   => $client->precio_referencia ? (float) $client->precio_referencia : null,
            'usuario_pppoe'       => $client->mikrotik_user,
            'password_pppoe'      => $client->mikrotik_password,
            'perfil_pppoe'        => $client->mikrotik_profile,
            'ip_address'          => $client->ip_address,
            'router'              => $client->router ? [
                'id'   => $client->router->id,
                'name' => $client->router->name,
            ] : null,
            'plan'                => $client->pppoePlan ? [
                'id'              => $client->pppoePlan->id,
                'nombre'          => $client->pppoePlan->nombre,
                'perfil_mikrotik' => $client->pppoePlan->perfil_mikrotik,
            ] : null,
            'ip_pool_address'     => $client->ipPoolAddress ? [
                'id'     => $client->ipPoolAddress->id,
                'ip'     => $client->ipPoolAddress->ip,
                'estado' => $client->ipPoolAddress->estado,
            ] : null,
            'installation'        => $installationPayload ? array_merge($installationPayload, [
                'latitud_instalacion'  => $installation->latitud_instalacion,
                'longitud_instalacion' => $installation->longitud_instalacion,
                'codigo_informado'     => $installation->codigo_informado,
                'error_mikrotik'       => $installation->error_mikrotik,
            ]) : null,
            'wizard'              => [
                'planta_externa' => $wizard['planta_externa'] ?? [],
                'red_pppoe'      => $wizard['red_pppoe'] ?? [],
                'equipos'        => $wizard['equipos'] ?? [],
            ],
        ];
    }
}
