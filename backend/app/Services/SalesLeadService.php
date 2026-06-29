<?php

namespace App\Services;

use App\Models\Prospect;
use App\Models\SalesLead;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

class SalesLeadService
{
    private const CONTACT_ESTADOS = [
        'contactado',
        'interesado',
        'quiere_promocion',
        'no_responde',
        'sin_cobertura',
        'recontactar',
    ];

    public function canAccess(SalesLead $lead, User $user): bool
    {
        if ($user->isAdmin() || $user->isSupervisor()) {
            return true;
        }

        if (! $user->isVendedora()) {
            return false;
        }

        $ownerId = (int) $user->id;

        return (int) ($lead->assigned_to_id ?? $lead->registered_by_id) === $ownerId
            || (int) $lead->registered_by_id === $ownerId;
    }

    public function canManage(User $user): bool
    {
        return $user->isVendedora() || $user->isAdmin() || $user->isSupervisor();
    }

    public function canDelete(User $user): bool
    {
        return $user->isAdmin();
    }

    public function delete(SalesLead $lead, User $user): void
    {
        if (! $this->canDelete($user)) {
            throw new RuntimeException('No tiene permiso para eliminar leads.');
        }

        if (! $lead->isDeletable()) {
            if ($lead->estado === 'convertido' && $lead->hasActiveProspect()) {
                throw new RuntimeException('No se puede eliminar un lead convertido con prospecto activo.');
            }

            throw new RuntimeException('No se puede eliminar este lead.');
        }

        $lead->delete();
    }

    public function queryForUser(User $user, array $filters = []): Builder
    {
        $query = SalesLead::query()
            ->with([
                'plan:id,nombre',
                'registeredBy:id,name',
                'assignedTo:id,name',
                'prospect:id,nombres,apellidos,dni',
            ])
            ->orderByDesc('created_at');

        if ($user->isVendedora()) {
            $query->where(function (Builder $inner) use ($user) {
                $inner->where('assigned_to_id', $user->id)
                    ->orWhere(function (Builder $nested) use ($user) {
                        $nested->whereNull('assigned_to_id')
                            ->where('registered_by_id', $user->id);
                    });
            });
        } elseif (! empty($filters['registered_by_id'])) {
            $query->where('registered_by_id', (int) $filters['registered_by_id']);
        }

        if (! empty($filters['estado'])) {
            $query->where('estado', $filters['estado']);
        }

        if (! empty($filters['origen'])) {
            $query->where('origen', $filters['origen']);
        }

        if (! empty($filters['zona'])) {
            $query->where('zona', $filters['zona']);
        }

        if (! empty($filters['q'])) {
            $q = '%' . trim($filters['q']) . '%';
            $query->where(function (Builder $inner) use ($q) {
                $inner->where('nombre', 'like', $q)
                    ->orWhere('celular', 'like', $q)
                    ->orWhere('direccion', 'like', $q)
                    ->orWhere('referencia', 'like', $q)
                    ->orWhere('zona', 'like', $q)
                    ->orWhere('dni', 'like', $q);
            });
        }

        if (! empty($filters['solo_convertibles'])) {
            $query->whereNotIn('estado', ['convertido', 'perdido'])
                ->whereNull('prospect_id');
        }

        return $query;
    }

    public function create(array $data, User $user): SalesLead
    {
        $celular = trim($data['celular']);
        if (! $this->isValidPeruCelular($celular)) {
            throw new RuntimeException('El celular no tiene un formato válido para Perú.');
        }

        return SalesLead::create([
            'registered_by_id'       => $user->id,
            'assigned_to_id'         => $user->id,
            'nombre'                 => trim($data['nombre']),
            'celular'                => $celular,
            'dni'                    => $this->normalizeOptionalDni($data['dni'] ?? null),
            'zona'                   => $this->nullableString($data['zona'] ?? null),
            'direccion'              => $this->nullableString($data['direccion'] ?? null),
            'referencia'             => $this->nullableString($data['referencia'] ?? null),
            'pppoe_plan_id'          => $data['pppoe_plan_id'] ?? null,
            'plan_interes_nota'      => $this->nullableString($data['plan_interes_nota'] ?? null),
            'origen'                 => $data['origen'],
            'estado'                 => $data['estado'] ?? 'nuevo',
            'fecha_proximo_contacto' => $data['fecha_proximo_contacto'] ?? null,
            'comentario'             => $this->nullableString($data['comentario'] ?? null),
        ]);
    }

