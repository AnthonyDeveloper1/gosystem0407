<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Zone extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'equipment_withdrawal_months',
        'prorate',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'equipment_withdrawal_months' => 'integer',
            'prorate'                       => 'boolean',
        ];
    }
}
