<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Installation;
use App\Models\PppoePlan;
use App\Models\Prospect;
use App\Models\ProspectEvidence;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

class ProspectService
{
    public const DELETABLE_ESTADOS = [
        'pendiente_validacion',
        'observado',
        'rechazado',
        'en_registro',
    ];

    public function __construct(
        private readonly ClientDocumentLookupService $documentLookup,
        private readonly ProspectEvidenceInheritanceService $evidenceInheritance,
        private readonly ClientEvidenceImageService $imageService,
    ) {}

    public function create(array $data, User $user): Prospect
    {
        $this->documentLookup->assertCanAddService('dni', $data['dni']);

        return Prospect::create([
            'registered_by_id'          => $user->id,
            'dni'                       => $data['dni'],
            'nombres'                   => $data['nombres'],
            'apellidos'                 => $data['apellidos'],
            'celular'                   => $data['celular'],
            'celular_adicional_1'       => $data['celular_adicional_1'] ?? null,
            'celular_adicional_2'       => $data['celular_adicional_2'] ?? null,
            'direccion'                 => $data['direccion'],
            'referencia'                => $data['referencia'] ?? null,
            'zona'                      => $data['zona'] ?? null,
            'fecha_tentativa_instalacion' => $data['fecha_tentativa_instalacion'] ?? null,
            'turno_tentativo_instalacion' => $data['turno_tentativo_instalacion'] ?? null,
            'latitud'                   => $data['latitud'] ?? null,
            'longitud'                  => $data['longitud'] ?? null,
            'pppoe_plan_id'             => $data['pppoe_plan_id'] ?? null,
            'estado'                    => 'pendiente_validacion',
        ]);
    }

    /**
     * Normaliza y valida celulares adicionales antes de persistir un prospecto.
     *
     * @throws RuntimeException
     */
    public function prepareStoreContactFields(array $data): array
    {
        $data['celular'] = trim((string) ($data['celular'] ?? ''));
        $data['celular_adicional_1'] = $this->normalizeOptionalCelular($data['celular_adicional_1'] ?? null);
        $data['celular_adicional_2'] = $this->normalizeOptionalCelular($data['celular_adicional_2'] ?? null);

        foreach ([
            'celular_adicional_1' => $data['celular_adicional_1'],
            'celular_adicional_2' => $data['celular_adicional_2'],
        ] as $field => $value) {
            if ($value !== null && ! $this->isValidPeruCelular($value)) {
                $label = $field === 'celular_adicional_1' ? 'Celular adicional 1' : 'Celular adicional 2';
                throw new RuntimeException("{$label} no tiene un formato válido para Perú.");
            }
        }

        $digits = array_values(array_filter([
            $this->celularDigits($data['celular']),
            $data['celular_adicional_1'] ? $this->celularDigits($data['celular_adicional_1']) : null,
            $data['celular_adicional_2'] ? $this->celularDigits($data['celular_adicional_2']) : null,
        ]));

        if (count($digits) !== count(array_unique($digits))) {
            throw new RuntimeException('Los números de celular no deben repetirse.');
        }

        return $data;
    }

    public function queryForUser(User $user, array $filters = []): Builder
    {
        $query = Prospect::query()
            ->with([
                'plan:id,nombre,precio_total',
                'registeredBy:id,name',
                'client:id,nombres,apellidos,dni',
                'convertedBy:id,name',
            ])
            ->orderByDesc('created_at');

        if ($user->isVendedora()) {
            $query->where('registered_by_id', $user->id);
        } elseif (! empty($filters['registered_by_id'])) {
            $query->where('registered_by_id', (int) $filters['registered_by_id']);
        }

        if (! empty($filters['estado'])) {
            $estados = is_array($filters['estado']) ? $filters['estado'] : [$filters['estado']];
            $query->whereIn('estado', $estados);

            if ($estados === ['aprobado']) {
                $query->whereNull('client_id');
            }
        }

        if (! empty($filters['q'])) {
            $q = '%' . trim($filters['q']) . '%';
            $query->where(function (Builder $inner) use ($q) {
                $inner->where('dni', 'like', $q)
                    ->orWhere('nombres', 'like', $q)
                    ->orWhere('apellidos', 'like', $q)
                    ->orWhere('celular', 'like', $q)
                    ->orWhere('direccion', 'like', $q);
            });
        }

        if (! empty($filters['fecha_inicio'])) {
            $query->where('created_at', '>=', Carbon::parse($filters['fecha_inicio'])->startOfDay());
        }

        if (! empty($filters['fecha_fin'])) {
            $query->where('created_at', '<=', Carbon::parse($filters['fecha_fin'])->endOfDay());
        }

        return $query;
    }

