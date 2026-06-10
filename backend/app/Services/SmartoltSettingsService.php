<?php

namespace App\Services;

use App\Models\SmartoltSetting;
use Illuminate\Support\Facades\Cache;
use InvalidArgumentException;

class SmartoltSettingsService
{
    public function get(): SmartoltSetting
    {
        $setting = SmartoltSetting::query()->orderByDesc('id')->first();

        if (! $setting) {
            $setting = SmartoltSetting::create(SmartoltSetting::defaults());
        }

        return $setting;
    }

    public function update(array $data): SmartoltSetting
    {
        $setting = $this->get();

        $baseUrl = array_key_exists('base_url', $data)
            ? $this->normalizeBaseUrlInput($data['base_url'])
            : $setting->base_url;

        $isEnabled = array_key_exists('is_enabled', $data)
            ? (bool) $data['is_enabled']
            : $setting->is_enabled;

        $newApiKey = array_key_exists('api_key', $data)
            ? trim((string) ($data['api_key'] ?? ''))
            : '';

        if ($isEnabled) {
            if (empty($baseUrl)) {
                throw new InvalidArgumentException('La URL base es obligatoria cuando la integración está activa.');
            }

            if ($newApiKey === '' && ! $setting->hasApiKey()) {
                throw new InvalidArgumentException('La API Key es obligatoria cuando la integración está activa.');
            }
        }

        $testEndpoint = array_key_exists('test_endpoint', $data)
            ? app(SmartoltService::class)->resolveTestEndpointKey($data['test_endpoint'])
            : ($setting->test_endpoint ?: SmartoltService::DEFAULT_TEST_ENDPOINT);

        $payload = [
            'base_url'      => $baseUrl,
            'is_enabled'    => $isEnabled,
            'test_endpoint' => $testEndpoint,
        ];

        if (array_key_exists('authorization_presets', $data)) {
            $payload['authorization_presets'] = $this->normalizeAuthorizationPresets($data['authorization_presets']);
        }

        if ($newApiKey !== '') {
            $payload['api_key'] = $newApiKey;
        }

        $setting->update($payload);

        if (array_key_exists('authorization_presets', $payload)) {
            Cache::forget('smartolt.portal.authorization_presets.v1');
        }

        return $setting->fresh();
    }

    public function recordTestResult(SmartoltSetting $setting, bool $success, string $message): SmartoltSetting
    {
        $setting->update([
            'last_test_status'  => $success ? 'connected' : 'error',
            'last_test_message' => $message,
            'last_test_at'      => now(),
        ]);

        return $setting->fresh();
    }

    public function formatForAdmin(SmartoltSetting $setting): array
    {
        $smartoltService = app(SmartoltService::class);

        return [
            'base_url'            => $setting->base_url,
            'is_enabled'          => (bool) $setting->is_enabled,
            'test_endpoint'       => $smartoltService->resolveTestEndpointKey($setting->test_endpoint),
            'test_endpoint_options' => $smartoltService->testEndpointOptions(),
            'api_key_configured'  => $setting->hasApiKey(),
            'api_key_masked'      => $this->maskApiKey($setting->decrypted_api_key),
            'last_test_status'    => $setting->last_test_status,
            'last_test_message'   => $setting->last_test_message,
            'last_test_at'        => $setting->last_test_at?->toIso8601String(),
            'integration_ready'       => $this->isIntegrationReady($setting),
            'authorization_presets'   => $setting->authorization_presets ?? [],
            'updated_at'              => $setting->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function getAuthorizationPresets(SmartoltSetting $setting): array
    {
        return $this->normalizeAuthorizationPresets($setting->authorization_presets ?? []);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function normalizeAuthorizationPresets(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $normalized = [];

        foreach ($value as $index => $preset) {
            if (! is_array($preset)) {
                continue;
            }

            $id = trim((string) ($preset['id'] ?? ''));
            $name = trim((string) ($preset['name'] ?? ''));
            $oltId = trim((string) ($preset['olt_id'] ?? ''));
            $vlan = $preset['vlan'] ?? null;
            $zone = trim((string) ($preset['zone'] ?? ''));
            $onuMode = trim((string) ($preset['onu_mode'] ?? $preset['mode'] ?? ''));
            $ponType = strtolower(trim((string) ($preset['pon_type'] ?? 'gpon')));

            if ($id === '' || $name === '' || $oltId === '' || $zone === '' || $onuMode === '' || $vlan === null || $vlan === '') {
                continue;
            }

            $normalized[] = [
                'id'                         => $id,
                'name'                       => $name,
                'olt_id'                     => $oltId,
                'olt_name'                   => trim((string) ($preset['olt_name'] ?? '')) ?: null,
                'pon_type'                   => $ponType !== '' ? $ponType : 'gpon',
                'onu_type'                   => trim((string) ($preset['onu_type'] ?? '')) ?: null,
                'onu_mode'                   => $this->normalizeOnuMode($onuMode),
                'vlan'                       => (string) $vlan,
                'zone'                       => $zone,
                'upload_speed_profile_name'  => trim((string) ($preset['upload_speed_profile_name'] ?? '')) ?: null,
                'download_speed_profile_name'=> trim((string) ($preset['download_speed_profile_name'] ?? '')) ?: null,
                'custom_profile'             => trim((string) ($preset['custom_profile'] ?? '')) ?: null,
                'raw'                        => is_array($preset['raw'] ?? null) ? $preset['raw'] : null,
            ];
        }

        return array_values($normalized);
    }

    private function normalizeOnuMode(string $mode): string
    {
        $value = strtolower($mode);

        return match ($value) {
            'bridge', 'bridging' => 'Bridging',
            'routing', 'route'   => 'Routing',
            default              => $mode,
        };
    }

    public function isIntegrationReady(SmartoltSetting $setting): bool
    {
        return ! empty($setting->base_url) && $setting->hasApiKey();
    }

    private function normalizeBaseUrlInput(mixed $value): ?string
    {
        $text = trim((string) ($value ?? ''));

        return $text === '' ? null : $text;
    }

    private function maskApiKey(?string $apiKey): ?string
    {
        if ($apiKey === null || $apiKey === '') {
            return null;
        }

        $length = strlen($apiKey);

        if ($length <= 4) {
            return str_repeat('*', 12);
        }

        return str_repeat('*', 12) . substr($apiKey, -4);
    }
}