    public function update(SalesLead $lead, array $data, User $user): SalesLead
    {
        if (! $lead->isConvertible()) {
            throw new RuntimeException('Este lead ya fue convertido o cerrado y no puede editarse.');
        }

        if (isset($data['celular'])) {
            $celular = trim($data['celular']);
            if (! $this->isValidPeruCelular($celular)) {
                throw new RuntimeException('El celular no tiene un formato válido para Perú.');
            }
            $lead->celular = $celular;
        }

        foreach ([
            'nombre',
            'zona',
            'direccion',
            'referencia',
            'plan_interes_nota',
            'comentario',
        ] as $field) {
            if (array_key_exists($field, $data)) {
                $lead->{$field} = $field === 'nombre'
                    ? trim((string) $data[$field])
                    : $this->nullableString($data[$field]);
            }
        }

        if (array_key_exists('dni', $data)) {
            $lead->dni = $this->normalizeOptionalDni($data['dni']);
        }

        if (array_key_exists('pppoe_plan_id', $data)) {
            $lead->pppoe_plan_id = $data['pppoe_plan_id'] ?: null;
        }

        if (array_key_exists('origen', $data)) {
            $lead->origen = $data['origen'];
        }

        if (array_key_exists('fecha_proximo_contacto', $data)) {
            $lead->fecha_proximo_contacto = $data['fecha_proximo_contacto'] ?: null;
        }

        $lead->save();

        return $lead->fresh([
            'plan:id,nombre',
            'registeredBy:id,name',
            'assignedTo:id,name',
        ]);
    }

    public function updateEstado(SalesLead $lead, string $estado, User $user): SalesLead
    {
        if (! $lead->isConvertible() && $estado !== $lead->estado) {
            throw new RuntimeException('Este lead ya fue convertido o cerrado.');
        }

        $lead->estado = $estado;

        if (in_array($estado, self::CONTACT_ESTADOS, true)) {
            $lead->ultimo_contacto_at = now();
        }

        $lead->save();

        return $lead->fresh([
            'plan:id,nombre',
            'registeredBy:id,name',
            'assignedTo:id,name',
        ]);
    }

    public function prefillForProspect(SalesLead $lead): array
    {
        if (! $lead->isConvertible()) {
            throw new RuntimeException('Este lead no puede convertirse a prospecto.');
        }

        $parts = preg_split('/\s+/', trim($lead->nombre)) ?: [];
        $nombres = '';
        $apellidos = '';

        if (count($parts) === 1) {
            $nombres = $parts[0];
        } elseif (count($parts) > 1) {
            $apellidos = array_pop($parts);
            $nombres = implode(' ', $parts);
        }

        return [
            'lead_id'        => $lead->id,
            'dni'            => $lead->dni,
            'nombres'        => $nombres,
            'apellidos'      => $apellidos,
            'celular'        => $lead->celular,
            'direccion'      => $lead->direccion,
            'referencia'     => $lead->referencia,
            'zona'           => $lead->zona,
            'pppoe_plan_id'  => $lead->pppoe_plan_id,
            'plan_interes_nota' => $lead->plan_interes_nota,
        ];
    }

    public function markConverted(SalesLead $lead, Prospect $prospect, User $user): SalesLead
    {
        if ($lead->prospect_id && (int) $lead->prospect_id !== (int) $prospect->id) {
            throw new RuntimeException('Este lead ya está vinculado a otro prospecto.');
        }

        $lead->update([
            'estado'           => 'convertido',
            'prospect_id'      => $prospect->id,
            'converted_at'     => now(),
            'converted_by_id'  => $user->id,
        ]);

        return $lead->fresh();
    }

