<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingCycle extends Model
{
    public const CODE_15 = 'CICLO_15';

    public const CODE_30 = 'CICLO_30';

    protected $fillable = [
        'nombre',
        'codigo',
        'tipo_facturacion',
        'dia_pago',
        'crear_factura_modo',
        'crear_factura_dias_antes',
        'crear_factura_dias_personalizado',
        'dia_generacion_factura',
        'usar_ultimo_dia_si_no_existe',
        'tipo_periodo',
        'dia_limite_pago',
        'dia_corte',
        'dias_gracia',
        'aplicar_corte',
        'bajar_velocidad',
        'tipo_impuesto',
        'hora_generacion',
        'hora_corte',
        'moneda',
        'igv_porcentaje',
        'impuesto_1',
        'impuesto_2',
        'impuesto_3',
        'estado',
        'ultima_generacion_automatica',
        'ultima_generacion_periodo',
        'es_principal',
    ];

    protected function casts(): array
    {
        return [
            'usar_ultimo_dia_si_no_existe' => 'boolean',
            'bajar_velocidad'              => 'boolean',
            'igv_porcentaje'               => 'decimal:2',
            'impuesto_1'                   => 'decimal:2',
            'impuesto_2'                   => 'decimal:2',
            'impuesto_3'                   => 'decimal:2',
            'es_principal'                 => 'boolean',
            'ultima_generacion_automatica' => 'datetime',
        ];
    }

    public function clients(): HasMany
    {
        return $this->hasMany(Client::class, 'ciclo_facturacion_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'billing_cycle_id');
    }

    public function isActive(): bool
    {
        return $this->estado === 'activo';
    }
}
