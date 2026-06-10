<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesGoalSetting extends Model
{
    protected $fillable = [
        'meta_minima_clientes',
        'pago_meta_minima',
        'meta_bono_clientes',
        'pago_meta_bono',
        'fecha_inicio_periodo',
        'fecha_fin_periodo',
        'active',
    ];

    protected function casts(): array
    {
        return [
            'pago_meta_minima'       => 'decimal:2',
            'pago_meta_bono'         => 'decimal:2',
            'fecha_inicio_periodo'   => 'date',
            'fecha_fin_periodo'      => 'date',
            'active'                 => 'boolean',
        ];
    }

    public static function defaults(): array
    {
        return [
            'meta_minima_clientes'   => 9,
            'pago_meta_minima'       => 1130.00,
            'meta_bono_clientes'     => 14,
            'pago_meta_bono'         => 1650.00,
            'fecha_inicio_periodo'   => null,
            'fecha_fin_periodo'      => null,
            'active'                 => true,
        ];
    }
}