    public function summaryForUser(User $user): array
    {
        $base = Prospect::query();
        if ($user->isVendedora()) {
            $base->where('registered_by_id', $user->id);
        }

        $monthStart = Carbon::now()->startOfMonth();

        return [
            'registrados_mes'        => (clone $base)->where('created_at', '>=', $monthStart)->count(),
            'pendiente_validacion'   => (clone $base)->whereIn('estado', ['pendiente_validacion', 'en_registro'])->count(),
            'observados'             => (clone $base)->where('estado', 'observado')->count(),
            'aprobados'              => (clone $base)->where('estado', 'aprobado')->whereNull('client_id')->count(),
            'convertidos'            => (clone $base)->whereIn('estado', ['finalizado', 'instalado'])->count(),
            'en_proceso'             => (clone $base)->whereIn('estado', ['en_proceso', 'convertido', 'pendiente_instalacion'])->count(),
            'rechazados'             => (clone $base)->where('estado', 'rechazado')->count(),
            'instalados'             => (clone $base)->where('estado', 'finalizado')->count(),
        ];
    }

    public function canAccess(Prospect $prospect, User $user): bool
    {
        if ($user->isAdmin() || $user->isSupervisor() || $user->isAtencionCliente()) {
            return true;
        }

        return $user->isVendedora() && (int) $prospect->registered_by_id === (int) $user->id;
    }

    public function canValidate(User $user): bool
    {
        return $user->isAdmin() || $user->isSupervisor() || $user->isAtencionCliente();
    }

    public function canDeleteProspect(User $user): bool
    {
        return $user->isAdmin() || $user->isSupervisor();
    }

    public function isDeletable(Prospect $prospect): bool
    {
        if ($this->isLinkedToClient($prospect) || $prospect->client_id) {
            return false;
        }

        return in_array($prospect->estado, self::DELETABLE_ESTADOS, true);
    }

    public function deleteProspect(Prospect $prospect, User $user): void
    {
        if (! $this->canDeleteProspect($user)) {
            throw new RuntimeException('No tiene permiso para eliminar prospectos.');
        }

        if (! $this->isDeletable($prospect)) {
            throw new RuntimeException('Este prospecto no puede eliminarse en su estado actual.');
        }

        DB::transaction(function () use ($prospect) {
            $prospect->load('evidence');

            foreach ($prospect->evidence as $evidence) {
                $this->imageService->deleteProspectEvidenceFiles($evidence);
            }

            if (Schema::hasTable('message_logs') && Schema::hasColumn('message_logs', 'prospect_id')) {
                DB::table('message_logs')->where('prospect_id', $prospect->id)->update(['prospect_id' => null]);
            }

            $prospect->delete();
        });
    }

    public function validateProspect(Prospect $prospect, User $reviewer, string $accion, ?string $motivo = null): Prospect
    {
        if (! $this->canValidate($reviewer)) {
            throw new RuntimeException('No tiene permiso para validar prospectos.');
        }

        if (! in_array($accion, ['aprobar', 'observar', 'rechazar'], true)) {
            throw new RuntimeException('Acción de validación no válida.');
        }

        if (in_array($accion, ['observar', 'rechazar'], true) && blank($motivo)) {
            throw new RuntimeException(
                $accion === 'observar'
                    ? 'Debe indicar el motivo de la observación.'
                    : 'Debe indicar el motivo del rechazo.'
            );
        }

        if ($accion === 'aprobar') {
            return $this->startRegistration($prospect, $reviewer);
        }

        if (! in_array($prospect->estado, ['pendiente_validacion', 'en_registro', 'observado'], true)) {
            throw new RuntimeException('Este prospecto no puede validarse en su estado actual.');
        }

        $estado = match ($accion) {
            'observar' => 'observado',
            'rechazar' => 'rechazado',
        };

        $updates = [
            'estado'           => $estado,
            'reviewed_by_id'   => $reviewer->id,
            'reviewed_at'      => now(),
        ];

        if ($accion === 'observar') {
            $updates['observacion_motivo'] = $motivo;
            $updates['motivo_rechazo']     = null;
        } else {
            $updates['motivo_rechazo']     = $motivo;
            $updates['observacion_motivo'] = null;
        }

        $prospect->update($updates);

        return $prospect->fresh();
    }

