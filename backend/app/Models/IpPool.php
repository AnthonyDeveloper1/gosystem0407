<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class IpPool extends Model
{
    protected $fillable = [
        'nombre',
        'rango_inicio',
        'rango_fin',
        'uso',
        'descripcion',
        'estado',
    ];

    public function addresses(): HasMany
    {
        return $this->hasMany(IpPoolAddress::class, 'ip_pool_id');
    }
}
