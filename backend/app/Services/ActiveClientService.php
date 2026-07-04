<?php

namespace App\Services;

use App\Models\Client;
use App\Models\ClientActionLog;
use App\Models\Installation;
use App\Models\IpPool;
use App\Models\IpPoolAddress;
use App\Models\MikrotikRouter;
use App\Models\PppoePlan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class ActiveClientService
{
    public function __construct(
        private readonly IpPoolService $ipPoolService,
        private readonly MikrotikRouterPppoeService $mikrotik,
        private readonly ProportionalInvoiceService $proportionalInvoice,
        private readonly ClientOperationalCleanupService $cleanup,
        private readonly InstallationSmartoltService $smartolt,
    ) {}

    public function index(array $filters = []): array
    {
        $query = $this->baseQuery();

        if (! empty($filters['estado'])) {
            if ($filters['estado'] === 'service_activo') {
                $query->where('service_status', 'activo');
            } elseif ($filters['estado'] === 'service_suspendido') {
                $query->where('service_status', 'suspendido');
            } else {
                $query->where('estado', $filters['estado']);
            }
        }

        if (! empty($filters['search'])) {
            $q = '%' . trim($filters['search']) . '%';
            $query->where(function (Builder $sub) use ($q) {
                $sub->where('dni', 'ilike', $q)
                    ->orWhere('nombres', 'ilike', $q)
                    ->orWhere('apellidos', 'ilike', $q)
                    ->orWhere('telefono_1', 'ilike', $q)
                    ->orWhere('mikrotik_user', 'ilike', $q)
                    ->orWhere('ip_address', 'ilike', $q);
            });
        }

        if (! empty($filters['router_id'])) {
            $query->where('mikrotik_router_id', (int) $filters['router_id']);
        }

        if (! empty($filters['plan_id'])) {
            $query->where('pppoe_plan_id', (int) $filters['plan_id']);
        }

        if (! empty($filters['service_status'])) {
            $query->where('service_status', $filters['service_status']);
        }

        $clients = $query->orderByDesc('updated_at')->get();
        $debtByClient = $this->debtAmountsByClientIds($clients->pluck('id')->all());

        return $clients
            ->map(fn (Client $c) => $this->formatListItem($c, $debtByClient[$c->id] ?? 0.0))
            ->values()
            ->all();
    }

    public function conexiones(): array
    {
        $clients = $this->baseQuery()->get();
        $byRouter = $clients->groupBy('mikrotik_router_id');
        $routerActives = [];

        foreach ($byRouter as $routerId => $group) {
            if (! $routerId) {
                continue;
            }

            $router = MikrotikRouter::find($routerId);
            if (! $router) {
                $routerActives[$routerId] = ['error' => true];

                continue;
            }

            try {
                $actives = $this->mikrotik->listActivePppConnections($router);
                $names = [];
                $addresses = [];

                foreach ($actives as $active) {
                    if (! empty($active['name'])) {
                        $names[strtolower((string) $active['name'])] = true;
                    }
                    if (! empty($active['address'])) {
                        $addresses[(string) $active['address']] = true;
                    }
                }

                $routerActives[$routerId] = [
                    'error'     => false,
                    'names'     => $names,
                    'addresses' => $addresses,
                ];
            } catch (\Throwable) {
                $routerActives[$routerId] = ['error' => true];
            }
        }

        $items = $clients->map(function (Client $client) use ($routerActives) {
            return [
                'cliente_id'      => $client->id,
                'estado_conexion' => $this->resolvePppConnectionStatus($client, $routerActives),
                'usuario_pppoe'   => $client->mikrotik_user,
                'ip_fija'         => $client->ip_address,
                'router_id'       => $client->mikrotik_router_id,
            ];
        })->values()->all();

        return [
            'items'        => $items,
            'consulted_at' => now()->toIso8601String(),
        ];
    }

    public function mapa(): array
    {
        $withCoords = $this->baseQuery()
            ->whereNotNull('latitud')
            ->whereNotNull('longitud')
            ->orderBy('nombres')
            ->get()
            ->map(fn (Client $c) => $this->formatMapItem($c))
            ->values()
            ->all();

        $sinUbicacion = $this->baseQuery()
            ->where(function (Builder $q) {
                $q->whereNull('latitud')->orWhereNull('longitud');
            })
            ->count();

        return [
            'items'         => $withCoords,
            'sin_ubicacion' => $sinUbicacion,
            'total'         => count($withCoords),
        ];
    }

    public function show(Client $client): array
    {
        $this->ensureActiveClient($client);
        $client->load($this->detailRelations());

        return $this->formatDetail($client);
    }

    /**
     * @return array<string, mixed>
     */
    public function smartoltDetail(Client $client, bool $refreshLive = false): array
    {
        $this->ensureActiveClient($client);

        return $this->smartolt->detailForClient($client, $refreshLive);
    }

    /**
     * @return array<string, mixed>
     */
    public function applyWifi(Client $client, User $user, array $input): array
    {
        $this->ensureActiveClient($client);
        $client->load(['installations' => fn ($q) => $q->latest('id')->limit(1)]);
        $installation = $client->installations->first();

        if (! $installation) {
            throw new RuntimeException('No hay instalación asociada a este cliente.');
        }

        return $this->smartolt->applyWifiFromRequest($installation, $input, $user);
    }

    /**
     * @return array<string, mixed>
     */
    public function resyncSmartolt(Client $client): array
    {
        $this->ensureActiveClient($client);
        $client->load(['installations' => fn ($q) => $q->latest('id')->limit(1)]);
        $installation = $client->installations->first();

        if (! $installation) {
            throw new RuntimeException('No hay instalación asociada a este cliente.');
        }

        return $this->smartolt->resyncForInstallation($installation);
    }

    /**
     * @return array<int, array{id: int, ip: string, estado: string, is_current: bool}>
     */
    public function poolAddressesForClient(Client $client, IpPool $ipPool): array
    {
        $this->ensureActiveClient($client);

        return $ipPool->addresses()
            ->where(function ($q) use ($client) {
                $q->where('estado', 'disponible')
                    ->orWhere('cliente_id', $client->id);
            })
            ->orderByRaw('ip::inet ASC')
            ->limit(500)
            ->get(['id', 'ip', 'estado', 'cliente_id'])
            ->map(fn (IpPoolAddress $a) => [
                'id'         => $a->id,
                'ip'         => $a->ip,
                'estado'     => $a->estado,
                'is_current' => (int) $a->cliente_id === (int) $client->id,
            ])
            ->all();
    }

    /**
     * Actualiza configuración comercial/técnica y PPPoE en base de datos. No sincroniza MikroTik.
     *
     * @return array{client: array, mikrotik_pending: bool}
     */
    public function updateServicio(Client $client, User $user, array $data): array
    {
        $this->ensureActiveClient($client);

        $plan = PppoePlan::query()->findOrFail($data['pppoe_plan_id']);
        MikrotikRouter::query()->findOrFail($data['mikrotik_router_id']);

        $client->load('ipPoolAddress');

        $before = [
            'pppoe_plan_id'       => $client->pppoe_plan_id,
            'mikrotik_router_id'  => $client->mikrotik_router_id,
            'mikrotik_user'       => $client->mikrotik_user,
            'mikrotik_password'   => $client->mikrotik_password,
            'ip_pool_address_id'  => $client->ip_pool_address_id,
            'ip_address'          => $client->ip_address,
        ];

        $result = DB::transaction(function () use ($client, $user, $data, $plan) {
            $oldAddressId = $client->ip_pool_address_id;
            $newAddressId = ! empty($data['ip_pool_address_id']) ? (int) $data['ip_pool_address_id'] : null;

            $ipAddress = $client->ip_address;
            $ipPoolAddressId = $client->ip_pool_address_id;

            if ($newAddressId !== $oldAddressId) {
                if ($client->ipPoolAddress) {
                    $this->ipPoolService->liberar($client->ipPoolAddress);
                }

                if ($newAddressId) {
                    $address = IpPoolAddress::query()->lockForUpdate()->findOrFail($newAddressId);

                    if (! empty($data['ip_pool_id']) && (int) $address->ip_pool_id !== (int) $data['ip_pool_id']) {
                        throw new RuntimeException('La IP seleccionada no pertenece al pool indicado.');
                    }

                    if ($address->estado === 'disponible') {
                        $this->ipPoolService->ocupar($address, [
                            'cliente_id'    => $client->id,
                            'usuario_pppoe' => $data['mikrotik_user'] ?? null,
                            'ocupado_por'   => $client->nombre_completo,
                            'notas'         => 'Cliente activo',
                        ]);
                    } elseif ((int) $address->cliente_id === (int) $client->id && $address->estado === 'reservado') {
                        $this->ipPoolService->ocupar($address, [
                            'cliente_id'    => $client->id,
                            'usuario_pppoe' => $data['mikrotik_user'] ?? null,
                            'ocupado_por'   => $client->nombre_completo,
                            'notas'         => 'Cliente activo',
                        ]);
                    } else {
                        throw new RuntimeException('La IP seleccionada no está disponible.');
                    }

                    $ipAddress = $address->ip;
                    $ipPoolAddressId = $address->id;
                } else {
                    $ipAddress = null;
                    $ipPoolAddressId = null;
                }
            } elseif ($client->ipPoolAddress && ! empty($data['mikrotik_user'])) {
                $client->ipPoolAddress->update(['usuario_pppoe' => $data['mikrotik_user']]);
            }

            $client->update([
                'pppoe_plan_id'       => $plan->id,
                'mikrotik_router_id'  => (int) $data['mikrotik_router_id'],
                'modo_cobro'          => $data['modo_cobro'],
                'tecnologia'          => $data['tecnologia'],
                'precio_referencia'   => $data['precio_referencia'] ?? $plan->precio_total,
                'mikrotik_user'       => $data['mikrotik_user'] ?? null,
                'mikrotik_password'   => $data['mikrotik_password'] ?? null,
                'mikrotik_profile'    => $data['mikrotik_profile'] ?? $plan->perfil_mikrotik,
                'notas_tecnicas'      => $data['notas_tecnicas'] ?? null,
                'ip_address'          => $ipAddress,
                'ip_pool_address_id'  => $ipPoolAddressId,
            ]);

            $this->log($client, $user, 'actualizar_servicio', 'ok', 'Configuración de servicio actualizada en el sistema.');

            return $client->fresh($this->detailRelations());
        });

        $mikrotikPending = $before['pppoe_plan_id'] !== (int) $data['pppoe_plan_id']
            || $before['mikrotik_router_id'] !== (int) $data['mikrotik_router_id']
            || $before['mikrotik_user'] !== ($data['mikrotik_user'] ?? null)
            || $before['mikrotik_password'] !== ($data['mikrotik_password'] ?? null)
            || $before['ip_pool_address_id'] !== ($data['ip_pool_address_id'] ?? null ? (int) $data['ip_pool_address_id'] : null)
            || $before['ip_address'] !== ($result->ip_address ?? null);

        return [
            'client'            => $this->formatDetail($result),
            'mikrotik_pending'  => $mikrotikPending,
        ];
    }

    public function updateCoordenadas(Client $client, User $user, float $latitud, float $longitud): array
    {
        $this->ensureActiveClient($client);

        $client->update([
            'latitud'  => $latitud,
            'longitud' => $longitud,
        ]);

        $this->log($client, $user, 'actualizar_coordenadas', 'ok', "Coordenadas actualizadas: {$latitud}, {$longitud}");

        return $this->show($client->fresh($this->detailRelations()));
    }

    public function suspender(Client $client, User $user): array
    {
        $this->ensureActiveClient($client);
        $client->load('router');

        if (! $client->router) {
            throw new RuntimeException('El cliente no tiene router asignado.');
        }

        $ip = $client->ip_address;
        if (! $ip) {
            throw new RuntimeException('El cliente no tiene IP asignada para suspender.');
        }

        return DB::transaction(function () use ($client, $user, $ip) {
            try {
                $result = $this->mikrotik->suspendByAddressList(
                    $client->router,
                    $ip,
                    "Suspendido ERP #{$client->id} {$client->nombre_completo}"
                );

                $client->update(['service_status' => 'suspendido']);

                $this->log($client, $user, 'suspender', 'ok', 'Servicio suspendido en MikroTik.', $result);

                return $this->show($client->fresh());
            } catch (\Throwable $e) {
                $this->log($client, $user, 'suspender', 'error', $e->getMessage());
                throw new RuntimeException($e->getMessage());
            }
        });
    }

    public function reactivar(Client $client, User $user): array
    {
        $this->ensureActiveClient($client);
        $client->load('router');

        if (! $client->router) {
            throw new RuntimeException('El cliente no tiene router asignado.');
        }

        $ip = $client->ip_address;
        if (! $ip) {
            throw new RuntimeException('El cliente no tiene IP asignada.');
        }

        return DB::transaction(function () use ($client, $user, $ip) {
            try {
                $result = $this->mikrotik->reactivateFromAddressList($client->router, $ip);

                $client->update(['service_status' => 'activo']);

                $this->log($client, $user, 'reactivar', 'ok', 'Servicio reactivado en MikroTik.', $result);

                return $this->show($client->fresh());
            } catch (\Throwable $e) {
                $this->log($client, $user, 'reactivar', 'error', $e->getMessage());
                throw new RuntimeException($e->getMessage());
            }
        });
    }

    public function liberarIp(Client $client, User $user): array
    {
        $this->ensureActiveClient($client);
        $client->load('ipPoolAddress');

        if (! $client->ipPoolAddress) {
            throw new RuntimeException('El cliente no tiene IP registrada en pool.');
        }

        if ($client->ipPoolAddress->estado !== 'ocupado') {
            throw new RuntimeException('La IP no está en estado ocupado.');
        }

        return DB::transaction(function () use ($client, $user) {
            $ip = $client->ipPoolAddress->ip;
            $this->ipPoolService->liberar($client->ipPoolAddress);

            $client->update([
                'ip_address'          => null,
                'ip_pool_address_id'  => null,
            ]);

            $this->log($client, $user, 'liberar_ip', 'ok', "IP {$ip} liberada en el sistema.");

            return $this->show($client->fresh($this->detailRelations()));
        });
    }

    public function cancelar(Client $client, User $user, bool $retirarMikrotik = false): array
    {
        $this->ensureActiveClient($client);
        $client->load(['router', 'ipPoolAddress']);

        return DB::transaction(function () use ($client, $user, $retirarMikrotik) {
            try {
                if ($retirarMikrotik && $client->router && $client->mikrotik_user) {
                    if ($client->ip_address) {
                        $this->mikrotik->reactivateFromAddressList($client->router, $client->ip_address);
                    }
                    $this->mikrotik->deletePppoeSecret($client->router, $client->mikrotik_user);
                }

                if ($client->ipPoolAddress && $client->ipPoolAddress->estado === 'ocupado') {
                    $this->ipPoolService->liberar($client->ipPoolAddress);
                }

                $client->update([
                    'estado'             => 'cancelada',
                    'service_status'     => 'suspendido',
                    'ip_address'         => null,
                    'ip_pool_address_id' => null,
                ]);

                $this->log($client, $user, 'cancelar', 'ok', 'Cliente cancelado/retirado.');

                return ['success' => true, 'message' => 'Cliente cancelado correctamente.'];
            } catch (\Throwable $e) {
                $this->log($client, $user, 'cancelar', 'error', $e->getMessage());
                throw new RuntimeException($e->getMessage());
            }
        });
    }

    public function eliminarSistemaMikrotik(Client $client, User $user, bool $soloSistema = false): array
    {
        $this->ensureActiveClient($client);
        $client->load(['router', 'ipPoolAddress']);

        if ($soloSistema) {
            return $this->eliminarClienteDelSistema($client, $user, 'eliminar_solo_sistema', 'Cliente eliminado del sistema.');
        }

        Log::info('Iniciando eliminación Sistema + MikroTik', [
            'client_id'  => $client->id,
            'router_id'  => $client->mikrotik_router_id,
            'pppoe_user' => $client->mikrotik_user ?: null,
        ]);

        if (! $client->mikrotik_router_id || ! $client->router) {
            throw new RuntimeException('El cliente no tiene router asignado. No se puede eliminar en MikroTik.');
        }

        $username = trim((string) $client->mikrotik_user);
        if ($username === '') {
            throw new RuntimeException('El cliente no tiene usuario PPPoE registrado. Solo se puede eliminar del sistema.');
        }

        $router = $client->router;
        $mikrotikDeleted = false;
        $pppoeNotFound = false;

        try {
            if ($client->ip_address) {
                $this->mikrotik->reactivateFromAddressList($router, $client->ip_address);
                Log::info('IP removida de lista de corte antes de eliminar PPPoE', [
                    'client_id' => $client->id,
                    'ip'        => $client->ip_address,
                ]);
            }

            $deleteResult = $this->mikrotik->deletePppoeSecret($router, $username);

            if (! empty($deleteResult['not_found'])) {
                $pppoeNotFound = true;
                Log::info('PPPoE no encontrado en MikroTik, se continuará con eliminación del sistema', [
                    'client_id' => $client->id,
                    'username'  => $username,
                ]);
            } else {
                $mikrotikDeleted = true;
            }
        } catch (\Throwable $e) {
            Log::error('Error MikroTik al eliminar cliente', [
                'client_id' => $client->id,
                'router_id' => $router->id,
                'username'  => $username,
                'error'     => $e->getMessage(),
            ]);

            $this->log($client, $user, 'eliminar_sistema_mikrotik', 'error', $e->getMessage());

            throw new RuntimeException('No se pudo eliminar el cliente en MikroTik. El cliente no fue eliminado del sistema.');
        }

        $message = $pppoeNotFound
            ? 'El PPPoE no existía en MikroTik. Cliente eliminado del sistema.'
            : 'Cliente eliminado del sistema y MikroTik correctamente.';

        $response = $this->eliminarClienteDelSistema($client, $user, 'eliminar_sistema_mikrotik', $message);

        return array_merge($response, [
            'mikrotikDeleted' => $mikrotikDeleted,
            'pppoeNotFound'   => $pppoeNotFound,
        ]);
    }

    private function eliminarClienteDelSistema(Client $client, User $user, string $logAction, string $message): array
    {
        $clientId = $client->id;
        $client->load('ipPoolAddress');

        if ($client->ipPoolAddress && in_array($client->ipPoolAddress->estado, ['ocupado', 'reservado'], true)) {
            $this->ipPoolService->liberar($client->ipPoolAddress);
            Log::info('IP de pool liberada al eliminar cliente', ['client_id' => $clientId]);
        }

        Log::info('Eliminando cliente y datos operativos relacionados', [
            'client_id' => $clientId,
            'action'    => $logAction,
            'user_id'   => $user->id,
        ]);

        $summary = $this->cleanup->purgeClient($clientId);

        return [
            'success'         => true,
            'mikrotikDeleted' => false,
            'pppoeNotFound'   => false,
            'systemDeleted'   => true,
            'message'         => $message,
            'summary'         => $summary,
        ];
    }

    public function testMikrotik(Client $client, User $user): array
    {
        $this->ensureActiveClient($client);
        $client->load('router');

        if (! $client->router) {
            throw new RuntimeException('El cliente no tiene router asignado.');
        }

        try {
            $conn = $this->mikrotik->testConnection($client->router);
            $status = $client->mikrotik_user
                ? $this->mikrotik->getConnectionStatus($client->router, $client->mikrotik_user)
                : [];

            $this->log($client, $user, 'test_mikrotik', 'ok', 'Test de conexión exitoso.', array_merge($conn, $status));

            return [
                'connection' => $conn,
                'pppoe'      => $status,
            ];
        } catch (\Throwable $e) {
            $this->log($client, $user, 'test_mikrotik', 'error', $e->getMessage());
            throw new RuntimeException($e->getMessage());
        }
    }

    public function actualizarPppoe(Client $client, User $user): array
    {
        $this->ensureActiveClient($client);
        $client->load('router');

        if (! $client->router || ! $client->mikrotik_user) {
            throw new RuntimeException('El cliente no tiene datos PPPoE completos.');
        }

        return DB::transaction(function () use ($client, $user) {
            try {
                $result = $this->mikrotik->updatePppoeSecret(
                    $client->router,
                    $client->mikrotik_user,
                    $client->mikrotik_password,
                    $client->mikrotik_profile,
                    $client->ip_address,
                );

                $this->log($client, $user, 'actualizar_pppoe', 'ok', 'PPPoE actualizado en MikroTik.', $result);

                return $this->show($client);
            } catch (\Throwable $e) {
                $this->log($client, $user, 'actualizar_pppoe', 'error', $e->getMessage());
                throw new RuntimeException($e->getMessage());
            }
        });
    }

    private function baseQuery(): Builder
    {
        return Client::query()
            ->with([
                'router:id,name',
                'pppoePlan:id,nombre,precio_total',
                'billingCycle:id,nombre,codigo',
                'ipPoolAddress:id,ip,estado',
                'installations' => fn ($q) => $q
                    ->whereIn('estado', Installation::ESTADOS_ALTA_CLIENTE_ACTIVO)
                    ->latest('id')
                    ->limit(1),
            ])
            ->whereHas('installations', fn ($q) => $q->whereIn('estado', Installation::ESTADOS_ALTA_CLIENTE_ACTIVO))
            ->whereIn('estado', ['activo', 'suspendido', 'moroso', 'instalada'])
            ->whereNotIn('estado', ['pendiente_instalacion', 'programada', 'en_proceso', 'rechazada', 'cancelada', 'baja']);
    }

    private function ensureActiveClient(Client $client): void
    {
        $hasCompleted = $client->installations()
            ->whereIn('estado', Installation::ESTADOS_ALTA_CLIENTE_ACTIVO)
            ->exists();

        if (! $hasCompleted) {
            throw new RuntimeException('Este cliente no tiene instalación finalizada o completada.');
        }

        if (in_array($client->estado, ['pendiente_instalacion', 'programada', 'en_proceso', 'rechazada', 'cancelada', 'baja'], true)) {
            throw new RuntimeException('Este cliente no pertenece al módulo de clientes activos.');
        }
    }

    private function formatMapItem(Client $client): array
    {
        $item = $this->formatListItem($client);
        $item['estado_conexion'] = $this->mapMarkerStatus($client);
        $item['deuda_estado'] = $this->estadoComercial($client);

        return $item;
    }

    private function mapMarkerStatus(Client $client): string
    {
        if ($client->estado === 'moroso' || $client->service_status === 'cortado') {
            return 'deuda';
        }
        if ($this->estadoComercial($client) === 'deuda') {
            return 'deuda';
        }
        if ($client->service_status === 'suspendido') {
            return 'offline';
        }
        if ($client->service_status === 'activo' && $client->estado === 'activo') {
            return 'online';
        }

        return 'pendiente';
    }

    private function formatListItem(Client $client, float $debtAmount = 0.0): array
    {
        $installation = $client->installations->first();

        return [
            'id'                  => $client->id,
            'codigo'              => 'CLI-' . str_pad((string) $client->id, 5, '0', STR_PAD_LEFT),
            'codigo_pago'         => $client->dni ? str_pad((string) $client->dni, 8, '0', STR_PAD_LEFT) : null,
            'nombre_razon_social' => $client->nombre_completo,
            'tipo_documento'      => $client->tipo_documento,
            'documento'           => $client->dni,
            'telefono_1'          => $client->telefono_1,
            'servicio'            => $client->mikrotik_user,
            'ip_address'          => $client->ip_address,
            'estado_conexion'     => 'pendiente',
            'usuario_pppoe'       => $client->mikrotik_user,
            'router_id'           => $client->mikrotik_router_id,
            'estado'              => $client->estado,
            'service_status'      => $client->service_status,
            'estado_comercial'    => $this->estadoComercial($client),
            'debt_amount'         => round($debtAmount, 2),
            'tecnologia'          => $client->tecnologia,
            'modo_cobro'          => $client->modo_cobro,
            'precio_referencia'   => $client->precio_referencia ? (float) $client->precio_referencia : null,
            'router'              => $client->router ? ['id' => $client->router->id, 'name' => $client->router->name] : null,
            'pppoe_plan_id'       => $client->pppoe_plan_id,
            'plan'                => $client->pppoePlan ? [
                'id'              => $client->pppoePlan->id,
                'nombre'          => $client->pppoePlan->nombre,
                'precio_base'     => $client->pppoePlan->precio_base ? (float) $client->pppoePlan->precio_base : null,
                'igv_porcentaje'  => $client->pppoePlan->igv_porcentaje ? (float) $client->pppoePlan->igv_porcentaje : null,
                'precio_total'    => $client->pppoePlan->precio_total ? (float) $client->pppoePlan->precio_total : null,
                'perfil_mikrotik' => $client->pppoePlan->perfil_mikrotik,
                'tecnologia'      => $client->pppoePlan->tecnologia,
            ] : null,
            'instalado_at'        => $installation?->instalado_at?->toIso8601String(),
            'fecha_instalacion'   => $client->fecha_instalacion?->toDateString(),
            'ciclo_label'         => $client->billingCycle?->nombre,
            'ciclo_facturacion'   => $client->billingCycle?->codigo,
            'facturacion_activa'  => (bool) $client->facturacion_activa,
            'primera_factura'     => $this->proportionalInvoice->formatBillingSummary($client),
            'created_at'          => $client->created_at?->toIso8601String(),
            'direccion'           => $client->direccion,
            'latitud'             => $client->latitud,
            'longitud'            => $client->longitud,
        ];
    }

    private function formatDetail(Client $client): array
    {
        $debtAmount = $this->debtAmountsByClientIds([$client->id])[$client->id] ?? 0.0;
        $item = $this->formatListItem($client, $debtAmount);
        $installation = $client->installations->first();

        $item['installation'] = $installation ? [
            'id'               => $installation->id,
            'instalado_at'     => $installation->instalado_at?->toIso8601String(),
            'comentario_final' => $installation->comentario_final,
        ] : null;

        $item['email'] = $client->email;
        $item['telefono_2'] = $client->telefono_2;
        $item['telefono_3'] = $client->telefono_3;
        $item['aviso_whatsapp'] = (bool) $client->aviso_whatsapp;
        $item['aviso_email'] = (bool) $client->aviso_email;
        $item['mikrotik_password'] = $client->mikrotik_password;
        $item['mikrotik_profile'] = $client->mikrotik_profile;
        $item['notas_tecnicas'] = $client->notas_tecnicas;

        $item['ip_pool_address'] = $client->ipPoolAddress ? [
            'id'          => $client->ipPoolAddress->id,
            'ip'          => $client->ipPoolAddress->ip,
            'estado'      => $client->ipPoolAddress->estado,
            'ip_pool_id'  => $client->ipPoolAddress->ip_pool_id,
        ] : null;

        $item['ip_pool'] = $client->ipPoolAddress?->pool ? [
            'id'     => $client->ipPoolAddress->pool->id,
            'nombre' => $client->ipPoolAddress->pool->nombre,
        ] : null;

        $wizard = $installation?->wizard_data ?? [];
        $planta = $wizard['planta_externa'] ?? [];

        $item['usuario_pppoe'] = $client->mikrotik_user;
        $item['estado_conexion'] = $this->mapMarkerStatus($client);
        $item['red'] = app(PonNetworkAssignmentService::class)->payloadForClient($client, $installation);
        $item['planta_externa'] = [
            'mufa'             => $planta['mufa'] ?? null,
            'caja_nap'         => $planta['caja_nap'] ?? null,
            'puerto'           => $planta['puerto'] ?? null,
            'etiqueta_cliente' => $planta['etiqueta_cliente'] ?? null,
        ];

        return $item;
    }

    public function updateNotificaciones(Client $client, User $user, array $data): array
    {
        $this->ensureActiveClient($client);

        $client->update([
            'email'           => $data['email'] ?? $client->email,
            'telefono_1'      => $data['telefono_1'] ?? $client->telefono_1,
            'telefono_2'      => $data['telefono_2'] ?? $client->telefono_2,
            'aviso_whatsapp'  => (bool) ($data['aviso_whatsapp'] ?? $client->aviso_whatsapp),
            'aviso_email'     => (bool) ($data['aviso_email'] ?? $client->aviso_email),
        ]);

        $this->log($client, $user, 'notificaciones_actualizadas', 'ok', 'Preferencias de contacto actualizadas');

        return $this->formatDetail($client->fresh($this->detailRelations()));
    }

    public function estadisticas(Client $client): array
    {
        $this->ensureActiveClient($client);

        $invoices = $client->invoices();
        $tickets = $client->supportTickets();

        $totalFacturado = (float) (clone $invoices)->whereIn('estado', ['pendiente', 'pagada', 'vencida', 'cortada'])->sum('total');
        $totalPagado = (float) (clone $invoices)->where('estado', 'pagada')->sum('total');
        $pendiente = (float) (clone $invoices)->where('estado', 'pendiente')->sum('total');

        $mesesActivo = $client->fecha_instalacion
            ? max(1, $client->fecha_instalacion->diffInMonths(now()))
            : 0;

        return [
            'meses_activo'        => $mesesActivo,
            'total_facturado'     => $totalFacturado,
            'total_pagado'        => $totalPagado,
            'saldo_pendiente'     => $pendiente,
            'facturas_total'      => $invoices->count(),
            'facturas_pendientes' => (clone $invoices)->where('estado', 'pendiente')->count(),
            'facturas_pagadas'    => (clone $invoices)->where('estado', 'pagada')->count(),
            'tickets_total'       => $tickets->count(),
            'tickets_abiertos'    => (clone $tickets)->whereNotIn('estado', ['cerrado', 'cancelado', 'resuelto'])->count(),
            'tickets_cerrados'    => (clone $tickets)->whereIn('estado', ['cerrado', 'resuelto'])->count(),
            'evidencias_total'    => $client->evidence()->count(),
            'documentos_total'    => $client->contracts()->count(),
        ];
    }

    /**
     * Suma de facturas pendientes/vencidas/cortadas por cliente.
     *
     * @param  array<int, int|string>  $clientIds
     * @return array<int, float>
     */
    private function debtAmountsByClientIds(array $clientIds): array
    {
        $clientIds = array_values(array_unique(array_map('intval', $clientIds)));
        $amounts = array_fill_keys($clientIds, 0.0);

        if ($clientIds === []) {
            return $amounts;
        }

        $rows = DB::table('invoices')
            ->select('client_id', DB::raw('SUM(total) as debt_amount'))
            ->whereIn('client_id', $clientIds)
            ->whereIn('estado', ['pendiente', 'vencida', 'cortada'])
            ->groupBy('client_id')
            ->get();

        foreach ($rows as $row) {
            $amounts[(int) $row->client_id] = round((float) $row->debt_amount, 2);
        }

        return $amounts;
    }

    private function estadoComercial(Client $client): string
    {
        if ($client->estado === 'moroso' || $client->service_status === 'cortado') {
            return 'deuda';
        }
        if ($client->service_status === 'suspendido') {
            return 'suspendido';
        }

        return 'al_dia';
    }

    private function resolvePppConnectionStatus(Client $client, array $routerActives): string
    {
        if (! $client->mikrotik_router_id) {
            return 'sin_router';
        }

        if (empty($client->mikrotik_user) && empty($client->ip_address)) {
            return 'sin_datos';
        }

        $routerData = $routerActives[$client->mikrotik_router_id] ?? ['error' => true];
        if ($routerData['error'] ?? false) {
            return 'error_rb';
        }

        $names = $routerData['names'] ?? [];
        $addresses = $routerData['addresses'] ?? [];

        if ($client->mikrotik_user && isset($names[strtolower((string) $client->mikrotik_user)])) {
            return 'online';
        }

        if ($client->ip_address && isset($addresses[(string) $client->ip_address])) {
            return 'online';
        }

        return 'offline';
    }

    /**
     * @return array<string, mixed>
     */
    private function detailRelations(): array
    {
        return [
            'router:id,name,host',
            'pppoePlan:id,nombre,precio_base,igv_porcentaje,precio_total,perfil_mikrotik,tecnologia,router_id',
            'ipPoolAddress:id,ip,estado,ip_pool_id',
            'ipPoolAddress.pool:id,nombre',
            'installations' => fn ($q) => $q
                ->whereIn('estado', Installation::ESTADOS_ALTA_CLIENTE_ACTIVO)
                ->latest('id')
                ->limit(1),
            'ponNetworkMapping:id,smartolt_olt_id,smartolt_olt_name,board,port,pon_type,client_vlan_id,vlan_id',
        ];
    }

    private function log(Client $client, User $user, string $action, string $result, ?string $message = null, ?array $payload = null): void
    {
        try {
            ClientActionLog::create([
                'client_id' => $client->id,
                'user_id'   => $user->id,
                'action'    => $action,
                'result'    => $result,
                'message'   => $message,
                'payload'   => $payload,
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar client_action_log', [
                'client_id' => $client->id,
                'action'    => $action,
                'error'     => $e->getMessage(),
            ]);
        }
    }
}
