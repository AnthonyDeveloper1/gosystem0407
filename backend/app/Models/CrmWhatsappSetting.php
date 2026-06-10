<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

class CrmWhatsappSetting extends Model
{
    protected $table = 'crm_whatsapp_settings';

    protected $fillable = [
        'provider_name',
        'endpoint_api',
        'api_token',
        'test_phone',
        'active',
        'test_mode',
    ];

    protected $hidden = [
        'api_token',
    ];

    protected function casts(): array
    {
        return [
            'active'    => 'boolean',
            'test_mode' => 'boolean',
        ];
    }

    public static function defaults(): array
    {
        return [
            'provider_name' => null,
            'endpoint_api'  => null,
            'api_token'     => null,
            'test_phone'    => null,
            'active'        => false,
            'test_mode'     => true,
        ];
    }

    public function setApiTokenAttribute($value): void
    {
        if ($value === null || $value === '') {
            $this->attributes['api_token'] = null;

            return;
        }

        $this->attributes['api_token'] = Crypt::encryptString($value);
    }

    public function getDecryptedApiTokenAttribute(): ?string
    {
        $value = $this->attributes['api_token'] ?? null;

        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Crypt::decryptString($value);
        } catch (\Throwable) {
            return null;
        }
    }

    public function hasApiToken(): bool
    {
        return ! empty($this->attributes['api_token']);
    }
}