    public function startRegistration(Prospect $prospect, User $reviewer): Prospect
    {
        if (! $this->canValidate($reviewer)) {
            throw new RuntimeException('No tiene permiso para iniciar registro de prospectos.');
        }

        if ($prospect->estado === 'en_registro') {
            return $prospect;
        }

        if ($prospect->estado !== 'pendiente_validacion') {
            throw new RuntimeException('Solo se puede iniciar registro desde prospectos pendientes de validación.');
        }

        $prospect->update([
            'estado'              => 'en_registro',
            'reviewed_by_id'      => $reviewer->id,
            'reviewed_at'         => now(),
            'observacion_motivo'  => null,
            'motivo_rechazo'      => null,
        ]);

        return $prospect->fresh();
    }

    public function cancelRegistration(Prospect $prospect, User $reviewer): Prospect
    {
        if (! $this->canValidate($reviewer)) {
            throw new RuntimeException('No tiene permiso para cancelar registro de prospectos.');
        }

        if ($prospect->estado !== 'en_registro') {
            throw new RuntimeException('Solo se puede cancelar el registro de prospectos en curso.');
        }

        $prospect->update([
            'estado' => 'pendiente_validacion',
        ]);

        return $prospect->fresh();
    }

    public function markAsConverted(Prospect $prospect, Client $client, User $user): Prospect
    {
        if ($this->isLinkedToClient($prospect)) {
            throw new RuntimeException('Este prospecto ya fue convertido a cliente.');
        }

        if (! in_array($prospect->estado, ['en_registro', 'aprobado'], true)) {
            throw new RuntimeException('Solo se pueden convertir prospectos en registro o aprobados.');
        }

        $updates = [
            'estado'    => 'en_proceso',
            'client_id' => $client->id,
        ];

        if (Schema::hasColumn('prospects', 'converted_at')) {
            $updates['converted_at'] = now();
        }
        if (Schema::hasColumn('prospects', 'converted_by_id')) {
            $updates['converted_by_id'] = $user->id;
        }

        $prospect->update($updates);

        $this->evidenceInheritance->inheritToClient($prospect->fresh(), $client);

        return $prospect->fresh();
    }

    public function tryAutoConvertFromDocument(Client $client, User $user): ?Prospect
    {
        if ($client->tipo_documento !== 'dni' || blank($client->dni)) {
            return null;
        }

        $prospect = Prospect::query()
            ->where('dni', $client->dni)
            ->whereIn('estado', ['en_registro', 'aprobado'])
            ->whereNull('client_id')
            ->orderByDesc('id')
            ->first();

        if (! $prospect) {
            return null;
        }

        return $this->markAsConverted($prospect, $client, $user);
    }

    public function isLinkedToClient(Prospect $prospect): bool
    {
        if ($prospect->client_id) {
            return true;
        }

        return in_array($prospect->estado, [
            'convertido',
            'en_proceso',
            'finalizado',
            'instalado',
            'pendiente_instalacion',
        ], true);
    }

    public function markAsFinalizedForClient(Client $client): void
    {
        Prospect::query()
            ->where('client_id', $client->id)
            ->whereNotIn('estado', ['rechazado', 'observado'])
            ->update(['estado' => 'finalizado']);
    }

    public function syncFromClientInstallation(Client $client): void
    {
        $estado = $this->resolveEstadoForClient($client);

        Prospect::query()
            ->where('client_id', $client->id)
            ->whereNotIn('estado', ['rechazado', 'observado'])
            ->update(['estado' => $estado]);
    }

