<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProspectEvidence extends Model
{
    public const MAX_UPLOAD_BYTES = 8 * 1024 * 1024;

    public const TYPES = [
        'REGISTRO_FACHADA',
        'RECIBO_AGUA_LUZ',
    ];

    protected $table = 'prospect_evidence';

    protected $fillable = [
        'prospect_id',
        'type',
        'title',
        'file_url',
        'thumbnail_url',
        'file_name',
        'mime_type',
        'size_bytes',
        'width',
        'height',
        'created_by_id',
    ];

    public function prospect(): BelongsTo
    {
        return $this->belongsTo(Prospect::class);
    }

    public static function typeLabel(string $type): string
    {
        return match ($type) {
            'REGISTRO_FACHADA' => 'Fachada registrada',
            'RECIBO_AGUA_LUZ'  => 'Recibo agua/luz',
            default            => $type,
        };
    }
}
