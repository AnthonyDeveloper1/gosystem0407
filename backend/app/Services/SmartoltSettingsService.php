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

        if (array_key_exists('provisioning_config', $data)) {
            $payload['provisioning_config'] = $this->normalizeProvisioningConfig($data['provisioning_config']);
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
            'provisioning_config'   => $this->getProvisioningConfig($setting),
            'updated_at'              => $setting->updated_at?->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function getProvisioningConfig(?SmartoltSetting $setting = null): array
    {
        $setting ??= $this->get();

        return $this->normalizeProvisioningConfig($setting->provisioning_config ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultProvisioningConfig(): array
    {
        return [
            'enabled'                          => true,
            'tr069_profile'                    => 'SmartOLT',
            'mgmt_vlan_id'                     => '3002',
            'mgmt_vlan_name'                   => 'TR069_MA5608T',
            'provision_mgmt_ip'                => true,
            'provision_tr069'                  => true,
            'provision_wan_pppoe'              => true,
            'provision_mikrotik_rb'            => true,
            'resync_after_provision'           => true,
            'auto_provision_after_authorize'   => true,
            'resolve_external_id_attempts'     => 3,
            'resolve_external_id_delay_seconds'=> 5,
            'rx_poll_attempts'                 => 4,
            'rx_poll_delay_seconds'            => 3,
            'wait_tr069_before_wan'            => true,
            'tr069_wait_attempts'              => 8,
            'tr069_wait_delay_seconds'         => 4,
            'zte_tr069_wait_attempts'          => 15,
            'zte_tr069_wait_delay_seconds'     => 5,
            'zte_tr069_extra_wait_seconds'     => 12,
            'zte_resync_before_wan'            => true,
            'wan_pppoe_retry_attempts'         => 3,
            'wan_pppoe_retry_delay_seconds'    => 8,
            'wifi_port'                        => 'wifi_0/1',
            'wifi_vlan'                        => '10',
            'wifi_dhcp'                        => 'From ONU',
            'wifi_authentication_mode'         => 'WPA2',
            'wifi_resync_after'                => false,
            'wifi_reboot_after'                => true,
            'wifi_reboot_wait_seconds'         => 50,
            'wifi_poll_attempts'               => 6,
            'wifi_poll_delay_seconds'          => 4,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function normalizeProvisioningConfig(mixed $value): array
    {
        $defaults = $this->defaultProvisioningConfig();
        if (! is_array($value)) {
            return $defaults;
        }

        return [
            'enabled'                          => (bool) ($value['enabled'] ?? $defaults['enabled']),
            'tr069_profile'                    => trim((string) ($value['tr069_profile'] ?? $defaults['tr069_profile'])) ?: $defaults['tr069_profile'],
            'mgmt_vlan_id'                     => trim((string) ($value['mgmt_vlan_id'] ?? $defaults['mgmt_vlan_id'])) ?: $defaults['mgmt_vlan_id'],
            'mgmt_vlan_name'                   => trim((string) ($value['mgmt_vlan_name'] ?? $defaults['mgmt_vlan_name'])) ?: null,
            'provision_mgmt_ip'                => (bool) ($value['provision_mgmt_ip'] ?? $defaults['provision_mgmt_ip']),
            'provision_tr069'                  => (bool) ($value['provision_tr069'] ?? $defaults['provision_tr069']),
            'provision_wan_pppoe'              => (bool) ($value['provision_wan_pppoe'] ?? $defaults['provision_wan_pppoe']),
            'provision_mikrotik_rb'            => (bool) ($value['provision_mikrotik_rb'] ?? $defaults['provision_mikrotik_rb']),
            'resync_after_provision'           => (bool) ($value['resync_after_provision'] ?? $defaults['resync_after_provision']),
            'auto_provision_after_authorize'   => (bool) ($value['auto_provision_after_authorize'] ?? $defaults['auto_provision_after_authorize']),
            'resolve_external_id_attempts'     => max(1, (int) ($value['resolve_external_id_attempts'] ?? $defaults['resolve_external_id_attempts'])),
            'resolve_external_id_delay_seconds'=> max(0, (int) ($value['resolve_external_id_delay_seconds'] ?? $defaults['resolve_external_id_delay_seconds'])),
            'rx_poll_attempts'                 => max(1, (int) ($value['rx_poll_attempts'] ?? $defaults['rx_poll_attempts'])),
            'rx_poll_delay_seconds'            => max(1, (int) ($value['rx_poll_delay_seconds'] ?? $defaults['rx_poll_delay_seconds'])),
            'wait_tr069_before_wan'            => (bool) ($value['wait_tr069_before_wan'] ?? $defaults['wait_tr069_before_wan']),
            'tr069_wait_attempts'              => max(1, (int) ($value['tr069_wait_attempts'] ?? $defaults['tr069_wait_attempts'])),
            'tr069_wait_delay_seconds'         => max(1, (int) ($value['tr069_wait_delay_seconds'] ?? $defaults['tr069_wait_delay_seconds'])),
            'zte_tr069_wait_attempts'          => max(1, (int) ($value['zte_tr069_wait_attempts'] ?? $defaults['zte_tr069_wait_attempts'])),
            'zte_tr069_wait_delay_seconds'     => max(1, (int) ($value['zte_tr069_wait_delay_seconds'] ?? $defaults['zte_tr069_wait_delay_seconds'])),
            'zte_tr069_extra_wait_seconds'     => max(0, (int) ($value['zte_tr069_extra_wait_seconds'] ?? $defaults['zte_tr069_extra_wait_seconds'])),
            'zte_resync_before_wan'            => (bool) ($value['zte_resync_before_wan'] ?? $defaults['zte_resync_before_wan']),
            'wan_pppoe_retry_attempts'         => max(1, (int) ($value['wan_pppoe_retry_attempts'] ?? $defaults['wan_pppoe_retry_attempts'])),
            'wan_pppoe_retry_delay_seconds'    => max(1, (int) ($value['wan_pppoe_retry_delay_seconds'] ?? $defaults['wan_pppoe_retry_delay_seconds'])),
            'wifi_port'                        => trim((string) ($value['wifi_port'] ?? $defaults['wifi_port'])) ?: $defaults['wifi_port'],
            'wifi_vlan'                        => trim((string) ($value['wifi_vlan'] ?? $defaults['wifi_vlan'])) ?: $defaults['wifi_vlan'],
            'wifi_dhcp'                        => trim((string) ($value['wifi_dhcp'] ?? $defaults['wifi_dhcp'])) ?: $defaults['wifi_dhcp'],
            'wifi_authentication_mode'         => trim((string) ($value['wifi_authentication_mode'] ?? $defaults['wifi_authentication_mode'])) ?: $defaults['wifi_authentication_mode'],
            'wifi_resync_after'                => (bool) ($value['wifi_resync_after'] ?? $defaults['wifi_resync_after']),
            'wifi_reboot_after'                => (bool) ($value['wifi_reboot_after'] ?? $defaults['wifi_reboot_after']),
            'wifi_reboot_wait_seconds'         => max(15, (int) ($value['wifi_reboot_wait_seconds'] ?? $defaults['wifi_reboot_wait_seconds'])),
            'wifi_poll_attempts'               => max(1, (int) ($value['wifi_poll_attempts'] ?? $defaults['wifi_poll_attempts'])),
            'wifi_poll_delay_seconds'          => max(1, (int) ($value['wifi_poll_delay_seconds'] ?? $defaults['wifi_poll_delay_seconds'])),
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
     * Resuelve el preajuste de autorización SmartOLT para un OLT.
     *
     * @return array<string, mixed>
     */
    public function resolveAuthorizationPresetForOlt(string $oltId, ?string $onuType = null): array
    {
        $oltId = trim($oltId);
        if ($oltId === '') {
            throw new \InvalidArgumentException('OLT ID inválido para resolver preajuste.');
        }

        $presets = $this->getAuthorizationPresets($this->get());
        $onuType = strtoupper(trim((string) $onuType));

        if ($onuType !== '') {
            foreach ($presets as $preset) {
                if ((string) ($preset['olt_id'] ?? '') !== $oltId) {
                    continue;
                }

                $presetType = strtoupper(trim((string) ($preset['onu_type'] ?? '')));
                if ($presetType !== '' && $presetType === $onuType) {
                    return $preset;
                }
            }
        }

        foreach ($presets as $preset) {
            if ((string) ($preset['olt_id'] ?? '') === $oltId) {
                return $preset;
            }
        }

        throw new \RuntimeException(
            "No hay preajuste SmartOLT configurado para OLT {$oltId}. Configure preajustes en Configuración → SmartOLT."
        );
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

    public static function sanitizeAuthorizeField(?string $value, int $maxLength = 500): ?string
    {
        $text = trim((string) ($value ?? ''));
        if ($text === '') {
            return null;
        }

        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        if (is_string($ascii) && $ascii !== '') {
            $text = $ascii;
        }

        $text = str_replace(['#', '°'], '', $text);
        $text = preg_replace('/[^\p{L}\p{N}\s.,()\-\/]/u', '', $text) ?? '';
        $text = preg_replace('/\s+/u', ' ', trim($text)) ?? '';

        if ($text === '') {
            return null;
        }

        return mb_substr($text, 0, max(1, $maxLength));
    }

    public function defaultAuthorizationFallbackOnuType(string $oltId, string $onuType): ?string
    {
        $onuType = strtoupper(trim($onuType));
        if ($onuType === '') {
            return null;
        }

        if (str_starts_with($onuType, 'HG8145')) {
            return (string) preg_replace('/^HG/', 'EG', $onuType);
        }

        if (str_starts_with($onuType, 'HS8145')) {
            return (string) preg_replace('/^HS/', 'EG', $onuType);
        }

        if (str_starts_with($onuType, 'ZTEG')) {
            return 'F660';
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    public function resolveProvisioningConfigForInstallation(?\App\Models\Installation $installation = null): array
    {
        return $this->resolveProvisioningConfigForOlt($installation?->smartolt_olt_id);
    }

    /**
     * Resuelve la configuración de aprovisionamiento según el OLT.
     *
     * @return array<string, mixed>
     */
    public function resolveProvisioningConfigForOlt(?string $oltId = null): array
    {
        $config = $this->getProvisioningConfig();
        $override = $this->findOltProvisioningOverride($oltId);

        if (is_array($override)) {
            if (! empty($override['mgmt_vlan_id'])) {
                $config['mgmt_vlan_id'] = (string) $override['mgmt_vlan_id'];
            }
            if (! empty($override['mgmt_vlan_name'])) {
                $config['mgmt_vlan_name'] = (string) $override['mgmt_vlan_name'];
            }
            if (! empty($override['tr069_profile'])) {
                $config['tr069_profile'] = (string) $override['tr069_profile'];
            }
        }

        return $config;
    }

    /**
     * Overrides de aprovisionamiento por OLT (VLAN de gestión TR-069).
     *
     * @return array<int, array<string, mixed>>
     */
    public function defaultOltProvisioningOverrides(): array
    {
        return [
            [
                'olt_id'         => '1',
                'mgmt_vlan_id'   => '2002',
                'mgmt_vlan_name' => 'TR069_MA5800',
            ],
            [
                'olt_id'         => '6',
                'mgmt_vlan_id'   => '3002',
                'mgmt_vlan_name' => 'TR069_MA5608T',
            ],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findOltProvisioningOverride(?string $oltId, ?SmartoltSetting $setting = null): ?array
    {
        $oltId = trim((string) $oltId);
        if ($oltId === '') {
            return null;
        }

        $setting ??= $this->get();
        $custom = $setting->provisioning_config['olt_overrides'] ?? null;
        $overrides = is_array($custom) && $custom !== []
            ? $custom
            : $this->defaultOltProvisioningOverrides();

        foreach ($overrides as $override) {
            if (! is_array($override)) {
                continue;
            }

            if ((string) ($override['olt_id'] ?? '') === $oltId) {
                return $override;
            }
        }

        return null;
    }
}
