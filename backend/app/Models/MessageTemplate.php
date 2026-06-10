<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MessageTemplate extends Model
{
    protected $fillable = [
        'code',
        'name',
        'event',
        'channel',
        'content',
        'active',
        'description',
        'available_variables',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'active'              => 'boolean',
            'available_variables' => 'array',
            'sort_order'          => 'integer',
        ];
    }
}
