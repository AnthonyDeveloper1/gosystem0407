<?php

namespace App\Services;

use App\Models\CrmWhatsappSetting;
use InvalidArgumentException;

class CrmWhatsappSettingsService
{
    public function get(): CrmWhatsappSetting
    {
        $setting = CrmWhatsappSetting::query()->orderByDesc('id')->first();

        if (! $setting) {
            $setting = CrmWhatsappSetting::create(CrmWhatsappSetting::defaults());
        }

        return $setting;
    }

    public function update(array $data): CrmWhatsappSetting
    {
        $setting = $this->get();
        $normalized = $this->normalizeInput($data);

        $active = array_key_exists('active', $normalized)
            ? (bool) $normalized['active']
            : $setting->active;

        $endpointApi = array_key_exists('endpoint_api', $normalized)
            ? $this->normalizeEndpoint($normalized['endpoint_api'])
            : $setting->endpoint_api;

        $newToken = array_key_exists('api_token', $normalized)
            ? trim((string) ($normalized['api_token'] ?? ''))
            : '';

        $testMode = array_key_exists('test_mode', $normalized)
            ? (bool) $normalized['test_mode']
            : $setting->test_mode;

        $testPhone = array_key_exists('test_phone', $normalized)
            ? $this->nullableString($normalized['test_phone'])
            : $setting->test_phone;

        if ($active) {
            if (empty($endpointApi)) {
                throw new InvalidArgumentException('El endpoint API es obligatorio cuando la integración está activa.');
            }

            if ($newToken === '' && ! $setting->hasApiToken()) {
                throw new InvalidArgumentException('El token API es obligatorio cuando la integración está activa.');
            }

            if ($testMode && empty($testPhone)) {
                throw new InvalidArgumentException('El número de prueba es obligatorio cuando la integración está activa en modo prueba.');
            }
        }

        $payload = [
            'active'        => $active,
            'provider_name' => array_key_exists('provider_name', $normalized)
                ? $this->nullableString($normalized['provider_name'])
                : $setting->provider_name,
            'endpoint_api'  => $endpointApi,
            'test_mode'     => $testMode,
            'test_phone'    => $testPhone,
        ];

        if ($newToken !== '') {
            $payload['api_token'] = $newToken;
        }

        $setting->update($payload);

        return $setting->fresh();
    }

    public function formatForAdmin(CrmWhatsappSetting $setting): array
    {
        return [
            'activo'               => (bool) $setting->active,
            'nombre_proveedor'     => $setting->provider_name,
            'base_url'             => $setting->endpoint_api,
            'api_token_configured' => $setting->hasApiToken(),
            'api_token_masked'     => $this->maskToken($setting->decrypted_api_token),
            'modo_prueba'          => (bool) $setting->test_mode,
            'telefono_prueba'      => $setting->test_phone,
            'updated_at'           => $setting->updated_at?->toIso8601String(),
            'integration_ready'    => $this->isIntegrationReady($setting),
        ];
    }

    public function formatStatus(CrmWhatsappSetting $setting): array
    {
        return [
            'activo'               => (bool) $setting->active,
            'nombre_proveedor'     => $setting->provider_name,
            'api_token_configured' => $setting->hasApiToken(),
            'modo_prueba'          => (bool) $setting->test_mode,
            'integration_ready'  => $this->isIntegrationReady($setting),
            'updated_at'         => $setting->updated_at?->toIso8601String(),
        ];
    }

    private function isIntegrationReady(CrmWhatsappSetting $setting): bool
    {
        return ! empty($setting->endpoint_api) && $setting->hasApiToken();
    }

    private function normalizeInput(array $data): array
    {
        $map = [
            'activo'           => 'active',
            'nombre_proveedor' => 'provider_name',
            'base_url'         => 'endpoint_api',
            'modo_prueba'      => 'test_mode',
            'telefono_prueba'  => 'test_phone',
        ];

        $normalized = $data;

        foreach ($map as $legacy => $current) {
            if (array_key_exists($legacy, $data) && ! array_key_exists($current, $normalized)) {
                $normalized[$current] = $data[$legacy];
            }
        }

        return $normalized;
    }

    private function normalizeEndpoint(mixed $value): ?string
    {
        $url = trim((string) ($value ?? ''));

        if ($url === '') {
            return null;
        }

        return rtrim($url, '/');
    }

    private function nullableString(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    private function maskToken(?string $token): ?string
    {
        if ($token === null || $token === '') {
            return null;
        }

        $length = strlen($token);

        if ($length <= 4) {
            return str_repeat('•', 8);
        }

        return str_repeat('•', min(12, $length - 4)) . substr($token, -4);
    }
}
