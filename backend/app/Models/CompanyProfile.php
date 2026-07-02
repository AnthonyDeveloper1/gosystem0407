<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CompanyProfile extends Model
{
    protected $fillable = [
        'trade_name',
        'legal_name',
        'ruc',
        'address',
        'country',
        'country_code',
        'timezone',
        'locale',
        'currency',
        'currency_symbol',
        'phone_code',
        'phone',
        'email',
        'block_country_login',
        'portal_name',
        'pwa_app_name',
        'pwa_theme_color',
        'messaging_include_corporate',
        'messaging_include_personal',
    ];

    protected function casts(): array
    {
        return [
            'block_country_login'          => 'boolean',
            'messaging_include_corporate'  => 'boolean',
            'messaging_include_personal'   => 'boolean',
        ];
    }
}
