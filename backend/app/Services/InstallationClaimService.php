<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\InstallationTechnicianRequest;
use App\Models\User;
use App\Support\InstallationCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class InstallationClaimService
{
    /** @var list<string> */
    private const CLIENT_ESTADOS_ABIERTOS = [
        'pendiente_instalacion',
        'programada',
        'en_proceso',
    ];

    public function listAvailableForTechnician(User $technician, array $filters = []): array
    {
        $items = $this->availableQuery($filters)
            ->with([
                'client:id,nombres,apellidos,dni,telefono_1,direccion,referencia,distrito,estado,tecnologia',
                'client.pppoePlan:id,nombre',
            ])
            ->orderByDesc('fecha_programada_instalacion')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Installation $installation) => $this->formatAvailableItem($installation))
            ->values()
            ->all();

        return [
            'summary' => $this->buildSummary($technician),
            'items'   => $items,
            'total'   => count($items),
        ];
    }

    public function listMyRequestsForTechnician(User $technician, array $filters = []): array
    {
        $items = $this->myRequestsQuery($technician, $filters)
            ->with([
                'installation.client:id,nombres,apellidos,dni,telefono_1,direccion,referencia,distrito,estado,tecnologia',
                'installation.client.pppoePlan:id,nombre',
            ])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (InstallationTechnicianRequest $request) => $this->formatRequestItem($request))
            ->values()
            ->all();

        return [
            'summary' => $this->buildSummary($technician),
            'items'   => $items,
            'total'   => count($items),
        ];
    }

    public function requestAltaForTechnician(Installation $installation, User $technician, string $motivo): array
    {
        if (! $technician->isTecnico() || ! $technician->active) {
            throw new RuntimeException('Solo técnicos activos pueden solicitar altas.');
        }

        return DB::transaction(function () use ($installation, $technician, $motivo) {
            $installation = Installation::query()->lockForUpdate()->findOrFail($installation->id);

            $this->assertInstallationAvailableForRequest($installation);

            $existingPending = InstallationTechnicianRequest::query()
                ->where('installation_id', $installation->id)
                ->where('status', InstallationTechnicianRequest::STATUS_PENDING)
                ->lockForUpdate()
                ->first();

            if ($existingPending) {
                if ((int) $existingPending->technician_id === (int) $technician->id) {
                    throw new RuntimeException('Ya tienes una solicitud pendiente para esta alta.');
                }

                throw new RuntimeException('Esta alta ya tiene una solicitud pendiente de otro técnico.');
            }

            $request = InstallationTechnicianRequest::query()->create([
                'installation_id' => $installation->id,
                'technician_id' => $technician->id,
                'motivo'        => $motivo,
                'status'        => InstallationTechnicianRequest::STATUS_PENDING,
            ]);

            $request->load([
                'installation.client:id,nombres,apellidos,dni,telefono_1,direccion,referencia,distrito,estado,tecnologia',
                'installation.client.pppoePlan:id,nombre',
            ]);

            return $this->formatRequestItem($request->fresh());
        });
    }

    public function listPendingForOffice(array $filters = []): array
    {
        $query = InstallationTechnicianRequest::query()
            ->where('status', InstallationTechnicianRequest::STATUS_PENDING)
            ->with([
                'technician:id,name',
                'installation.client:id,nombres,apellidos,dni,telefono_1,direccion,referencia,distrito,estado,tecnologia',
                'installation.client.pppoePlan:id,nombre',
            ])
            ->orderBy('created_at');

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function (Builder $sub) use ($like, $search) {
                $sub->whereHas('technician', fn (Builder $tech) => $tech->where('name', 'ilike', $like))
                    ->orWhereHas('installation', function (Builder $install) use ($like, $search) {
                        $install->where('ot_code', 'ilike', $like)
                            ->orWhere('referencia_instalacion', 'ilike', $like)
                            ->orWhereHas('client', function (Builder $client) use ($like) {
                                $client->where('nombres', 'ilike', $like)
                                    ->orWhere('apellidos', 'ilike', $like)
                                    ->orWhere('direccion', 'ilike', $like)
                                    ->orWhere('distrito', 'ilike', $like);
                            });

                        if (preg_match('/^OT-(\d{4})-(\d+)$/i', $search, $matches)) {
                            $install->orWhere('id', (int) $matches[2]);
                        }
                    });
            });
        }

        $items = $query->get()
            ->map(fn (InstallationTechnicianRequest $request) => $this->formatOfficeRequestItem($request))
            ->values()
            ->all();

        return [
            'items' => $items,
            'total' => count($items),
        ];
    }

    public function approveRequest(InstallationTechnicianRequest $request, User $reviewer): array
    {
        if (! $reviewer->isAdmin() && ! $reviewer->isSupervisor() && ! $reviewer->isAtencionCliente()) {
            throw new RuntimeException('No tiene permiso para aprobar solicitudes.');
        }

        return DB::transaction(function () use ($request, $reviewer) {
            $request = InstallationTechnicianRequest::query()->lockForUpdate()->findOrFail($request->id);
            $installation = Installation::query()->lockForUpdate()->findOrFail($request->installation_id);

            if ($request->status !== InstallationTechnicianRequest::STATUS_PENDING) {
                throw new RuntimeException('Esta solicitud ya fue revisada.');
            }

            if ($installation->tecnico_id !== null) {
                throw new RuntimeException('Esta instalación ya tiene técnico asignado.');
            }

            $this->assertInstallationAvailableForRequest($installation);

            $request->update([
                'status'      => InstallationTechnicianRequest::STATUS_APPROVED,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            $installation->update([
                'tecnico_id' => $request->technician_id,
                'user_id'    => $request->technician_id,
            ]);

            $request->load([
                'technician:id,name',
                'installation.client:id,nombres,apellidos,dni,telefono_1,direccion,referencia,distrito,estado,tecnologia',
                'installation.client.pppoePlan:id,nombre',
            ]);

            return $this->formatOfficeRequestItem($request->fresh());
        });
    }

    public function rejectRequest(InstallationTechnicianRequest $request, User $reviewer, ?string $reviewNote = null): array
    {
        if (! $reviewer->isAdmin() && ! $reviewer->isSupervisor() && ! $reviewer->isAtencionCliente()) {
            throw new RuntimeException('No tiene permiso para rechazar solicitudes.');
        }

        return DB::transaction(function () use ($request, $reviewer, $reviewNote) {
            $request = InstallationTechnicianRequest::query()->lockForUpdate()->findOrFail($request->id);

            if ($request->status !== InstallationTechnicianRequest::STATUS_PENDING) {
                throw new RuntimeException('Esta solicitud ya fue revisada.');
            }

            $request->update([
                'status'       => InstallationTechnicianRequest::STATUS_REJECTED,
                'reviewed_by'  => $reviewer->id,
                'reviewed_at'  => now(),
                'review_note'  => $reviewNote,
            ]);

            $request->load([
                'technician:id,name',
                'installation.client:id,nombres,apellidos,dni,telefono_1,direccion,referencia,distrito,estado,tecnologia',
                'installation.client.pppoePlan:id,nombre',
            ]);

            return $this->formatOfficeRequestItem($request->fresh());
        });
    }

    /**
     * @return array<string, int>
     */
    private function buildSummary(User $technician): array
    {
        $disponibles = $this->availableQuery()->count();

        $requestsBase = InstallationTechnicianRequest::query()
            ->where('technician_id', $technician->id);

        $assignedBase = Installation::query()
            ->where('tecnico_id', $technician->id)
            ->whereHas('client', fn (Builder $client) => $client->whereNotIn('estado', ['rechazada', 'cancelada', 'baja']));

        return [
            'disponibles'    => $disponibles,
            'mis_pendientes' => (clone $requestsBase)
                ->where('status', InstallationTechnicianRequest::STATUS_PENDING)
                ->count(),
            'asignadas_a_mi' => (clone $assignedBase)
                ->whereIn('estado', ['pendiente', 'en_camino'])
                ->count(),
            'en_proceso'     => (clone $assignedBase)
                ->whereIn('estado', ['en_camino', 'en_proceso'])
                ->count(),
            'rechazadas'     => (clone $requestsBase)
                ->where('status', InstallationTechnicianRequest::STATUS_REJECTED)
                ->count(),
        ];
    }

    private function availableQuery(array $filters = []): Builder
    {
        $query = Installation::query()
            ->whereNull('tecnico_id')
            ->where('estado', 'pendiente')
            ->whereDoesntHave('pendingTechnicianRequest')
            ->whereHas('client', function (Builder $client) {
                $client->whereIn('estado', self::CLIENT_ESTADOS_ABIERTOS);
            });

        $this->applyInstallationSearch($query, $filters);

        return $query;
    }

    private function myRequestsQuery(User $technician, array $filters = []): Builder
    {
        $query = InstallationTechnicianRequest::query()
            ->where('technician_id', $technician->id)
            ->whereHas('installation', function (Builder $installation) use ($filters) {
                $installation->whereHas('client', function (Builder $client) {
                    $client->whereNotIn('estado', ['rechazada', 'cancelada', 'baja', 'activo', 'instalada']);
                });

                $this->applyInstallationSearch($installation, $filters);
            });

        return $query;
    }

    private function applyInstallationSearch(Builder $query, array $filters): void
    {
        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        if ($search === '') {
            return;
        }

        $like = '%' . $search . '%';

        $query->where(function (Builder $sub) use ($like, $search) {
            $sub->where('ot_code', 'ilike', $like)
                ->orWhere('referencia_instalacion', 'ilike', $like)
                ->orWhereHas('client', function (Builder $client) use ($like) {
                    $client->where('dni', 'ilike', $like)
                        ->orWhere('nombres', 'ilike', $like)
                        ->orWhere('apellidos', 'ilike', $like)
                        ->orWhere('direccion', 'ilike', $like)
                        ->orWhere('distrito', 'ilike', $like)
                        ->orWhere('referencia', 'ilike', $like);
                });

            if (preg_match('/^OT-(\d{4})-(\d+)$/i', $search, $matches)) {
                $sub->orWhere('id', (int) $matches[2]);
            } elseif (preg_match('/^INS-(\d+)$/i', $search, $matches)) {
                $sub->orWhereHas('client', fn (Builder $client) => $client->where('id', (int) $matches[1]));
            } elseif (ctype_digit($search)) {
                $sub->orWhere('id', (int) $search)
                    ->orWhereHas('client', fn (Builder $client) => $client->where('id', (int) $search));
            }
        });
    }

    private function assertInstallationAvailableForRequest(Installation $installation): void
    {
        if ($installation->tecnico_id !== null) {
            throw new RuntimeException('Esta alta ya tiene técnico asignado.');
        }

        if ($installation->estado !== 'pendiente') {
            throw new RuntimeException('Esta instalación ya no está disponible para solicitud.');
        }

        $client = $installation->client ?? Client::query()->find($installation->client_id);

        if (! $client || ! in_array($client->estado, self::CLIENT_ESTADOS_ABIERTOS, true)) {
            throw new RuntimeException('El cliente no está en un estado válido para asignación técnica.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAvailableItem(Installation $installation): array
    {
        $client = $installation->client;
        $codes = InstallationCode::resolveForClient($installation, $client);

        return [
            'installation_id'        => $installation->id,
            'client_id'              => $client->id,
            'codigo'                 => $codes['codigo'],
            'ot_code'                => $codes['ot_code'],
            'nombre_razon_social'    => $this->shortLocationLabel($client, $installation),
            'documento'              => null,
            'telefono_1'             => null,
            'direccion_corta'        => $this->shortAddress($client),
            'referencia_corta'       => $this->shortText($installation->referencia_instalacion ?? $client->referencia),
            'zona'                   => $client->distrito,
            'plan'                   => $client->pppoePlan ? ['id' => $client->pppoePlan->id, 'nombre' => $client->pppoePlan->nombre] : null,
            'tecnologia'             => $client->tecnologia,
            'tecnologia_label'       => $this->tecnologiaLabel($client->tecnologia),
            'programada'             => $installation->fechaProgramada()?->toDateString(),
            'programada_hora'        => $installation->hora_inicio
                ? substr((string) $installation->hora_inicio, 0, 5)
                : null,
            'turno'                  => $installation->turno_instalacion,
            'turno_label'            => Installation::turnoLabel($installation->turno_instalacion),
            'estado'                 => $installation->estado,
            'estado_label'           => Installation::estadoOperativoLabel($installation->estado),
            'client_estado'          => $client->estado,
            'client_estado_label'    => ucfirst(str_replace('_', ' ', $client->estado)),
            'solicitud_estado'       => null,
            'solicitud_estado_label' => 'Disponible',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatRequestItem(InstallationTechnicianRequest $request): array
    {
        $installation = $request->installation;
        $client = $installation->client;
        $codes = InstallationCode::resolveForClient($installation, $client);
        $assignedToTechnician = (int) $installation->tecnico_id === (int) $request->technician_id;

        return [
            'request_id'             => $request->id,
            'installation_id'        => $installation->id,
            'client_id'              => $client->id,
            'codigo'                 => $codes['codigo'],
            'ot_code'                => $codes['ot_code'],
            'nombre_razon_social'    => $this->shortLocationLabel($client, $installation),
            'documento'              => null,
            'telefono_1'             => null,
            'direccion_corta'        => $this->shortAddress($client),
            'referencia_corta'       => $this->shortText($installation->referencia_instalacion ?? $client->referencia),
            'zona'                   => $client->distrito,
            'plan'                   => $client->pppoePlan ? ['id' => $client->pppoePlan->id, 'nombre' => $client->pppoePlan->nombre] : null,
            'tecnologia'             => $client->tecnologia,
            'tecnologia_label'       => $this->tecnologiaLabel($client->tecnologia),
            'programada'             => $installation->fechaProgramada()?->toDateString(),
            'programada_hora'        => $installation->hora_inicio
                ? substr((string) $installation->hora_inicio, 0, 5)
                : null,
            'turno'                  => $installation->turno_instalacion,
            'turno_label'            => Installation::turnoLabel($installation->turno_instalacion),
            'estado'                 => $installation->estado,
            'estado_label'           => Installation::estadoOperativoLabel($installation->estado),
            'client_estado'          => $client->estado,
            'client_estado_label'    => ucfirst(str_replace('_', ' ', $client->estado)),
            'solicitud_estado'       => $request->status,
            'solicitud_estado_label' => InstallationTechnicianRequest::statusLabel($request->status),
            'solicitud_motivo'       => $request->motivo,
            'solicitud_at'           => $request->created_at?->toIso8601String(),
            'solicitud_reviewed_at'  => $request->reviewed_at?->toIso8601String(),
            'solicitud_review_note'  => $request->review_note,
            'puede_instalar'         => $request->status === InstallationTechnicianRequest::STATUS_APPROVED
                && $assignedToTechnician,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatOfficeRequestItem(InstallationTechnicianRequest $request): array
    {
        $item = $this->formatRequestItem($request);

        $item['technician'] = $request->technician ? [
            'id'   => $request->technician->id,
            'name' => $request->technician->name,
        ] : null;

        return $item;
    }

    private function shortLocationLabel(Client $client, Installation $installation): string
    {
        $zona = trim((string) ($client->distrito ?? ''));
        if ($zona !== '') {
            return $zona;
        }

        return $this->shortAddress($client) ?: 'Zona por confirmar';
    }

    private function shortAddress(Client $client): ?string
    {
        $address = trim((string) ($client->direccion ?? ''));

        return $address !== '' ? $this->shortText($address, 60) : null;
    }

    private function shortText(?string $value, int $limit = 80): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }

        return mb_strlen($value) > $limit
            ? mb_substr($value, 0, $limit - 1) . '…'
            : $value;
    }

    private function tecnologiaLabel(?string $tecnologia): string
    {
        return match ($tecnologia) {
            'pppoe'        => 'PPPoE',
            'simple_queue' => 'Simple Queue',
            default        => $tecnologia ? strtoupper(str_replace('_', ' ', $tecnologia)) : '—',
        };
    }
}