    /**
     * Corrige prospectos con cliente/instalación y estados legados (convertido, instalado, etc.).
     */
    public function repairStaleConversions(): void
    {
        if (! Schema::hasTable('prospects')) {
            return;
        }

        Prospect::query()
            ->whereNotNull('client_id')
            ->get(['id', 'client_id', 'estado', 'dni'])
            ->each(function (Prospect $prospect) {
                $client = Client::query()->find($prospect->client_id);
                if (! $client) {
                    return;
                }

                $estado = $this->resolveEstadoForClient($client);
                if ($prospect->estado !== $estado && ! in_array($prospect->estado, ['rechazado', 'observado'], true)) {
                    $prospect->update(['estado' => $estado]);
                }
            });

        $staleColumns = ['id', 'dni'];
        if (Schema::hasColumn('prospects', 'converted_at')) {
            $staleColumns[] = 'converted_at';
        }
        if (Schema::hasColumn('prospects', 'converted_by_id')) {
            $staleColumns[] = 'converted_by_id';
        }

        $stale = Prospect::query()
            ->whereIn('estado', ['aprobado', 'en_registro'])
            ->whereNull('client_id')
            ->get($staleColumns);

        foreach ($stale as $prospect) {
            $client = Client::query()
                ->where('tipo_documento', 'dni')
                ->where('dni', $prospect->dni)
                ->orderByDesc('id')
                ->first();

            if (! $client) {
                if ($prospect->estado === 'aprobado') {
                    $prospect->update(['estado' => 'en_registro']);
                }
                continue;
            }

            $updates = [
                'estado'    => $this->resolveEstadoForClient($client),
                'client_id' => $client->id,
            ];

            if (Schema::hasColumn('prospects', 'converted_at')) {
                $updates['converted_at'] = $prospect->converted_at ?? $client->created_at ?? now();
            }
            if (Schema::hasColumn('prospects', 'converted_by_id')) {
                $updates['converted_by_id'] = $prospect->converted_by_id ?? $client->user_id;
            }

            $prospect->update($updates);
        }
    }

    private function resolveEstadoForClient(Client $client): string
    {
        $installation = $client->installations()
            ->orderByDesc('id')
            ->first();

        if ($this->installationIsFinalized($installation)) {
            return 'finalizado';
        }

        return 'en_proceso';
    }

    private function installationIsFinalized(?Installation $installation): bool
    {
        if (! $installation) {
            return false;
        }

        return in_array($installation->estado, Installation::ESTADOS_ALTA_CLIENTE_ACTIVO, true);
    }

    public function format(Prospect $prospect): array
    {
        $prospect->loadMissing([
            'plan:id,nombre,precio_total',
            'registeredBy:id,name',
            'client:id,nombres,apellidos,dni',
            'convertedBy:id,name',
            'evidence',
        ]);

        return [
            'id'                  => $prospect->id,
            'dni'                 => $prospect->dni,
            'nombres'             => $prospect->nombres,
            'apellidos'           => $prospect->apellidos,
            'nombre_completo'     => trim("{$prospect->nombres} {$prospect->apellidos}"),
            'celular'                       => $prospect->celular,
            'celular_adicional_1'           => $prospect->celular_adicional_1,
            'celular_adicional_2'           => $prospect->celular_adicional_2,
            'direccion'                     => $prospect->direccion,
            'referencia'                    => $prospect->referencia,
            'zona'                          => $prospect->zona,
            'fecha_tentativa_instalacion'   => $prospect->fecha_tentativa_instalacion?->format('d/m/Y'),
            'fecha_tentativa_instalacion_iso' => $prospect->fecha_tentativa_instalacion?->toDateString(),
            'turno_tentativo_instalacion'   => $prospect->turno_tentativo_instalacion,
            'turno_tentativo_label'         => \App\Models\Installation::turnoLabel($prospect->turno_tentativo_instalacion),
            'latitud'             => $prospect->latitud,
            'longitud'            => $prospect->longitud,
            'estado'              => $prospect->estado,
            'estado_label'        => Prospect::estadoLabel($prospect->estado),
            'observacion_motivo'  => $prospect->observacion_motivo,
            'motivo_rechazo'      => $prospect->motivo_rechazo,
            'reviewed_by_id'    => $prospect->reviewed_by_id,
            'reviewed_at'       => $prospect->reviewed_at?->format('d/m/Y H:i'),
            'pppoe_plan_id'       => $prospect->pppoe_plan_id,
            'plan_nombre'         => $prospect->plan?->nombre,
            'plan_precio'         => $prospect->plan?->precio_total,
            'registered_by_id'    => $prospect->registered_by_id,
            'registered_by_name'  => $prospect->registeredBy?->name,
            'client_id'           => $prospect->client_id,
            'client_codigo'       => $this->clientCodigo($prospect->client_id),
            'client_nombre'       => $prospect->client?->nombre_completo,
            'converted_at'        => $prospect->converted_at?->format('d/m/Y H:i'),
            'converted_by_id'     => $prospect->converted_by_id,
            'converted_by_name'   => $prospect->convertedBy?->name,
            'created_at'          => $prospect->created_at?->format('d/m/Y H:i'),
            'created_at_iso'      => $prospect->created_at?->toIso8601String(),
            'evidence'            => $prospect->evidence->map(fn ($e) => $this->formatEvidence($e))->values()->all(),
        ];
    }

