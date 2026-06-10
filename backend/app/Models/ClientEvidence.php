<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClientEvidence extends Model
{
    public const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

    public const TYPES = [
        'REGISTRO_FACHADA',
        'RECIBO_AGUA_LUZ',
        'INSTALACION_FACHADA',
        'INSTALACION_ONT',
        'INSTALACION_ROUTER',
        'INSTALACION_CTO',
        'SOPORTE',
        'AVERIA',
        'RETIRO_EQUIPO',
        'OTRO',
    ];

    public const ORIGINS = [
        'REGISTRO',
        'INSTALACION',
        'SOPORTE',
        'RETIRO',
        'SISTEMA',
    ];

    protected $table = 'client_evidence';

    protected $fillable = [
        'client_id',
        'type',
        'title',
        'description',
        'file_url',
        'thumbnail_url',
        'file_name',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'origin',
        'created_by_id',
    ];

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
            'REGISTRO_FACHADA'      => 'Fachada registrada',
            'RECIBO_AGUA_LUZ'       => 'Recibo agua/luz',
            'INSTALACION_FACHADA'   => 'Fachada instalación',
            'INSTALACION_ONT'       => 'ONT instalada',
            'INSTALACION_ROUTER'    => 'Router instalado',
            'INSTALACION_CTO'       => 'Poste / CTO',
            'SOPORTE'               => 'Soporte',
            'AVERIA'                => 'Avería',
            'RETIRO_EQUIPO'         => 'Retiro de equipo',
            default                 => 'Otro',
        };
    }

    public static function originLabel(string $origin): string
    {
        return match ($origin) {
            'REGISTRO'      => 'Registro / Pre-alta',
            'INSTALACION'   => 'Instalación',
            'SOPORTE'       => 'Soporte',
            'RETIRO'        => 'Retiro',
            default         => 'Sistema',
        };
    }
}
