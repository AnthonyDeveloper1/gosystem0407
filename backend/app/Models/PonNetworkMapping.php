<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PonNetworkMapping extends Model
{
    public const PON_TYPES = ['gpon', 'epon'];

    public const ESTADOS = ['activo', 'inactivo'];

    protected $fillable = [
        'smartolt_olt_id',
        'smartolt_olt_name',
        'board',
        'port',
        'pon_type',
        'client_vlan_id',
        'vlan_id',
        'mikrotik_router_id',
        'ip_pool_id',
        'zona',
        'estado',
        'observacion',
    ];

    protected function casts(): array
    {
        return [
            'client_vlan_id' => 'integer',
            'vlan_id'        => 'integer',
        ];
    }

    public function router(): BelongsTo
    {
        return $this->belongsTo(MikrotikRouter::class, 'mikrotik_router_id');
    }

    public function ipPool(): BelongsTo
    {
        return $this->belongsTo(IpPool::class, 'ip_pool_id');
    }

    public function isActive(): bool
    {
        return $this->estado === 'activo';
    }

    public static function normalizePonType(?string $type): string
    {
        $value = strtolower(trim((string) $type));

        return in_array($value, self::PON_TYPES, true) ? $value : 'gpon';
    }
}