    public function formatListItem(Prospect $prospect): array
    {
        $prospect->loadMissing([
            'plan:id,nombre',
            'registeredBy:id,name',
            'client:id,nombres,apellidos,dni',
            'convertedBy:id,name',
        ]);

        return [
            'id'                 => $prospect->id,
            'dni'                => $prospect->dni,
            'nombre_completo'    => trim("{$prospect->nombres} {$prospect->apellidos}"),
            'celular'                       => $prospect->celular,
            'celular_adicional_1'           => $prospect->celular_adicional_1,
            'celular_adicional_2'           => $prospect->celular_adicional_2,
            'direccion'                     => $prospect->direccion,
            'zona'                          => $prospect->zona,
            'fecha_tentativa_instalacion'   => $prospect->fecha_tentativa_instalacion?->format('d/m/Y'),
            'fecha_tentativa_instalacion_iso' => $prospect->fecha_tentativa_instalacion?->toDateString(),
            'turno_tentativo_instalacion'   => $prospect->turno_tentativo_instalacion,
            'turno_tentativo_label'         => \App\Models\Installation::turnoLabel($prospect->turno_tentativo_instalacion),
            'estado'             => $prospect->estado,
            'estado_label'       => Prospect::estadoLabel($prospect->estado),
            'observacion_motivo' => $prospect->observacion_motivo,
            'motivo_rechazo'     => $prospect->motivo_rechazo,
            'plan_nombre'        => $prospect->plan?->nombre,
            'registered_by_name' => $prospect->registeredBy?->name,
            'client_id'          => $prospect->client_id,
            'client_codigo'      => $this->clientCodigo($prospect->client_id),
            'client_nombre'      => $prospect->client?->nombre_completo,
            'converted_at'       => $prospect->converted_at?->format('d/m/Y H:i'),
            'converted_by_name'  => $prospect->convertedBy?->name,
            'created_at'         => $prospect->created_at?->format('d/m/Y H:i'),
        ];
    }

    public function catalogPlans(): Collection
    {
        return PppoePlan::query()
            ->where('estado', 'activo')
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'precio_total']);
    }

    private function clientCodigo(?int $clientId): ?string
    {
        return $clientId
            ? 'CLI-' . str_pad((string) $clientId, 5, '0', STR_PAD_LEFT)
            : null;
    }

    private function formatEvidence($evidence): array
    {
        return [
            'id'            => $evidence->id,
            'type'          => $evidence->type,
            'type_label'    => ProspectEvidence::typeLabel($evidence->type),
            'title'         => $evidence->title,
            'file_url'      => $evidence->file_url,
            'thumbnail_url' => $evidence->thumbnail_url,
            'created_at'    => $evidence->created_at?->format('d/m/Y H:i'),
        ];
    }

    private function normalizeOptionalCelular(?string $phone): ?string
    {
        $trimmed = trim((string) $phone);

        return $trimmed === '' ? null : $trimmed;
    }

    private function celularDigits(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 11 && str_starts_with($digits, '51')) {
            return substr($digits, 2);
        }

        return $digits;
    }

    private function isValidPeruCelular(string $phone): bool
    {
        $digits = $this->celularDigits($phone);

        if (strlen($digits) === 9) {
            return str_starts_with($digits, '9');
        }

        if (strlen($digits) === 11 && str_starts_with($digits, '51')) {
            return $digits[2] === '9';
        }

        return false;
    }
}
