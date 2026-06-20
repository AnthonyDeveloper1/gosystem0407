<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientContract extends Model
{
    public const MAX_UPLOAD_BYTES = 10 * 1024 * 1024;

    public const TYPES = [
        'contrato_servicio',
        'addendum',
        'dni_escaneado',
        'otro',
    ];

    public const STATES = [
        'borrador',
        'vigente',
        'vencido',
        'anulado',
    ];

    protected $fillable = [
        'client_id',
        'tipo',
        'titulo',
        'numero_contrato',
        'file_url',
        'file_name',
        'mime_type',
        'size_bytes',
        'estado',
        'fecha_inicio',
        'fecha_fin',
        'firmado_at',
        'created_by_id',
    ];

    protected function casts(): array
    {
        return [
            'fecha_inicio' => 'date',
            'fecha_fin'    => 'date',
            'firmado_at'   => 'datetime',
            'size_bytes'   => 'integer',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_id');
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'contrato_servicio' => 'Contrato de servicio',
            'addendum'          => 'Addendum',
            'dni_escaneado'     => 'DNI escaneado',
            default             => 'Otro documento',
        };
    }

    public static function stateLabel(string $state): string
    {
        return match ($state) {
            'borrador' => 'Borrador',
            'vigente'  => 'Vigente',
            'vencido'  => 'Vencido',
            'anulado'  => 'Anulado',
            default    => $state,
        };
    }
}
