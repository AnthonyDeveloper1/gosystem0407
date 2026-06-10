<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IpPoolAddress extends Model
{
    protected $fillable = [
        'ip_pool_id',
        'ip',
        'estado',
        'ocupado_por',
        'cliente_id',
        'usuario_pppoe',
        'notas',
    ];

    public function pool(): BelongsTo
    {
        return $this->belongsTo(IpPool::class, 'ip_pool_id');
    }
}
