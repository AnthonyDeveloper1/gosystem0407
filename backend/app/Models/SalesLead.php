<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesLead extends Model
{
    public const ORIGENES = [
        'whatsapp',
        'facebook',
        'tiktok',
        'referido',
        'volante',
        'campo',
        'web',
        'otro',
    ];

    public const ESTADOS = [
        'nuevo',
        'contactado',
        'interesado',
        'quiere_promocion',
        'no_responde',
        'sin_cobertura',
        'recontactar',
        'convertido',
        'perdido',
    ];

    public const ESTADOS_ABIERTOS = [
        'nuevo',
        'contactado',
        'interesado',
        'quiere_promocion',
        'no_responde',
        'sin_cobertura',
        'recontactar',
    ];

    protected $fillable = [
        'registered_by_id',
        'assigned_to_id',
        'nombre',
        'celular',
        'dni',
        'zona',
        'direccion',
        'referencia',
        'pppoe_plan_id',
        'plan_interes_nota',
        'origen',
        'estado',
        'fecha_proximo_contacto',
        'comentario',
        'ultimo_contacto_at',
        'prospect_id',
        'converted_at',
        'converted_by_id',
        'reassigned_at',
        'reassigned_by_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha_proximo_contacto' => 'date',
            'ultimo_contacto_at'     => 'datetime',
            'converted_at'           => 'datetime',
            'reassigned_at'          => 'datetime',
        ];
    }

    public static function origenLabel(string $origen): string
    {
        return match ($origen) {
            'whatsapp' => 'WhatsApp',
            'facebook' => 'Facebook',
            'tiktok'   => 'TikTok',
            'referido' => 'Referido',
            'volante'  => 'Volante',
            'campo'    => 'Campo',
            'web'      => 'Web',
            'otro'     => 'Otro',
            default    => ucfirst(str_replace('_', ' ', $origen)),
        };
    }

    public static function estadoLabel(string $estado): string
    {
        return match ($estado) {
            'nuevo'            => 'Nuevo',
            'contactado'       => 'Contactado',
            'interesado'       => 'Interesado',
            'quiere_promocion' => 'Quiere promoción',
            'no_responde'      => 'No responde',
            'sin_cobertura'    => 'Sin cobertura',
            'recontactar'      => 'Recontactar',
            'convertido'       => 'Convertido',
            'perdido'          => 'Perdido',
            default            => ucfirst(str_replace('_', ' ', $estado)),
        };
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by_id');
    }

    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PppoePlan::class, 'pppoe_plan_id');
    }

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public function convertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by_id');
    }

    public function reassignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reassigned_by_id');
    }

    public function isConvertible(): bool
    {
        return ! in_array($this->estado, ['convertido', 'perdido'], true)
            && $this->prospect_id === null;
    }

    public function hasActiveProspect(): bool
    {
        if ($this->prospect_id === null) {
            return false;
        }

        $this->loadMissing('prospect');

        return $this->prospect !== null;
    }

    public function isOrphanConverted(): bool
    {
        return $this->estado === 'convertido' && ! $this->hasActiveProspect();
    }

    public function isDeletable(): bool
    {
        if ($this->estado === 'convertido') {
            return $this->isOrphanConverted();
        }

        return $this->prospect_id === null;
    }
}
