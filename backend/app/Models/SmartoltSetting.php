<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class SmartoltSetting extends Model
{
    protected $table = 'smartolt_settings';

    protected $fillable = [
        'api_key',
        'base_url',
        'is_enabled',
        'test_endpoint',
        'authorization_presets',
        'last_test_status',
        'last_test_message',
        'last_test_at',
    ];

    protected $hidden = [
        'api_key',
    ];

    protected function casts(): array
    {
        return [
            'is_enabled'            => 'boolean',
            'authorization_presets' => 'array',
            'last_test_at'          => 'datetime',
        ];
    }

    public static function defaults(): array
    {
        return [
            'api_key'           => null,
            'base_url'          => null,
            'is_enabled'        => false,
            'test_endpoint'         => 'get_all_onus_details',
            'authorization_presets' => [],
            'last_test_status'      => null,
            'last_test_message' => null,
            'last_test_at'      => null,
        ];
    }

    public function setApiKeyAttribute($value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['api_key'] = null;

            return;
        }

        $this->attributes['api_key'] = Crypt::encryptString($value);
    }

    public function getDecryptedApiKeyAttribute(): ?string
    {
        $value = $this->attributes['api_key'] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function hasApiKey(): bool
    {
        return ! empty($this->attributes['api_key']);
    }
}
