<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    protected $fillable = [
        'client_id',
        'tipo_factura',
        'billing_cycle_id',
        'installation_id',
        'numero',
        'periodo_inicio',
        'periodo_fin',
        'fecha_emision',
        'fecha_limite_pago',
        'fecha_corte',
        'subtotal',
        'igv',
        'total',
        'moneda',
        'estado',
        'fecha_pago',
        'observacion',
    ];

    protected function casts(): array
    {
        return [
            'periodo_inicio'     => 'date',
            'periodo_fin'        => 'date',
            'fecha_emision'      => 'date',
            'fecha_limite_pago'  => 'date',
            'fecha_corte'        => 'date',
            'fecha_pago'         => 'date',
            'subtotal'           => 'decimal:2',
            'igv'                => 'decimal:2',
            'total'              => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function billingCycle(): BelongsTo
    {
        return $this->belongsTo(BillingCycle::class, 'billing_cycle_id');
    }

    public function installation(): BelongsTo
    {
        return $this->belongsTo(Installation::class);
    }
}
