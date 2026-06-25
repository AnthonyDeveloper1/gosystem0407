<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Prospect extends Model
{
    public const ESTADOS = [
        'pendiente_validacion',
        'en_registro',
        'observado',
        'aprobado',
        'rechazado',
        'en_proceso',
        'finalizado',
        'convertido',
        'pendiente_instalacion',
        'instalado',
    ];

    protected $fillable = [
        'registered_by_id',
        'dni',
        'nombres',
        'apellidos',
        'celular',
        'celular_adicional_1',
        'celular_adicional_2',
        'direccion',
        'referencia',
        'zona',
        'fecha_tentativa_instalacion',
        'turno_tentativo_instalacion',
        'latitud',
        'longitud',
        'pppoe_plan_id',
        'estado',
        'observacion_motivo',
        'motivo_rechazo',
        'client_id',
        'reviewed_by_id',
        'reviewed_at',
        'converted_at',
        'converted_by_id',
    ];

    protected function casts(): array
    {
        return [
            'latitud'                      => 'decimal:7',
            'longitud'                     => 'decimal:7',
            'fecha_tentativa_instalacion'  => 'date',
            'reviewed_at'                  => 'datetime',
            'converted_at'  => 'datetime',
        ];
    }

    public function registeredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registered_by_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(PppoePlan::class, 'pppoe_plan_id');
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function convertedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'converted_by_id');
    }

    public function evidence(): HasMany
    {
        return $this->hasMany(ProspectEvidence::class);
    }

    public static function estadoLabel(string $estado): string
    {
        return match ($estado) {
            'pendiente_validacion'  => 'Pendiente de validación',
            'en_registro'           => 'En registro',
            'observado'             => 'Observado',
            'aprobado'              => 'Aprobado',
            'rechazado'             => 'Rechazado',
            'en_proceso'            => 'En proceso',
            'finalizado'            => 'Finalizado',
            'convertido'            => 'En proceso',
            'pendiente_instalacion' => 'En proceso',
            'instalado'             => 'Finalizado',
            default                 => ucfirst(str_replace('_', ' ', $estado)),
        };
    }
}
