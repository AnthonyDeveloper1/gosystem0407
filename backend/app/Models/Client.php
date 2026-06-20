<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Client extends Model
{
    protected $fillable = [
        'tipo_documento',
        'dni',
        'nombres',
        'apellidos',
        'email',
        'telefono_1',
        'telefono_2',
        'telefono_3',
        'direccion',
        'referencia',
        'notas_tecnicas',
        'departamento',
        'provincia',
        'distrito',
        'latitud',
        'longitud',
        'estado',
        'user_id',
        'plan_id',
        'pppoe_plan_id',
        'modo_cobro',
        'tecnologia',
        'precio_referencia',
        'ciclo_facturacion_id',
        'fecha_instalacion',
        'facturacion_activa',
        'primer_periodo_inicio',
        'primer_periodo_fin',
        'primer_monto_proporcional',
        'primera_factura_generada',
        'mikrotik_user',
        'mikrotik_password',
        'mikrotik_profile',
        'service_status',
        'mikrotik_router_id',
        'ip_address',
        'ip_pool_address_id',
        'network_vlan_id',
        'network_assignment_status',
        'network_assignment_origin',
        'network_assigned_at',
        'network_assignment_message',
        'pon_network_mapping_id',
        'aviso_whatsapp',
        'aviso_email',
    ];

    protected function casts(): array
    {
        return [
            'latitud'           => 'decimal:7',
            'longitud'          => 'decimal:7',
            'precio_referencia'         => 'decimal:2',
            'fecha_instalacion'         => 'date',
            'primer_periodo_inicio'     => 'date',
            'primer_periodo_fin'        => 'date',
            'primer_monto_proporcional' => 'decimal:2',
            'facturacion_activa'        => 'boolean',
            'primera_factura_generada'  => 'boolean',
            'aviso_whatsapp'            => 'boolean',
            'aviso_email'               => 'boolean',
            'network_assigned_at'       => 'datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(MikrotikRouter::class, 'mikrotik_router_id');
    }

    public function pppoePlan(): BelongsTo
    {
        return $this->belongsTo(PppoePlan::class, 'pppoe_plan_id');
    }

    public function billingCycle(): BelongsTo
    {
        return $this->belongsTo(BillingCycle::class, 'ciclo_facturacion_id');
    }

    public function ipPoolAddress(): BelongsTo
    {
        return $this->belongsTo(IpPoolAddress::class, 'ip_pool_address_id');
    }

    public function ponNetworkMapping(): BelongsTo
    {
        return $this->belongsTo(PonNetworkMapping::class, 'pon_network_mapping_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(ClientEvidence::class);
    }

    public function installations(): HasMany
    {
        return $this->hasMany(Installation::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function supportTickets(): HasMany
    {
        return $this->hasMany(SupportTicket::class);
    }

    public function contracts(): HasMany
    {
        return $this->hasMany(ClientContract::class);
    }

    public function actionLogs(): HasMany
    {
        return $this->hasMany(ClientActionLog::class);
    }

    public function getNombreCompletoAttribute(): string
    {
        return trim($this->nombres . ' ' . ($this->apellidos ?? ''));
    }
}
