<?php

namespace App\Services;

use App\Models\CompanyProfile;
use App\Models\CutSetting;

class CompanyProfileService
{
    public function getProfile(): CompanyProfile
    {
        return CompanyProfile::query()->firstOrCreate([], $this->defaults());
    }

    public function toPublicArray(): array
    {
        $profile = $this->getProfile();

        return [
            'trade_name'                   => $profile->trade_name,
            'legal_name'                   => $profile->legal_name,
            'ruc'                          => $profile->ruc,
            'address'                      => $profile->address,
            'country'                      => $profile->country,
            'country_code'                 => $profile->country_code,
            'timezone'                     => $profile->timezone,
            'locale'                       => $profile->locale,
            'currency'                     => $profile->currency,
            'currency_symbol'              => $profile->currency_symbol,
            'phone_code'                   => $profile->phone_code,
            'phone'                        => $profile->phone,
            'email'                        => $profile->email,
            'block_country_login'          => $profile->block_country_login,
            'portal_name'                  => $profile->portal_name,
            'pwa_app_name'                 => $profile->pwa_app_name,
            'pwa_theme_color'              => $profile->pwa_theme_color,
            'messaging_include_corporate'  => $profile->messaging_include_corporate,
            'messaging_include_personal'   => $profile->messaging_include_personal,
        ];
    }

    public function update(array $data): array
    {
        $profile = $this->getProfile();
        $profile->fill($data);
        $profile->save();

        $this->syncCutSettings($profile);

        return $this->toPublicArray();
    }

    public function companyName(): string
    {
        return trim((string) $this->getProfile()->trade_name) ?: 'GO Systems';
    }

    public function supportPhone(): string
    {
        $profile = $this->getProfile();
        $phone = trim((string) $profile->phone);

        if ($phone === '') {
            return (string) config('services.whatsapp.support_phone', '');
        }

        $code = trim((string) $profile->phone_code) ?: '+51';
        if ($code !== '' && ! str_starts_with($phone, '+')) {
            return $code . ltrim($phone, '0');
        }

        return $phone;
    }

    public function invoiceCompanyBlock(): array
    {
        $profile = $this->getProfile();

        return [
            'nombre'    => $profile->trade_name,
            'subtitulo' => $profile->legal_name ?: 'Sistema ERP ISP',
            'ruc'       => $profile->ruc,
            'direccion' => $profile->address,
            'telefono'  => $this->supportPhone() ?: null,
            'email'     => $profile->email,
        ];
    }

    private function syncCutSettings(CompanyProfile $profile): void
    {
        $cut = CutSetting::query()->first();
        if (! $cut) {
            return;
        }

        $cut->update([
            'nombre_empresa' => $profile->trade_name,
        ]);
    }

    private function defaults(): array
    {
        return [
            'trade_name'      => (string) config('services.whatsapp.company_name', 'GO Systems'),
            'portal_name'     => (string) config('services.whatsapp.company_name', 'GO Systems'),
            'pwa_app_name'    => (string) config('services.whatsapp.company_name', 'GO Systems'),
            'phone'           => (string) config('services.whatsapp.support_phone', ''),
        ];
    }
}
