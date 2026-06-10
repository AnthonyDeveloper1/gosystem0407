<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable;

    public const ROLES = [
        'admin',
        'vendedora',
        'supervisor',
        'atencion_cliente',
        'tecnico',
    ];

    protected $fillable = [
        'name',
        'email',
        'dni',
        'phone',
        'password',
        'role',
        'active',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password'          => 'hashed',
            'active'            => 'boolean',
        ];
    }

    public function isAdmin(): bool
    {
        return $this->role === 'admin';
    }

    public function isVendedora(): bool
    {
        return $this->role === 'vendedora';
    }

    public function isSupervisor(): bool
    {
        return $this->role === 'supervisor';
    }

    public function isAtencionCliente(): bool
    {
        return $this->role === 'atencion_cliente';
    }

    public function isTecnico(): bool
    {
        return $this->role === 'tecnico';
    }

    /**
     * @param  string|string[]  $roles
     */
    public function hasRole(string|array $roles): bool
    {
        return is_array($roles)
            ? in_array($this->role, $roles, true)
            : $this->role === $roles;
    }
}
