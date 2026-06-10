<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PppoePlan extends Model
{
    protected $fillable = [
        'router_id',
        'tecnologia',
        'nombre',
        'perfil_mikrotik',
        'precio_base',
        'igv_porcentaje',
        'precio_total',
        'moneda',
        'notas',
        'estado',
    ];

    protected function casts(): array
    {
        return [
            'precio_base'    => 'decimal:2',
            'igv_porcentaje' => 'decimal:2',
            'precio_total'   => 'decimal:2',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(MikrotikRouter::class, 'router_id');
    }
}
