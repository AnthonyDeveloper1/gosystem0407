<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class BillingSetting extends Model
{
    protected $fillable = [
        'modo_facturacion',
        'dia_generacion_factura',
        'usar_ultimo_dia_si_no_existe',
        'dia_inicio_periodo',
        'dia_limite_pago',
        'dia_corte',
        'dias_gracia',
        'hora_generacion',
        'hora_corte',
        'moneda',
        'igv_porcentaje',
        'facturacion_automatica',
        'corte_automatico',
        'estado',
        'max_servicios_por_abonado',
        'ultima_generacion_automatica',
        'ultima_generacion_ciclo',
    ];

    protected function casts(): array
    {
        return [
            'usar_ultimo_dia_si_no_existe' => 'boolean',
            'facturacion_automatica'        => 'boolean',
            'corte_automatico'              => 'boolean',
            'igv_porcentaje'                => 'decimal:2',
            'ultima_generacion_automatica'  => 'datetime',
        ];
    }

    public static function defaults(): array
    {
        return [
            'modo_facturacion'              => 'prepago',
            'dia_generacion_factura'        => 30,
            'usar_ultimo_dia_si_no_existe'  => true,
            'dia_inicio_periodo'            => 1,
            'dia_limite_pago'               => 5,
            'dia_corte'                     => 6,
            'dias_gracia'                   => 5,
            'hora_generacion'               => '09:00',
            'hora_corte'                    => '13:00',
            'moneda'                        => 'PEN',
            'igv_porcentaje'                => 18.00,
            'facturacion_automatica'        => false,
            'corte_automatico'              => false,
            'estado'                        => 'activo',
            'max_servicios_por_abonado'     => 2,
        ];
    }
}