    public function format(SalesLead $lead): array
    {
        $lead->loadMissing([
            'plan:id,nombre',
            'registeredBy:id,name',
            'assignedTo:id,name',
            'prospect:id,nombres,apellidos,dni',
            'convertedBy:id,name',
        ]);

        return [
            'id'                         => $lead->id,
            'nombre'                     => $lead->nombre,
            'celular'                    => $lead->celular,
            'dni'                        => $lead->dni,
            'zona'                       => $lead->zona,
            'direccion'                  => $lead->direccion,
            'referencia'                 => $lead->referencia,
            'pppoe_plan_id'              => $lead->pppoe_plan_id,
            'plan_nombre'                => $lead->plan?->nombre,
            'plan_interes_nota'          => $lead->plan_interes_nota,
            'origen'                     => $lead->origen,
            'origen_label'               => SalesLead::origenLabel($lead->origen),
            'estado'                     => $lead->estado,
            'estado_label'               => SalesLead::estadoLabel($lead->estado),
            'fecha_proximo_contacto'     => $lead->fecha_proximo_contacto?->format('d/m/Y'),
            'fecha_proximo_contacto_iso' => $lead->fecha_proximo_contacto?->toDateString(),
            'comentario'                 => $lead->comentario,
            'ultimo_contacto_at'         => $lead->ultimo_contacto_at?->format('d/m/Y H:i'),
            'ultimo_contacto_at_iso'     => $lead->ultimo_contacto_at?->toIso8601String(),
            'registered_by_id'           => $lead->registered_by_id,
            'registered_by_name'         => $lead->registeredBy?->name,
            'assigned_to_id'             => $lead->assigned_to_id,
            'assigned_to_name'           => $lead->assignedTo?->name,
            'prospect_id'                => $lead->prospect_id,
            'prospect_nombre'            => $lead->prospect
                ? trim("{$lead->prospect->nombres} {$lead->prospect->apellidos}")
                : null,
            'converted_at'               => $lead->converted_at?->format('d/m/Y H:i'),
            'converted_by_name'          => $lead->convertedBy?->name,
            'can_convert'                => $lead->isConvertible(),
            'can_edit'                   => $lead->isConvertible(),
            'can_delete'                 => $lead->isDeletable(),
            'created_at'                 => $lead->created_at?->format('d/m/Y H:i'),
            'created_at_iso'             => $lead->created_at?->toIso8601String(),
        ];
    }

    public function formatListItem(SalesLead $lead): array
    {
        $formatted = $this->format($lead);

        return [
            'id'                         => $formatted['id'],
            'nombre'                     => $formatted['nombre'],
            'celular'                    => $formatted['celular'],
            'dni'                        => $formatted['dni'],
            'zona'                       => $formatted['zona'],
            'direccion'                  => $formatted['direccion'],
            'referencia'                 => $formatted['referencia'],
            'plan_nombre'                => $formatted['plan_nombre'] ?? $formatted['plan_interes_nota'],
            'origen'                     => $formatted['origen'],
            'origen_label'               => $formatted['origen_label'],
            'estado'                     => $formatted['estado'],
            'estado_label'               => $formatted['estado_label'],
            'fecha_proximo_contacto'     => $formatted['fecha_proximo_contacto'],
            'fecha_proximo_contacto_iso' => $formatted['fecha_proximo_contacto_iso'],
            'comentario'                 => $formatted['comentario'],
            'registered_by_id'           => $formatted['registered_by_id'],
            'registered_by_name'         => $formatted['registered_by_name'],
            'assigned_to_name'           => $formatted['assigned_to_name'],
            'can_convert'                => $formatted['can_convert'],
            'can_edit'                   => $formatted['can_edit'],
            'can_delete'                 => $formatted['can_delete'],
            'created_at'                 => $formatted['created_at'],
        ];
    }

    private function nullableString(mixed $value): ?string
    {
        $trimmed = trim((string) ($value ?? ''));

        return $trimmed === '' ? null : $trimmed;
    }

    private function normalizeOptionalDni(mixed $value): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) ($value ?? '')) ?? '';

        if ($digits === '') {
            return null;
        }

        if (strlen($digits) !== 8) {
            throw new RuntimeException('El DNI debe tener 8 dígitos.');
        }

        return $digits;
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
