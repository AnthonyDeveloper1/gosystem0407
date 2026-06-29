<?php

namespace App\Services;

use App\Support\OnuSerialNormalizer;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SmartoltPortalService
{
    private const CACHE_TTL_SECONDS = 600;

    private const MIN_REFRESH_INTERVAL_SECONDS = 600;

    private const STALE_TTL_SECONDS = 86400;

    private const MAX_GET_ALL_ONUS_PER_HOUR = 15;

    private const CACHE_CONFIGURED = 'smartolt.portal.configured_onus.v4';

    private const CACHE_STALE = 'smartolt.portal.configured_onus.stale';

    private const CACHE_META = 'smartolt.portal.cache_meta';

    private const PENDING_CACHE_TTL_SECONDS = 180;

    private const CACHE_PENDING = 'smartolt.portal.pending_onus.v1';

    private const CACHE_PENDING_STALE = 'smartolt.portal.pending_onus.stale';

    private const CACHE_UNAUTHORIZED = 'smartolt.portal.pending_onus.v1';

    private const FETCH_LOCK = 'smartolt.portal.fetch_lock';

    private const PENDING_FETCH_LOCK = 'smartolt.portal.pending_fetch_lock';

    private const CONFIGURED_PATH = '/api/onu/get_all_onus_details';

    private const PENDING_PATH = '/api/onu/unconfigured_onus';

    private const PENDING_PATH_PER_OLT = '/api/onu/unconfigured_onus_for_olt';

    private const AUTHORIZE_PATH = '/api/onu/authorize_onu';

    private const ENABLE_TR069_PATH = '/api/onu/enable_tr069';

    private const SET_MGMT_IP_DHCP_PATH = '/api/onu/set_onu_mgmt_ip_dhcp';

    private const SET_WAN_PPPOE_PATH = '/api/onu/set_onu_wan_mode_pppoe';

    private const RESYNC_CONFIG_PATH = '/api/onu/resync_config';

    private const PRESETS_CACHE_TTL_SECONDS = 600;

    private const CACHE_PRESETS = 'smartolt.portal.authorization_presets.v1';

    /** @var array<int, string> */
    private const PRESET_PROBE_PATHS = [
        '/api/onu/get_authorization_presets',
        '/api/onu/authorization_presets',
        '/api/onu/get_onu_authorization_presets',
        '/api/onu/onu_authorization_presets',
        '/api/system/get_authorization_presets',
        '/api/system/get_onu_authorization_presets',
    ];

    private const STATUS_FIELD = 'status';

    /** @var array<int, string> */
    private const SIGNAL_FIELDS = ['signal_1310', 'signal', 'signal_1490'];

    public const RX_THRESHOLD_DBM = -24.0;

    public function __construct(
        private readonly SmartoltService $smartoltService,
        private readonly SmartoltSettingsService $settingsService,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function getDashboard(bool $refresh = false): array
    {
        $this->assertIntegrationReady();

        $configured = $this->getConfiguredOnusPayload($refresh);
        $rawItems = $configured['raw_items'] ?? [];
        $liveRefresh = ($configured['cache_meta']['source'] ?? null) === 'live';
        $unauthorized = $this->getPendingOnusPayload(false);

        $summary = $this->assembleSummaryFromConfigured($configured, $rawItems);
        $summary['waiting_authorization'] = $unauthorized['total'];
        $summary['gpon_waiting'] = $unauthorized['total'];
        $summary['diagnostics'] = $this->buildDiagnostics($rawItems, $summary);

        $configuredPublic = $configured;
        unset($configuredPublic['raw_items']);

        return [
            'summary'      => $summary,
            'configured'   => $configuredPublic,
            'unauthorized' => $unauthorized,
            'cache_meta'   => $configured['cache_meta'] ?? $this->buildCacheMetaResponse('cache'),
        ];
    }

    public function getSummary(bool $refresh = false): array
    {
        $this->assertIntegrationReady();

        $configured = $this->getConfiguredOnusPayload($refresh);

        return $this->assembleSummaryFromConfigured($configured, $configured['raw_items'] ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    public function getConfiguredOnus(bool $refresh = false): array
    {
        $this->assertIntegrationReady();

        $payload = $this->getConfiguredOnusPayload($refresh);
        unset($payload['raw_items'], $payload['summary']);

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function getPendingOnus(bool $force = false): array
    {
        $this->assertIntegrationReady();

        return $this->getPendingOnusPayload($force);
    }

    public function getUnauthorizedOnus(bool $force = false): array
    {
        return $this->getPendingOnus($force);
    }

    /**
     * @return array<string, mixed>
     */
    public function getAuthorizationPresets(): array
    {
        $this->assertIntegrationReady();

        $cached = Cache::get(self::CACHE_PRESETS);
        if (is_array($cached)) {
            $cached['cached'] = true;

            return $cached;
        }

        $probeAttempts = [];
        foreach (self::PRESET_PROBE_PATHS as $path) {
            $attempt = $this->probeAuthorizationPresetsPath($path);
            $probeAttempts[] = $attempt;

            if (($attempt['ok'] ?? false) && ! empty($attempt['items'])) {
                $payload = $this->buildAuthorizationPresetsPayload(
                    $this->normalizeAuthorizationPresetsFromApi($attempt['items']),
                    'smartolt_api',
                    $path,
                    $probeAttempts,
                    null,
                );
                Cache::put(self::CACHE_PRESETS, $payload, self::PRESETS_CACHE_TTL_SECONDS);

                return $payload;
            }
        }

        $configured = $this->settingsService->getAuthorizationPresets($this->settingsService->get());
        $notice = $configured === []
            ? 'SmartOLT no expone un endpoint público para listar preajustes en esta instancia. Configure los preajustes en Configuración SmartOLT.'
            : 'Preajustes cargados desde configuración local de GO Systems.';

        $payload = $this->buildAuthorizationPresetsPayload(
            $configured,
            'configured',
            null,
            $probeAttempts,
            $notice,
        );

        Cache::put(self::CACHE_PRESETS, $payload, self::PRESETS_CACHE_TTL_SECONDS);

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public function authorizePendingOnu(string $sn, array $input): array
    {
        $this->assertIntegrationReady();

        $sn = strtoupper(trim($sn));
        if ($sn === '') {
            throw new RuntimeException('Debe indicar el SN/MAC de la ONU pendiente.');
        }

        $presetId = trim((string) ($input['authorization_preset_id'] ?? ''));
        $name = trim((string) ($input['name'] ?? ''));
        if ($presetId === '' || $name === '') {
            throw new RuntimeException('El preajuste y el nombre de la ONU son obligatorios.');
        }

        $preset = $this->findAuthorizationPreset($presetId);
        if ($preset === null) {
            throw new RuntimeException('El preajuste seleccionado no existe o no está configurado.');
        }

        $pending = $this->findPendingOnuBySn($sn, true);
        if ($pending === null) {
            throw new RuntimeException("La ONU {$sn} no está pendiente de autorización en SmartOLT.");
        }

        $this->validatePendingMatchesPreset($pending, $preset);

        $body = $this->buildAuthorizeOnuPayload($pending, $preset, $input);
        $setting = $this->settingsService->get();
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
        $urlCalled = $this->smartoltService->buildApiUrl((string) $baseUrl, self::AUTHORIZE_PATH);

        try {
            $response = $this->smartoltService->requestForm(
                'POST',
                self::AUTHORIZE_PATH,
                $body,
                timeoutSeconds: SmartoltService::AUTHORIZE_TIMEOUT_SECONDS,
            );
            $smartoltBody = $response['body'];
            $smartoltMessage = $this->extractSmartoltMessage($smartoltBody);
            $diagnostics = [
                'endpoint'         => self::AUTHORIZE_PATH,
                'method'           => 'POST',
                'content_type'     => 'application/x-www-form-urlencoded',
                'url_called'       => $urlCalled,
                'status_code'      => $response['status'],
                'required_fields'  => ['olt_id', 'pon_type', 'sn', 'onu_type', 'onu_mode', 'vlan', 'zone', 'name'],
                'optional_fields'  => ['board', 'port', 'custom_profile', 'address_or_comment', 'onu_external_id', 'upload_speed_profile_name', 'download_speed_profile_name'],
                'payload_sent'     => $body,
                'response_summary' => $this->summarizeAuthorizeResponse($smartoltBody, $response['raw_body']),
                'smartolt_message' => $smartoltMessage,
            ];

            if (! $response['ok'] || $this->responseIndicatesSmartoltFailure($smartoltBody)) {
                $recovered = $this->recoverAuthorizedOnuAfterError(
                    $sn,
                    $presetId,
                    $preset,
                    $smartoltMessage ?? "SmartOLT rechazó la autorización (HTTP {$response['status']}).",
                );
                if ($recovered !== null) {
                    $recovered['data']['diagnostics'] = $diagnostics;
                    $recovered['data']['smartolt_response'] = $this->summarizeAuthorizeResponse($smartoltBody, $response['raw_body']);

                    return $recovered;
                }

                $message = $smartoltMessage
                    ?? "SmartOLT rechazó la autorización (HTTP {$response['status']}).";

                Log::warning('SmartOLT authorize ONU failed', [
                    'sn'      => $sn,
                    'preset'  => $presetId,
                    'message' => $message,
                ]);

                return [
                    'success' => false,
                    'message' => $message,
                    'data'    => [
                        'sn'          => $sn,
                        'preset_id'   => $presetId,
                        'diagnostics' => $diagnostics,
                    ],
                ];
            }

            Cache::forget(self::CACHE_PENDING);

            Log::info('SmartOLT ONU authorized', [
                'sn'     => $sn,
                'preset' => $preset['name'] ?? $presetId,
            ]);

            return [
                'success' => true,
                'message' => $smartoltMessage ?? 'ONU autorizada correctamente en SmartOLT.',
                'data'    => [
                    'sn'               => $sn,
                    'preset_id'        => $presetId,
                    'preset_name'      => $preset['name'] ?? null,
                    'smartolt_response'=> $this->summarizeAuthorizeResponse($smartoltBody, $response['raw_body']),
                    'diagnostics'      => $diagnostics,
                ],
            ];
        } catch (\Throwable $e) {
            Log::error('SmartOLT authorize ONU unexpected error', [
                'sn'      => $sn,
                'preset'  => $presetId,
                'message' => $e->getMessage(),
            ]);

            $recovered = $this->recoverAuthorizedOnuAfterError(
                $sn,
                $presetId,
                $preset,
                $e->getMessage(),
                $this->isTransientSmartoltError($e),
            );
            if ($recovered !== null) {
                return $recovered;
            }

            throw new RuntimeException('No se pudo autorizar la ONU en SmartOLT: ' . $e->getMessage());
        }
    }

    /**
     * @param  array<string, mixed>|null  $preset
     * @return array<string, mixed>|null
     */
    private function recoverAuthorizedOnuAfterError(
        string $sn,
        string $presetId,
        ?array $preset,
        ?string $errorMessage = null,
        bool $retryWithDelays = false,
    ): ?array {
        $delays = $retryWithDelays ? [0, 3, 6] : [0];

        foreach ($delays as $delay) {
            if ($delay > 0) {
                sleep($delay);
            }

            Cache::forget(self::CACHE_PENDING);

            $stillPending = $this->findPendingOnuBySn($sn, true) !== null;
            if ($stillPending) {
                continue;
            }

            if ($this->findConfiguredOnuBySn($sn, true) === null) {
                continue;
            }

            Log::info('SmartOLT authorize ONU recovered from configured check', [
                'sn'    => $sn,
                'error' => $errorMessage,
                'delay' => $delay,
            ]);

            return [
                'success' => true,
                'message' => 'ONU autorizada en SmartOLT. Estado verificado tras demora en la respuesta.',
                'data'    => [
                    'sn'          => $sn,
                    'preset_id'   => $presetId,
                    'preset_name' => $preset['name'] ?? null,
                    'recovered'   => true,
                ],
            ];
        }

        return null;
    }

    private function isTransientSmartoltError(\Throwable $e): bool
    {
        $msg = strtolower($e->getMessage());

        return str_contains($msg, 'timed out')
            || str_contains($msg, 'curl error 28')
            || str_contains($msg, 'connection timed out')
            || str_contains($msg, 'could not resolve host')
            || str_contains($msg, 'connection refused');
    }

    /**
     * @return array<string, mixed>
     */
    public function getSettingsSummary(): array
    {
        $setting = $this->settingsService->get();

        return [
            'is_enabled'        => (bool) $setting->is_enabled,
            'base_url'          => $setting->base_url,
            'integration_ready' => $this->settingsService->isIntegrationReady($setting),
            'last_test_status'  => $setting->last_test_status,
            'last_test_message' => $setting->last_test_message,
            'last_test_at'      => $setting->last_test_at?->toIso8601String(),
        ];
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_CONFIGURED);
        Cache::forget(self::CACHE_STALE);
        Cache::forget(self::CACHE_META);
        Cache::forget(self::CACHE_PENDING);
        Cache::forget(self::CACHE_PENDING_STALE);
    }

    private function assertIntegrationReady(): void
    {
        $setting = $this->settingsService->get();

        if (! $this->settingsService->isIntegrationReady($setting)) {
            throw new RuntimeException('Configure SmartOLT en Configuración antes de usar este módulo.');
        }

        if (! $setting->is_enabled) {
            throw new RuntimeException('La integración SmartOLT está desactivada. Actívela en Configuración.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function getConfiguredOnusPayload(bool $refresh): array
    {
        $stale = $this->getStalePayload();
        $cached = Cache::get(self::CACHE_CONFIGURED);

        if (is_array($cached)) {
            if (! $refresh) {
                return $this->enrichConfiguredPayload($cached, 'cache');
            }

            $gate = $this->evaluateRefreshGate();
            if (! $gate['allowed']) {
                return $this->enrichConfiguredPayload(
                    $cached,
                    'cache',
                    refreshBlocked: true,
                    notice: $gate['message'],
                    nextRefreshAt: $gate['next_refresh_allowed_at'] ?? null,
                );
            }
        } elseif (! $refresh) {
            if ($stale !== null) {
                return $this->enrichConfiguredPayload($stale, 'stale');
            }
        } elseif ($refresh) {
            $gate = $this->evaluateRefreshGate();
            if (! $gate['allowed']) {
                $fallback = is_array($cached) ? $cached : $stale;
                if ($fallback !== null) {
                    return $this->enrichConfiguredPayload(
                        $fallback,
                        is_array($cached) ? 'cache' : 'stale',
                        refreshBlocked: true,
                        notice: $gate['message'],
                        nextRefreshAt: $gate['next_refresh_allowed_at'] ?? null,
                    );
                }
            }
        }

        return $this->fetchAndCacheConfiguredOnus($stale, is_array($cached) ? $cached : null);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchAndCacheConfiguredOnus(?array $stale, ?array $hotCache): array
    {
        $lock = Cache::lock(self::FETCH_LOCK, 120);
        $acquired = $lock->get();

        if (! $acquired) {
            $fallback = $this->resolveConfiguredFallback(Cache::get(self::CACHE_CONFIGURED), $stale, $hotCache);
            if ($fallback !== null) {
                return $this->enrichConfiguredPayload(
                    $fallback,
                    $this->resolveFallbackSource($fallback, Cache::get(self::CACHE_CONFIGURED), $stale),
                    notice: 'Ya hay una consulta a SmartOLT en curso. Mostrando datos cacheados.',
                );
            }

            $lock->block(90);
            $acquired = true;
        }

        try {
            $cached = Cache::get(self::CACHE_CONFIGURED);
            if (is_array($cached) && $this->isCacheStillValid($cached)) {
                return $this->enrichConfiguredPayload($cached, 'cache');
            }

            try {
                $payload = $this->pullConfiguredOnusFromApi();
                $this->recordConfiguredApiCall();

                Cache::put(self::CACHE_CONFIGURED, $payload, self::CACHE_TTL_SECONDS);
                Cache::put(self::CACHE_STALE, $payload, self::STALE_TTL_SECONDS);

                return $this->enrichConfiguredPayload($payload, 'live');
            } catch (\Throwable $e) {
                Log::warning('SmartOLT get_all_onus_details failed, using cached fallback', [
                    'message' => $e->getMessage(),
                ]);

                $fallback = $this->resolveConfiguredFallback($cached, $stale, $hotCache);
                if ($fallback !== null) {
                    $this->touchCacheMetaError($e->getMessage());

                    return $this->enrichConfiguredPayload(
                        $fallback,
                        $this->resolveFallbackSource($fallback, is_array($cached) ? $cached : null, $stale),
                        notice: $this->resolveFailureNotice($e),
                    );
                }

                throw new RuntimeException($e->getMessage());
            }
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function pullConfiguredOnusFromApi(): array
    {
        $body = $this->fetchApiResponse(self::CONFIGURED_PATH);
        $rawItems = $this->extractResponseList($body);
        $items = array_values(array_map(fn (array $row) => $this->normalizeConfiguredOnu($row), $rawItems));
        $fetchedAt = now()->toIso8601String();

        $summary = $this->buildSummaryFromRawOnus($rawItems);

        return [
            'items'          => $items,
            'raw_items'      => $rawItems,
            'summary'        => $summary,
            'total'          => count($items),
            'cached'         => false,
            'cached_at'      => $fetchedAt,
            'fetched_at'     => $fetchedAt,
            'endpoint'       => self::CONFIGURED_PATH,
            'filter_options' => $this->buildFilterOptions($items),
        ];
    }

    /**
     * @param  array<string, mixed>  $configured
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<string, mixed>
     */
    private function assembleSummaryFromConfigured(array $configured, array $rawItems): array
    {
        $summary = is_array($configured['summary'] ?? null)
            ? $configured['summary']
            : $this->buildSummaryFromRawOnus($rawItems);

        $summary['cached'] = ($configured['cache_meta']['source'] ?? 'cache') !== 'live';
        $summary['cached_at'] = $configured['cache_meta']['last_successful_update'] ?? $configured['cached_at'] ?? null;
        $summary['integration_enabled'] = true;

        return $summary;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveConfiguredFallback(mixed $cached, ?array $stale, ?array $hotCache): ?array
    {
        if (is_array($cached)) {
            return $cached;
        }

        if (is_array($hotCache)) {
            return $hotCache;
        }

        return $stale;
    }

    private function resolveFallbackSource(array $fallback, ?array $hotCache, ?array $stale): string
    {
        if ($hotCache !== null && $fallback === $hotCache) {
            return 'cache';
        }

        if ($stale !== null && $fallback === $stale) {
            return 'stale';
        }

        return 'cache';
    }

    private function resolveFailureNotice(\Throwable $e): string
    {
        $message = strtolower($e->getMessage());

        if (str_contains($message, '429')
            || str_contains($message, 'limit')
            || str_contains($message, 'rate')
            || str_contains($message, 'blocked')
            || str_contains($message, 'limitó')) {
            return 'SmartOLT limitó temporalmente esta consulta. Espere antes de actualizar nuevamente.';
        }

        return 'No se pudo actualizar desde SmartOLT. Mostrando últimos datos guardados.';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function enrichConfiguredPayload(
        array $payload,
        string $source,
        bool $refreshBlocked = false,
        ?string $notice = null,
        ?string $nextRefreshAt = null,
    ): array {
        $payload['cached'] = $source !== 'live';
        $payload['cache_meta'] = $this->buildCacheMetaResponse(
            $source,
            refreshBlocked: $refreshBlocked,
            notice: $notice,
            nextRefreshAt: $nextRefreshAt,
        );

        return $payload;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getStalePayload(): ?array
    {
        $stale = Cache::get(self::CACHE_STALE);

        return is_array($stale) ? $stale : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isCacheStillValid(array $payload): bool
    {
        $cachedAt = $payload['cached_at'] ?? $payload['fetched_at'] ?? null;
        if ($cachedAt === null) {
            return false;
        }

        try {
            $expiresAt = \Carbon\Carbon::parse($cachedAt)->addSeconds(self::CACHE_TTL_SECONDS);
        } catch (\Throwable) {
            return false;
        }

        return now()->lt($expiresAt);
    }

    /**
     * @return array{allowed: bool, message: ?string, next_refresh_allowed_at: ?string}
     */
    private function evaluateRefreshGate(): array
    {
        $meta = $this->getCacheMeta();
        $calls = $this->pruneApiCalls($meta['api_calls'] ?? []);

        if (count($calls) >= self::MAX_GET_ALL_ONUS_PER_HOUR) {
            $oldest = \Carbon\Carbon::parse($calls[0])->addHour();

            return [
                'allowed'                 => false,
                'message'                 => 'SmartOLT limitó temporalmente esta consulta. Espere antes de actualizar nuevamente.',
                'next_refresh_allowed_at' => $oldest->toIso8601String(),
            ];
        }

        $lastSuccessful = $meta['last_successful_fetch_at'] ?? null;
        if ($lastSuccessful !== null) {
            try {
                $nextAllowed = \Carbon\Carbon::parse($lastSuccessful)->addSeconds(self::MIN_REFRESH_INTERVAL_SECONDS);
            } catch (\Throwable) {
                $nextAllowed = now();
            }

            if (now()->lt($nextAllowed)) {
                return [
                    'allowed'                 => false,
                    'message'                 => $this->buildCacheRecentMessage($nextAllowed),
                    'next_refresh_allowed_at' => $nextAllowed->toIso8601String(),
                ];
            }
        }

        return [
            'allowed'                 => true,
            'message'                 => null,
            'next_refresh_allowed_at' => now()->toIso8601String(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function getCacheMeta(): array
    {
        $meta = Cache::get(self::CACHE_META);

        return is_array($meta) ? $meta : [
            'last_successful_fetch_at' => null,
            'api_calls'                => [],
            'last_error'               => null,
        ];
    }

    private function recordConfiguredApiCall(): void
    {
        $meta = $this->getCacheMeta();
        $calls = $this->pruneApiCalls($meta['api_calls'] ?? []);
        $now = now()->toIso8601String();
        $calls[] = $now;

        Cache::put(self::CACHE_META, [
            'last_successful_fetch_at' => $now,
            'api_calls'                => $calls,
            'last_error'               => null,
        ], self::STALE_TTL_SECONDS);
    }

    private function touchCacheMetaError(string $message): void
    {
        $meta = $this->getCacheMeta();
        $meta['last_error'] = $message;

        Cache::put(self::CACHE_META, $meta, self::STALE_TTL_SECONDS);
    }

    /**
     * @param  array<int, string>  $calls
     * @return array<int, string>
     */
    private function pruneApiCalls(array $calls): array
    {
        $cutoff = now()->subHour();

        return array_values(array_filter($calls, function (string $timestamp) use ($cutoff) {
            try {
                return \Carbon\Carbon::parse($timestamp)->gte($cutoff);
            } catch (\Throwable) {
                return false;
            }
        }));
    }

    /**
     * @return array<string, mixed>
     */
    private function buildCacheMetaResponse(
        string $source,
        bool $refreshBlocked = false,
        ?string $notice = null,
        ?string $nextRefreshAt = null,
    ): array {
        $meta = $this->getCacheMeta();
        $calls = $this->pruneApiCalls($meta['api_calls'] ?? []);
        $lastSuccessful = $meta['last_successful_fetch_at'] ?? null;

        if ($nextRefreshAt === null && $lastSuccessful !== null) {
            try {
                $nextRefreshAt = \Carbon\Carbon::parse($lastSuccessful)
                    ->addSeconds(self::MIN_REFRESH_INTERVAL_SECONDS)
                    ->toIso8601String();
            } catch (\Throwable) {
                $nextRefreshAt = null;
            }
        }

        $refreshAllowed = true;
        if ($nextRefreshAt !== null) {
            try {
                $refreshAllowed = now()->gte(\Carbon\Carbon::parse($nextRefreshAt));
            } catch (\Throwable) {
                $refreshAllowed = true;
            }
        }

        if (count($calls) >= self::MAX_GET_ALL_ONUS_PER_HOUR) {
            $refreshAllowed = false;
        }

        return [
            'source'                    => $source,
            'source_label'              => match ($source) {
                'live'   => 'SmartOLT en vivo',
                'stale'  => 'Caché de respaldo',
                default  => 'Caché',
            },
            'last_successful_update'    => $lastSuccessful,
            'next_refresh_allowed_at'   => $nextRefreshAt,
            'minutes_until_refresh'     => $this->minutesUntil($nextRefreshAt),
            'refresh_allowed'           => $refreshAllowed && ! $refreshBlocked,
            'refresh_blocked'           => $refreshBlocked,
            'notice'                    => $notice,
            'last_error'                => $meta['last_error'] ?? null,
            'cache_ttl_seconds'         => self::CACHE_TTL_SECONDS,
            'min_refresh_interval_seconds' => self::MIN_REFRESH_INTERVAL_SECONDS,
            'endpoint'                  => self::CONFIGURED_PATH,
            'endpoint_key'              => 'get_all_onus_details',
            'method_label'              => 'get_all_onus_details',
            'rate_limit_warning'        => 'Este método está limitado a 15 llamadas por hora.',
            'calls_last_hour'           => count($calls),
            'calls_limit_per_hour'      => self::MAX_GET_ALL_ONUS_PER_HOUR,
        ];
    }

    private function buildCacheRecentMessage(\Carbon\Carbon $nextAllowed): string
    {
        $minutes = $this->minutesUntil($nextAllowed->toIso8601String()) ?? 1;

        return "Datos recientes en caché. Próxima actualización permitida en {$minutes} minutos.";
    }

    private function minutesUntil(?string $isoDate): ?int
    {
        if ($isoDate === null) {
            return null;
        }

        try {
            $target = \Carbon\Carbon::parse($isoDate);
        } catch (\Throwable) {
            return null;
        }

        $seconds = $target->getTimestamp() - now()->getTimestamp();
        if ($seconds <= 0) {
            return 0;
        }

        return max(1, (int) ceil($seconds / 60));
    }

    /**
     * @return array<string, mixed>
     */
    private function getPendingOnusPayload(bool $force): array
    {
        $cached = Cache::get(self::CACHE_PENDING);
        $stale = $this->getPendingStalePayload();

        if ($force) {
            return $this->fetchAndCachePendingOnus(
                $stale,
                is_array($cached) ? $cached : null,
                force: true,
            );
        }

        if (is_array($cached)) {
            return $this->enrichPendingPayload($cached, 'cache');
        }

        if ($stale !== null) {
            return $this->enrichPendingPayload($stale, 'stale');
        }

        return $this->fetchAndCachePendingOnus(null, null, force: false);
    }

    /**
     * @return array<string, mixed>
     */
    private function fetchAndCachePendingOnus(?array $stale, ?array $hotCache, bool $force = false): array
    {
        $lock = Cache::lock(self::PENDING_FETCH_LOCK, 60);
        $acquired = $lock->get();

        if (! $acquired) {
            $fallback = $this->resolvePendingFallback(Cache::get(self::CACHE_PENDING), $stale, $hotCache);
            if ($fallback !== null) {
                return $this->enrichPendingPayload(
                    $fallback,
                    $force ? 'stale' : 'cache',
                    notice: 'Ya hay una consulta de ONUs pendientes en curso. Mostrando datos cacheados.',
                );
            }

            $lock->block(30);
            $acquired = true;
        }

        try {
            $cached = Cache::get(self::CACHE_PENDING);
            if (! $force && is_array($cached) && $this->isPendingCacheStillValid($cached)) {
                return $this->enrichPendingPayload($cached, 'cache');
            }

            try {
                $result = $this->pullPendingOnusFromApi();
                $items = $result['items'];
                $fetchedAt = now()->toIso8601String();

                $payload = [
                    'items'        => $items,
                    'total'        => count($items),
                    'cached'       => false,
                    'cached_at'    => $fetchedAt,
                    'fetched_at'   => $fetchedAt,
                    'endpoint'     => $result['endpoint'],
                    'endpoint_key' => $result['endpoint_key'],
                    'message'      => count($items) === 0
                        ? ($result['diagnostics']['smartolt_message'] ?? 'SmartOLT no devolvió ONUs pendientes.')
                        : null,
                    'diagnostics'  => $result['diagnostics'],
                ];

                Cache::put(self::CACHE_PENDING, $payload, self::PENDING_CACHE_TTL_SECONDS);
                Cache::put(self::CACHE_PENDING_STALE, $payload, self::STALE_TTL_SECONDS);

                return $this->enrichPendingPayload($payload, 'live');
            } catch (\Throwable $e) {
                Log::warning('SmartOLT pending ONUs fetch failed', ['message' => $e->getMessage()]);

                $fallback = $this->resolvePendingFallback($cached, $stale, $hotCache);
                if ($fallback !== null) {
                    return $this->enrichPendingPayload(
                        $fallback,
                        is_array($cached) || is_array($hotCache) ? 'cache' : 'stale',
                        notice: $this->resolvePendingFailureNotice($e),
                        diagnostics: $fallback['diagnostics'] ?? null,
                    );
                }

                throw new RuntimeException($e->getMessage());
            }
        } finally {
            if ($acquired) {
                $lock->release();
            }
        }
    }

    /**
     * @return array{items: array<int, array<string, mixed>>, endpoint: string, endpoint_key: string, diagnostics: array<string, mixed>}
     */
    private function pullPendingOnusFromApi(): array
    {
        $attempts = [];
        $merged = [];

        $primary = $this->requestPendingPath(self::PENDING_PATH, 'unconfigured_onus');
        $attempts[] = $primary;

        if ($primary['ok']) {
            $merged = $this->mergePendingItems($merged, $primary['items']);
        }

        if (! $primary['ok'] || ($merged === [] && $this->shouldTryPerOltFallback($primary))) {
            foreach ($this->fetchOltIds() as $oltId) {
                $path = self::PENDING_PATH_PER_OLT . '/' . $oltId;
                $perOlt = $this->requestPendingPath($path, 'unconfigured_onus_for_olt');
                $attempts[] = $perOlt;

                if ($perOlt['ok']) {
                    $merged = $this->mergePendingItems($merged, $perOlt['items']);
                }
            }
        }

        $usedAttempt = $this->resolveBestPendingAttempt($attempts, $merged);
        $oltNames = $this->fetchOltNameMap();
        $items = array_values(array_map(
            fn (array $row) => $this->normalizePendingOnu($row, $oltNames),
            $merged,
        ));

        if (! $usedAttempt['ok'] && $merged === []) {
            throw new RuntimeException($usedAttempt['error_message'] ?? 'SmartOLT no devolvió ONUs pendientes.');
        }

        return [
            'items'        => $items,
            'endpoint'     => $usedAttempt['endpoint'],
            'endpoint_key' => $usedAttempt['endpoint_key'],
            'diagnostics'  => $this->buildPendingDiagnostics($usedAttempt, $attempts, count($items)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function requestPendingPath(string $path, string $endpointKey): array
    {
        $setting = $this->settingsService->get();
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
        $urlCalled = $this->smartoltService->buildApiUrl((string) $baseUrl, $path);

        try {
            $response = $this->smartoltService->request('GET', $path);
            $body = $response['body'];
            $items = $this->extractPendingResponseList($body);
            $errorMessage = null;

            if (! $response['ok']) {
                $errorMessage = $this->extractSmartoltMessage($body)
                    ?? "SmartOLT respondió con HTTP {$response['status']}.";
            } elseif ($this->responseIndicatesSmartoltFailure($body)) {
                $errorMessage = $this->extractSmartoltMessage($body) ?? 'SmartOLT rechazó la solicitud.';
            }

            return [
                'ok'               => $errorMessage === null,
                'endpoint'         => $path,
                'endpoint_key'     => $endpointKey,
                'url_called'       => $urlCalled,
                'status_code'      => $response['status'],
                'items'            => $items,
                'body'             => $body,
                'error_message'    => $errorMessage,
                'smartolt_message' => $this->extractSmartoltMessage($body),
                'response_summary' => $this->summarizePendingBody($body, count($items)),
            ];
        } catch (\Throwable $e) {
            return [
                'ok'               => false,
                'endpoint'         => $path,
                'endpoint_key'     => $endpointKey,
                'url_called'       => $urlCalled,
                'status_code'      => null,
                'items'            => [],
                'body'             => null,
                'error_message'    => $e->getMessage(),
                'smartolt_message' => $e->getMessage(),
                'response_summary' => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $attempts
     * @return array<string, mixed>
     */
    private function resolveBestPendingAttempt(array $attempts, array $merged): array
    {
        foreach ($attempts as $attempt) {
            if (($attempt['ok'] ?? false) && ! empty($attempt['items'])) {
                return $attempt;
            }
        }

        foreach ($attempts as $attempt) {
            if ($attempt['ok'] ?? false) {
                return $attempt;
            }
        }

        return $attempts[0] ?? [
            'ok'            => false,
            'endpoint'      => self::PENDING_PATH,
            'endpoint_key'  => 'unconfigured_onus',
            'error_message' => 'No se pudo consultar ONUs pendientes en SmartOLT.',
        ];
    }

    /**
     * @param  array<string, mixed>  $attempt
     * @param  array<int, array<string, mixed>>  $attempts
     * @return array<string, mixed>
     */
    private function buildPendingDiagnostics(array $attempt, array $attempts, int $total): array
    {
        return [
            'endpoint'          => $attempt['endpoint'] ?? self::PENDING_PATH,
            'endpoint_key'      => $attempt['endpoint_key'] ?? 'unconfigured_onus',
            'url_called'        => $attempt['url_called'] ?? null,
            'status_code'       => $attempt['status_code'] ?? null,
            'response_summary'  => $attempt['response_summary'] ?? null,
            'total_records'     => $total,
            'smartolt_message'  => $attempt['smartolt_message'] ?? null,
            'attempts'          => array_map(fn (array $row) => [
                'endpoint'         => $row['endpoint'] ?? null,
                'status_code'      => $row['status_code'] ?? null,
                'records'          => count($row['items'] ?? []),
                'ok'               => $row['ok'] ?? false,
                'response_summary' => $row['response_summary'] ?? null,
            ], $attempts),
            'authorizations_report_note' => 'get_onus_authorizations_report devuelve historial de autorizaciones, no ONUs pendientes.',
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $current
     * @param  array<int, array<string, mixed>>  $incoming
     * @return array<int, array<string, mixed>>
     */
    private function mergePendingItems(array $current, array $incoming): array
    {
        $indexed = [];

        foreach (array_merge($current, $incoming) as $row) {
            if (! is_array($row)) {
                continue;
            }

            $key = strtolower((string) ($row['sn'] ?? $row['serial'] ?? $row['mac'] ?? $row['unique_external_id'] ?? json_encode($row)));
            $indexed[$key] = $row;
        }

        return array_values($indexed);
    }

    private function shouldTryPerOltFallback(array $attempt): bool
    {
        $message = strtolower((string) ($attempt['error_message'] ?? $attempt['smartolt_message'] ?? ''));

        return ($attempt['status_code'] ?? null) === 405
            || str_contains($message, 'unknown method')
            || str_contains($message, 'not found');
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function fetchOltsList(): array
    {
        try {
            $response = $this->smartoltService->request('GET', '/api/system/get_olts');
            $body = $response['body'] ?? null;
            $list = $body['response'] ?? $body['olts'] ?? [];

            if (! is_array($list)) {
                return [];
            }

            return array_values(array_filter($list, fn ($row) => is_array($row) && isset($row['id'])));
        } catch (\Throwable $e) {
            Log::warning('SmartOLT get_olts failed while resolving pending ONUs', [
                'message' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * @return array<int, string>
     */
    private function fetchOltIds(): array
    {
        return collect($this->fetchOltsList())
            ->map(fn (array $row) => (string) $row['id'])
            ->values()
            ->all();
    }

    /**
     * @return array<string, string>
     */
    private function fetchOltNameMap(): array
    {
        $map = [];

        foreach ($this->fetchOltsList() as $row) {
            $id = (string) ($row['id'] ?? '');
            if ($id === '') {
                continue;
            }

            $name = trim((string) ($row['name'] ?? $row['olt_name'] ?? $row['hostname'] ?? ''));
            $map[$id] = $name !== '' ? $name : "OLT {$id}";
        }

        return $map;
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<int, array<string, mixed>>
     */
    private function extractPendingResponseList(?array $body): array
    {
        if ($body === null) {
            return [];
        }

        foreach (['response', 'unconfigured_onus', 'onus', 'data', 'items'] as $key) {
            $list = $body[$key] ?? null;
            if (! is_array($list)) {
                continue;
            }

            if ($this->isListArray($list)) {
                return array_values(array_filter($list, 'is_array'));
            }
        }

        return $this->extractResponseList($body);
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function responseIndicatesSmartoltFailure(?array $body): bool
    {
        if ($body === null) {
            return true;
        }

        if (array_key_exists('status', $body) && $body['status'] === false) {
            return true;
        }

        if (isset($body['response_code']) && strtolower((string) $body['response_code']) !== 'success') {
            return true;
        }

        return false;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function extractSmartoltMessage(?array $body): ?string
    {
        if ($body === null) {
            return null;
        }

        foreach (['error', 'message', 'response'] as $key) {
            if (! empty($body[$key]) && is_string($body[$key])) {
                return $body[$key];
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function summarizePendingBody(?array $body, int $count): string
    {
        if ($body === null) {
            return 'Sin cuerpo JSON.';
        }

        $summary = [
            'keys'           => array_keys($body),
            'status'         => $body['status'] ?? null,
            'response_code'  => $body['response_code'] ?? null,
            'record_count'   => $count,
        ];

        return mb_substr((string) json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 500);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>|null  $diagnostics
     * @return array<string, mixed>
     */
    private function enrichPendingPayload(
        array $payload,
        string $source,
        ?string $notice = null,
        ?array $diagnostics = null,
    ): array {
        $payload['cached'] = $source !== 'live';
        $payload['source'] = $source;
        $payload['source_label'] = match ($source) {
            'live'  => 'SmartOLT en vivo',
            'stale' => 'Caché de respaldo',
            default => 'Caché',
        };

        if ($notice !== null) {
            $payload['notice'] = $notice;
        }

        if ($diagnostics !== null) {
            $payload['diagnostics'] = $diagnostics;
        }

        return $payload;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function getPendingStalePayload(): ?array
    {
        $stale = Cache::get(self::CACHE_PENDING_STALE);

        return is_array($stale) ? $stale : null;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isPendingCacheStillValid(array $payload): bool
    {
        $cachedAt = $payload['cached_at'] ?? $payload['fetched_at'] ?? null;
        if ($cachedAt === null) {
            return false;
        }

        try {
            $expiresAt = \Carbon\Carbon::parse($cachedAt)->addSeconds(self::PENDING_CACHE_TTL_SECONDS);
        } catch (\Throwable) {
            return false;
        }

        return now()->lt($expiresAt);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolvePendingFallback(mixed $cached, ?array $stale, ?array $hotCache): ?array
    {
        if (is_array($cached)) {
            return $cached;
        }

        if (is_array($hotCache)) {
            return $hotCache;
        }

        return $stale;
    }

    private function buildPendingCacheRecentMessage(?string $cachedAt): string
    {
        if ($cachedAt === null) {
            return 'Datos recientes en caché. Espere antes de actualizar nuevamente.';
        }

        try {
            $next = \Carbon\Carbon::parse($cachedAt)->addSeconds(self::PENDING_CACHE_TTL_SECONDS);
            $minutes = $this->minutesUntil($next->toIso8601String()) ?? 1;
        } catch (\Throwable) {
            $minutes = 3;
        }

        return "Datos recientes en caché. Próxima actualización permitida en {$minutes} minutos.";
    }

    private function resolvePendingFailureNotice(\Throwable $e): string
    {
        $message = strtolower($e->getMessage());

        if (str_contains($message, '429')
            || str_contains($message, 'limit')
            || str_contains($message, 'rate')
            || str_contains($message, 'blocked')
            || str_contains($message, 'limitó')) {
            return 'SmartOLT limitó temporalmente esta consulta. Espere antes de actualizar nuevamente.';
        }

        return 'No se pudo actualizar desde SmartOLT. Mostrando últimos datos guardados.';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchApiResponse(string $path): ?array
    {
        $response = $path === self::CONFIGURED_PATH
            ? $this->requestConfiguredOnus()
            : $this->smartoltService->request('GET', $path);
        $body = $response['body'];

        if (! $response['ok']) {
            $message = is_array($body) ? ($body['response'] ?? $body['message'] ?? null) : null;
            $status = (int) ($response['status'] ?? 0);

            if ($status === 429) {
                throw new RuntimeException($message ?: 'SmartOLT limitó la solicitud por exceso de llamadas. Espere antes de actualizar.');
            }

            throw new RuntimeException($message ?: "SmartOLT respondió con HTTP {$status}.");
        }

        if ($body === null) {
            throw new RuntimeException('SmartOLT respondió sin JSON válido.');
        }

        if (array_key_exists('status', $body) && $body['status'] === false) {
            throw new RuntimeException((string) ($body['response'] ?? $body['message'] ?? 'SmartOLT rechazó la solicitud.'));
        }

        if (isset($body['response_code']) && strtolower((string) $body['response_code']) !== 'success') {
            throw new RuntimeException((string) ($body['response'] ?? 'SmartOLT devolvió un código de error.'));
        }

        return $body;
    }

    /**
     * @return array{ok: bool, status: int, body: array<string, mixed>|null, raw_body: string|null}
     */
    private function requestConfiguredOnus(): array
    {
        $setting = $this->settingsService->get();
        $apiKey = $setting->decrypted_api_key;
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);

        if (empty($apiKey) || $baseUrl === null) {
            throw new RuntimeException('SmartOLT no está configurado correctamente.');
        }

        $url = $this->smartoltService->buildApiUrl($baseUrl, self::CONFIGURED_PATH);

        $http = Http::acceptJson()
            ->withHeaders($this->smartoltService->buildHeaders($apiKey))
            ->timeout(90);

        if (app()->environment('local')) {
            $http = $http->withoutVerifying();
        }

        $response = $http->get($url);
        $rawBody = $response->body();

        return [
            'ok'       => $response->successful(),
            'status'   => $response->status(),
            'body'     => $response->json(),
            'raw_body' => is_string($rawBody) ? $rawBody : null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<int, array<string, mixed>>
     */
    private function extractResponseList(?array $body): array
    {
        if ($body === null) {
            return [];
        }

        $list = $body['onus'] ?? $body['response'] ?? $body['data'] ?? [];

        if (! is_array($list)) {
            return [];
        }

        if ($this->isListArray($list)) {
            return array_values(array_filter($list, 'is_array'));
        }

        return array_values(array_filter($list, 'is_array'));
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function normalizeConfiguredOnu(array $raw): array
    {
        $operationalStatus = $this->resolveOperationalStatus($raw);
        $signalMeta = $this->resolveSignalMeta($raw);

        return [
            'id'                 => $raw['unique_external_id'] ?? $raw['external_id'] ?? $raw['onu_external_id'] ?? $raw['id'] ?? null,
            'customer_name'      => $raw['name'] ?? $raw['customer_name'] ?? $raw['address'] ?? $raw['onu_name'] ?? null,
            'onu_name'           => $raw['name'] ?? $raw['onu_name'] ?? null,
            'sn'                 => $raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? null,
            'olt'                => $raw['olt_name'] ?? $raw['olt'] ?? null,
            'olt_id'             => isset($raw['olt_id']) ? (string) $raw['olt_id'] : null,
            'pon_type'           => strtolower((string) ($raw['pon_type'] ?? $raw['gpon_channel'] ?? $raw['technology'] ?? 'gpon')),
            'board'              => $raw['board'] ?? $raw['slot'] ?? null,
            'port'               => $raw['port'] ?? $raw['pon_port'] ?? null,
            'pon'                => $raw['pon'] ?? $raw['pon_description'] ?? null,
            'zone'               => $raw['zone'] ?? $raw['zone_name'] ?? null,
            'odb'                => $raw['odb'] ?? $raw['odb_name'] ?? $raw['splitter'] ?? null,
            'status'             => $this->normalizeOnuStatusLabel($operationalStatus, $signalMeta['has_reading']),
            'signal'             => $signalMeta['display'],
            'rx_signal'          => $signalMeta['display'],
            'signal_dbm'         => $signalMeta['dbm'],
            'vlan'               => $raw['vlan'] ?? $raw['service_vlan'] ?? $raw['user_vlan'] ?? $this->extractVlanFromServicePorts($raw),
            'onu_type'           => $raw['onu_type'] ?? $raw['onu_type_name'] ?? $raw['onu_model'] ?? null,
            'authorization_date' => $raw['authorization_date'] ?? $raw['authorized_at'] ?? $raw['auth_date'] ?? null,
            'raw_status'         => $operationalStatus['raw'] ?: null,
            'status_category'    => $operationalStatus['category'],
            'has_signal_reading' => $signalMeta['has_reading'],
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    /**
     * @param  array<string, string>  $oltNames
     */
    private function normalizePendingOnu(array $raw, array $oltNames = []): array
    {
        $status = trim((string) ($raw['status'] ?? $raw['onu_status'] ?? $raw['state'] ?? ''));
        if ($status === '') {
            $status = ! empty($raw['is_new']) || ! empty($raw['new']) ? 'Nuevo' : 'Pendiente';
        }

        $oltId = isset($raw['olt_id']) ? (string) $raw['olt_id'] : null;
        $oltName = $raw['olt_name'] ?? $raw['olt'] ?? null;
        if (($oltName === null || $oltName === '') && $oltId !== null) {
            $oltName = $oltNames[$oltId] ?? "OLT {$oltId}";
        }

        return [
            'id'           => $raw['unique_external_id'] ?? $raw['external_id'] ?? $raw['id'] ?? null,
            'sn'           => $raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? null,
            'olt'          => $oltName,
            'olt_id'       => $oltId,
            'board'        => $raw['board'] ?? $raw['slot'] ?? null,
            'port'         => $raw['port'] ?? $raw['pon_port'] ?? null,
            'pon'          => $raw['pon'] ?? $raw['pon_description'] ?? $raw['onu'] ?? null,
            'pon_type'     => $raw['pon_type'] ?? $raw['gpon_channel'] ?? $raw['technology'] ?? 'GPON',
            'detected_at'  => $raw['detected_at'] ?? $raw['first_seen'] ?? $raw['created_at'] ?? $raw['date'] ?? $raw['last_status_change'] ?? null,
            'onu_type'     => $raw['onu_type'] ?? $raw['onu_type_name'] ?? $raw['onu_model'] ?? null,
            'onu_type_id'  => $raw['onu_type_id'] ?? null,
            'external_id'  => $raw['external_id'] ?? null,
            'zone'         => $raw['new_location'] ?? $raw['old_location'] ?? $raw['location_name'] ?? $raw['zone'] ?? null,
            'is_disabled'  => $raw['is_disabled'] ?? null,
            'status'       => $status,
            'raw_status'   => $status,
            'raw'          => $this->summarizePendingOnuRaw($raw),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizePendingOnuRaw(array $raw): array
    {
        $summary = [];

        foreach ([
            'id',
            'sn',
            'olt_id',
            'board',
            'port',
            'pon_description',
            'onu',
            'pon_type',
            'onu_type_name',
            'onu_type_id',
            'external_id',
            'is_disabled',
            'old_location',
            'new_location',
            'actions',
        ] as $key) {
            if (array_key_exists($key, $raw)) {
                $summary[$key] = $raw[$key];
            }
        }

        return $summary;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<int, array<string, mixed>>  $probeAttempts
     * @return array<string, mixed>
     */
    private function buildAuthorizationPresetsPayload(
        array $items,
        string $source,
        ?string $endpoint,
        array $probeAttempts,
        ?string $notice,
    ): array {
        return [
            'items'        => array_values(array_map(fn (array $row) => $this->formatAuthorizationPreset($row), $items)),
            'total'        => count($items),
            'source'       => $source,
            'source_label' => $source === 'smartolt_api' ? 'SmartOLT API' : 'Configuración GO Systems',
            'endpoint'     => $endpoint,
            'notice'       => $notice,
            'cached'       => false,
            'cached_at'    => now()->toIso8601String(),
            'api_probe'    => array_map(fn (array $row) => [
                'endpoint'    => $row['endpoint'] ?? null,
                'status_code' => $row['status_code'] ?? null,
                'records'     => count($row['items'] ?? []),
                'ok'          => $row['ok'] ?? false,
            ], $probeAttempts),
            'authorize_endpoint' => [
                'path'            => self::AUTHORIZE_PATH,
                'method'          => 'POST',
                'content_type'    => 'application/x-www-form-urlencoded',
                'required_fields' => ['olt_id', 'pon_type', 'sn', 'onu_type', 'onu_mode', 'vlan', 'zone', 'name'],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formatAuthorizationPreset(array $preset): array
    {
        return [
            'id'                          => $preset['id'] ?? null,
            'name'                        => $preset['name'] ?? null,
            'olt_id'                      => $preset['olt_id'] ?? null,
            'olt_name'                    => $preset['olt_name'] ?? null,
            'onu_type'                    => $preset['onu_type'] ?? null,
            'mode'                        => $preset['onu_mode'] ?? $preset['mode'] ?? null,
            'vlan'                        => $preset['vlan'] ?? null,
            'zone'                        => $preset['zone'] ?? null,
            'pon_type'                    => $preset['pon_type'] ?? null,
            'upload_speed_profile_name'   => $preset['upload_speed_profile_name'] ?? null,
            'download_speed_profile_name' => $preset['download_speed_profile_name'] ?? null,
            'raw'                         => $preset['raw'] ?? $this->summarizeAuthorizationPresetRaw($preset),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function summarizeAuthorizationPresetRaw(array $preset): array
    {
        $summary = [];
        foreach ([
            'id', 'name', 'olt_id', 'olt_name', 'pon_type', 'onu_type', 'onu_mode', 'vlan', 'zone',
            'upload_speed_profile_name', 'download_speed_profile_name', 'custom_profile',
        ] as $key) {
            if (! empty($preset[$key])) {
                $summary[$key] = $preset[$key];
            }
        }

        return $summary;
    }

    /**
     * @return array<string, mixed>
     */
    private function probeAuthorizationPresetsPath(string $path): array
    {
        $setting = $this->settingsService->get();
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
        $urlCalled = $this->smartoltService->buildApiUrl((string) $baseUrl, $path);

        try {
            $response = $this->smartoltService->request('GET', $path);
            $body = $response['body'];
            $items = $this->extractAuthorizationPresetsList($body);

            return [
                'ok'          => $response['ok'] && ! $this->responseIndicatesSmartoltFailure($body),
                'endpoint'    => $path,
                'url_called'  => $urlCalled,
                'status_code' => $response['status'],
                'items'       => $items,
            ];
        } catch (\Throwable $e) {
            return [
                'ok'          => false,
                'endpoint'    => $path,
                'url_called'  => $urlCalled,
                'status_code' => null,
                'items'       => [],
                'error'       => $e->getMessage(),
            ];
        }
    }

    /**
     * @param  array<string, mixed>|null  $body
     * @return array<int, array<string, mixed>>
     */
    private function extractAuthorizationPresetsList(?array $body): array
    {
        if ($body === null) {
            return [];
        }

        foreach (['authorization_presets', 'presets', 'response', 'data', 'items'] as $key) {
            $list = $body[$key] ?? null;
            if (is_array($list) && $this->isListArray($list)) {
                return array_values(array_filter($list, 'is_array'));
            }
        }

        return [];
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    private function normalizeAuthorizationPresetsFromApi(array $items): array
    {
        return array_values(array_map(function (array $row) {
            return [
                'id'                          => (string) ($row['id'] ?? $row['preset_id'] ?? $row['authorization_preset_id'] ?? ''),
                'name'                        => $row['name'] ?? $row['preset_name'] ?? null,
                'olt_id'                      => isset($row['olt_id']) ? (string) $row['olt_id'] : null,
                'olt_name'                    => $row['olt_name'] ?? $row['olt'] ?? null,
                'pon_type'                    => strtolower((string) ($row['pon_type'] ?? 'gpon')),
                'onu_type'                    => $row['onu_type'] ?? $row['onu_type_name'] ?? null,
                'onu_mode'                    => $row['onu_mode'] ?? $row['mode'] ?? null,
                'vlan'                        => $row['vlan'] ?? null,
                'zone'                        => $row['zone'] ?? $row['zone_name'] ?? null,
                'upload_speed_profile_name'   => $row['upload_speed_profile_name'] ?? null,
                'download_speed_profile_name' => $row['download_speed_profile_name'] ?? null,
                'custom_profile'              => $row['custom_profile'] ?? null,
                'raw'                         => $this->summarizeAuthorizationPresetRaw($row),
            ];
        }, $items));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function findAuthorizationPreset(string $presetId): ?array
    {
        $payload = $this->getAuthorizationPresets();

        foreach ($payload['items'] ?? [] as $preset) {
            if (is_array($preset) && (string) ($preset['id'] ?? '') === $presetId) {
                return $preset;
            }
        }

        foreach ($this->settingsService->getAuthorizationPresets($this->settingsService->get()) as $preset) {
            if ((string) ($preset['id'] ?? '') === $presetId) {
                return $this->formatAuthorizationPreset($preset);
            }
        }

        return null;
    }

    /**
     * Busca la ONU en pendientes y, si no existe, en ONUs ya configuradas/autorizadas.
     *
     * @return array<string, mixed>|null
     */
    public function findOnuBySn(string $sn, bool $refreshIfMissing = true, bool $preferPending = false): ?array
    {
        $scanned = OnuSerialNormalizer::sanitize($sn);
        if ($scanned === '') {
            return null;
        }

        $candidates = OnuSerialNormalizer::candidates($scanned);

        $resolvePending = function () use ($candidates, $refreshIfMissing, $scanned): ?array {
            foreach ($candidates as $candidate) {
                $pending = $this->findPendingOnuBySn($candidate, $refreshIfMissing);
                if ($pending !== null) {
                    $pending['lookup_source'] = 'pending';
                    $pending['matched_sn'] = $candidate;
                    $pending['scanned_sn'] = $scanned;
                    $pending['already_authorized'] = false;

                    return $pending;
                }
            }

            return null;
        };

        $resolveConfigured = function () use ($candidates, $refreshIfMissing, $scanned): ?array {
            foreach ($candidates as $candidate) {
                $configured = $this->findConfiguredOnuBySn($candidate, $refreshIfMissing);
                if ($configured !== null) {
                    $configured['matched_sn'] = $candidate;
                    $configured['scanned_sn'] = $scanned;

                    return $configured;
                }
            }

            return null;
        };

        if ($preferPending) {
            return $resolvePending() ?? $resolveConfigured();
        }

        // Lectura de potencia: priorizar configuradas (evita API de pendientes).
        return $resolveConfigured() ?? $resolvePending();
    }

    /**
     * ONU para flujo de instalación: si sigue pendiente en la OLT, no usar caché de autorizada.
     *
     * @return array<string, mixed>|null
     */
    public function findOnuBySnForInstall(string $sn, bool $refreshIfMissing = true): ?array
    {
        return $this->findOnuBySn($sn, $refreshIfMissing, true);
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findPendingOnuBySn(string $sn, bool $refreshIfMissing = true): ?array
    {
        $sn = strtoupper(trim($sn));

        $cached = Cache::get(self::CACHE_PENDING);
        $pending = $this->searchPendingItemInPayload(is_array($cached) ? $cached : null, $sn);
        if ($pending !== null) {
            return $pending;
        }

        if ($refreshIfMissing) {
            $live = $this->getPendingOnus(true);
            $pending = $this->searchPendingItemInPayload($live, $sn);
            if ($pending !== null) {
                return $pending;
            }
        }

        return null;
    }

    /**
     * Lectura en vivo de la ONU autorizada en su PON exacto (olt/board/port + SN).
     * Evita el caché masivo que puede devolver signal_1310 desactualizado.
     *
     * @return array<string, mixed>|null
     */
    public function findAuthorizedOnuLiveByPon(
        string $sn,
        string $oltId,
        string $board,
        string $port,
    ): ?array {
        $this->assertIntegrationReady();

        $sn = strtoupper(trim($sn));
        $oltId = trim($oltId);
        $board = trim($board);
        $port = trim($port);

        if ($sn === '' || $oltId === '' || $board === '' || $port === '') {
            return null;
        }

        try {
            $response = $this->requestConfiguredOnusFiltered($oltId, $board, $port);
            $body = $response['body'];

            if (! ($response['ok'] ?? false) || $this->responseIndicatesSmartoltFailure($body)) {
                return null;
            }

            $rawItems = $this->extractResponseList($body);
            foreach ($rawItems as $raw) {
                if (! is_array($raw)) {
                    continue;
                }

                $candidate = strtoupper(trim((string) (
                    $raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? ''
                )));

                if ($candidate !== $sn && ! OnuSerialNormalizer::matches($candidate, $sn)) {
                    continue;
                }

                $onu = $this->configuredRawToLinkableOnu($raw);
                $onu['lookup_source'] = 'configured_live_pon';
                $onu['matched_sn'] = $candidate;
                $onu['scanned_sn'] = $sn;

                return $onu;
            }
        } catch (\Throwable $e) {
            Log::warning('SmartOLT live ONU signal fetch failed', [
                'sn'      => $sn,
                'olt_id'  => $oltId,
                'board'   => $board,
                'port'    => $port,
                'message' => $e->getMessage(),
            ]);
        }

        return null;
    }

    /**
     * @return array{ok: bool, status: int, body: array<string, mixed>|null, raw_body: string|null}
     */
    private function requestConfiguredOnusFiltered(string $oltId, string $board, string $port): array
    {
        $setting = $this->settingsService->get();
        $apiKey = $setting->decrypted_api_key;
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);

        if (empty($apiKey) || $baseUrl === null) {
            throw new RuntimeException('SmartOLT no está configurado correctamente.');
        }

        $url = $this->smartoltService->buildApiUrl($baseUrl, self::CONFIGURED_PATH);
        $url .= '?' . http_build_query([
            'olt_id' => $oltId,
            'board'  => $board,
            'port'   => $port,
        ]);

        $http = Http::acceptJson()
            ->withHeaders($this->smartoltService->buildHeaders($apiKey))
            ->timeout(45);

        if (app()->environment('local')) {
            $http = $http->withoutVerifying();
        }

        $response = $http->get($url);
        $rawBody = $response->body();

        return [
            'ok'       => $response->successful(),
            'status'   => $response->status(),
            'body'     => $response->json(),
            'raw_body' => is_string($rawBody) ? $rawBody : null,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findConfiguredOnuBySn(string $sn, bool $refreshIfMissing = true): ?array
    {
        $sn = strtoupper(trim($sn));
        if ($sn === '') {
            return null;
        }

        $payload = $this->getConfiguredOnusPayload(false);
        $match = $this->searchConfiguredOnuInPayload($payload, $sn);
        if ($match !== null) {
            return $match;
        }

        if ($refreshIfMissing) {
            $payload = $this->getConfiguredOnusPayload(true);
            $match = $this->searchConfiguredOnuInPayload($payload, $sn);
            if ($match !== null) {
                return $match;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>|null
     */
    private function searchConfiguredOnuInPayload(array $payload, string $sn): ?array
    {
        foreach ($payload['raw_items'] ?? [] as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $candidate = strtoupper(trim((string) (
                $raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? ''
            )));

            if ($candidate !== $sn && ! OnuSerialNormalizer::matches($candidate, $sn)) {
                continue;
            }

            return $this->configuredRawToLinkableOnu($raw);
        }

        foreach ($payload['items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $itemSn = strtoupper(trim((string) ($item['sn'] ?? '')));
            if ($itemSn !== $sn && ! OnuSerialNormalizer::matches($itemSn, $sn)) {
                continue;
            }

            return $this->configuredItemToLinkableOnu($item);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private function configuredRawToLinkableOnu(array $raw): array
    {
        $oltId = isset($raw['olt_id']) ? (string) $raw['olt_id'] : null;
        $oltName = $raw['olt_name'] ?? $raw['olt'] ?? null;
        $authDate = $raw['authorization_date'] ?? $raw['authorized_at'] ?? $raw['auth_date'] ?? null;

        return [
            'id'                  => $raw['unique_external_id'] ?? $raw['external_id'] ?? $raw['id'] ?? null,
            'sn'                  => strtoupper(trim((string) ($raw['sn'] ?? $raw['serial'] ?? $raw['onu_sn'] ?? $raw['mac'] ?? ''))),
            'olt'                 => $oltName,
            'olt_id'              => $oltId,
            'board'               => $raw['board'] ?? $raw['slot'] ?? null,
            'port'                => $raw['port'] ?? $raw['pon_port'] ?? null,
            'pon_type'            => strtolower((string) ($raw['pon_type'] ?? $raw['gpon_channel'] ?? $raw['technology'] ?? 'gpon')),
            'onu_type'            => $raw['onu_type'] ?? $raw['onu_type_name'] ?? $raw['onu_model'] ?? null,
            'status'              => 'Autorizada',
            'authorization_date'  => $authDate,
            'signal_1310'         => $raw['signal_1310'] ?? null,
            'signal_1490'         => $raw['signal_1490'] ?? null,
            'signal'              => $raw['signal'] ?? null,
            'lookup_source'       => 'configured',
            'already_authorized'  => true,
            'raw'                 => $this->summarizePendingOnuRaw($raw),
        ];
    }

    /**
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function configuredItemToLinkableOnu(array $item): array
    {
        return [
            'id'                 => $item['id'] ?? null,
            'sn'                 => strtoupper(trim((string) ($item['sn'] ?? ''))),
            'olt'                => $item['olt'] ?? null,
            'olt_id'             => $item['olt_id'] ?? null,
            'board'              => $item['board'] ?? null,
            'port'               => $item['port'] ?? null,
            'pon_type'           => strtolower((string) ($item['pon_type'] ?? 'gpon')),
            'onu_type'           => $item['onu_type'] ?? null,
            'status'             => $item['status'] ?? 'Autorizada',
            'authorization_date' => $item['authorization_date'] ?? null,
            'signal_1310'        => $item['signal_1310'] ?? ($item['raw']['signal_1310'] ?? null),
            'signal_1490'        => $item['signal_1490'] ?? ($item['raw']['signal_1490'] ?? null),
            'signal'             => $item['signal'] ?? ($item['raw']['signal'] ?? null),
            'lookup_source'      => 'configured',
            'already_authorized' => true,
            'raw'                => $item,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $payload
     * @return array<string, mixed>|null
     */
    private function searchPendingItemInPayload(?array $payload, string $sn): ?array
    {
        if ($payload === null) {
            return null;
        }

        foreach ($payload['items'] ?? [] as $item) {
            if (! is_array($item)) {
                continue;
            }

            $itemSn = strtoupper((string) ($item['sn'] ?? ''));
            if ($itemSn === $sn || OnuSerialNormalizer::matches($itemSn, $sn)) {
                return $item;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $pending
     * @param  array<string, mixed>  $preset
     */
    private function validatePendingMatchesPreset(array $pending, array $preset): void
    {
        $pendingOltId = (string) ($pending['olt_id'] ?? '');
        $presetOltId = (string) ($preset['olt_id'] ?? '');

        if ($presetOltId !== '' && $pendingOltId !== '' && $presetOltId !== $pendingOltId) {
            throw new RuntimeException('El preajuste seleccionado pertenece a otro OLT.');
        }

        // El tipo de ONU enviado a SmartOLT es el detectado en la ONU pendiente
        // (buildAuthorizeOnuPayload). El preajuste aporta VLAN, zona, perfiles, etc.
    }

    /**
     * @param  array<string, mixed>  $pending
     * @param  array<string, mixed>  $preset
     * @param  array<string, mixed>  $input
     * @return array<string, string>
     */
    private function buildAuthorizeOnuPayload(array $pending, array $preset, array $input): array
    {
        $onuType = trim((string) ($pending['onu_type'] ?? $preset['onu_type'] ?? ''));
        if ($onuType === '') {
            throw new RuntimeException('No se pudo determinar el tipo de ONU para autorizar.');
        }

        $body = [
            'olt_id'   => (string) ($pending['olt_id'] ?? $preset['olt_id'] ?? ''),
            'pon_type' => strtolower((string) ($pending['pon_type'] ?? $preset['pon_type'] ?? 'gpon')),
            'sn'       => (string) ($pending['sn'] ?? ''),
            'onu_type' => $onuType,
            'onu_mode' => (string) ($preset['mode'] ?? $preset['onu_mode'] ?? 'Routing'),
            'vlan'     => (string) ($preset['vlan'] ?? ''),
            'zone'     => (string) ($preset['zone'] ?? ''),
            'name'     => trim((string) ($input['name'] ?? '')),
        ];

        if ($body['olt_id'] === '' || $body['vlan'] === '' || $body['zone'] === '' || $body['sn'] === '') {
            throw new RuntimeException('Faltan datos obligatorios para autorizar la ONU en SmartOLT.');
        }

        if (! empty($pending['board'])) {
            $body['board'] = (string) $pending['board'];
        }

        if (! empty($pending['port'])) {
            $body['port'] = (string) $pending['port'];
        }

        if (! empty($preset['custom_profile'])) {
            $body['custom_profile'] = (string) $preset['custom_profile'];
        }

        if (! empty($preset['upload_speed_profile_name'])) {
            $body['upload_speed_profile_name'] = (string) $preset['upload_speed_profile_name'];
        }

        if (! empty($preset['download_speed_profile_name'])) {
            $body['download_speed_profile_name'] = (string) $preset['download_speed_profile_name'];
        }

        $address = trim((string) ($input['address_or_comment'] ?? ''));
        if ($address !== '') {
            $body['address_or_comment'] = $address;
        }

        $externalId = trim((string) ($input['external_id'] ?? ''));
        if ($externalId !== '') {
            $body['onu_external_id'] = $externalId;
        }

        return $body;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function summarizeAuthorizeResponse(?array $body, ?string $rawBody): string
    {
        if ($body !== null) {
            return mb_substr((string) json_encode([
                'status'        => $body['status'] ?? null,
                'response_code' => $body['response_code'] ?? null,
                'response'      => $body['response'] ?? null,
                'error'         => $body['error'] ?? null,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), 0, 800);
        }

        return mb_substr(trim((string) $rawBody), 0, 800);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<string, mixed>
     */
    private function buildSummaryFromRawOnus(array $rawItems): array
    {
        $online = 0;
        $pwrFail = 0;
        $los = 0;
        $na = 0;
        $onlineWithoutReading = 0;
        $warningSignal = 0;
        $criticalSignal = 0;

        foreach ($rawItems as $raw) {
            $operationalStatus = $this->resolveOperationalStatus($raw);
            $signalMeta = $this->resolveSignalMeta($raw);
            $category = $operationalStatus['category'];

            if ($category === 'online') {
                if ($signalMeta['has_reading']) {
                    $online++;

                    if ($signalMeta['dbm'] !== null) {
                        if ($signalMeta['dbm'] <= -27) {
                            $criticalSignal++;
                        } elseif ($signalMeta['dbm'] <= -25) {
                            $warningSignal++;
                        }
                    }
                } else {
                    $onlineWithoutReading++;
                }

                continue;
            }

            if ($category === 'pwr_fail') {
                $pwrFail++;
                continue;
            }

            if ($category === 'los') {
                $los++;
                continue;
            }

            if ($category === 'na') {
                $na++;
            }
        }

        $offline = $pwrFail + $los + $na;
        $lowSignal = $warningSignal + $criticalSignal;

        return [
            'waiting_authorization'   => 0,
            'gpon_waiting'            => 0,
            'online'                  => $online,
            'offline'                 => $offline,
            'total_configured'        => count($rawItems),
            'total_authorized'        => count($rawItems),
            'low_signal'              => $lowSignal,
            'warning_signal'          => $warningSignal,
            'critical_signal'         => $criticalSignal,
            'pwr_fail'                => $pwrFail,
            'los'                     => $los,
            'na'                      => $na,
            'online_without_reading'  => $onlineWithoutReading,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @param  array<string, mixed>  $summary
     * @return array<string, mixed>
     */
    private function buildDiagnostics(array $rawItems, array $summary): array
    {
        $statusValues = [];
        $availableFields = [];

        if ($rawItems !== []) {
            $availableFields = array_keys($rawItems[0]);
        }

        foreach ($rawItems as $raw) {
            $status = trim((string) ($raw[self::STATUS_FIELD] ?? ''));
            $label = $status === '' ? '(vacío)' : $status;
            $statusValues[$label] = ($statusValues[$label] ?? 0) + 1;
        }

        arsort($statusValues);

        return [
            'total_records'          => count($rawItems),
            'status_field_used'      => self::STATUS_FIELD,
            'signal_fields_used'     => self::SIGNAL_FIELDS,
            'unique_status_values'   => $statusValues,
            'calculation_rules'      => [
                'online'         => 'status=Online y lectura óptica válida (signal_1310/signal/signal_1490)',
                'offline'        => 'Power fail + LOS + N/A (Offline o vacío)',
                'pwr_fail'       => 'status=Power fail',
                'los'            => 'status=LOS',
                'na'             => 'status=Offline o vacío',
                'warning_signal' => 'Online con señal entre -25 y -27 dBm',
                'critical_signal'=> 'Online con señal peor que -27 dBm',
                'low_signal'     => 'warning_signal + critical_signal',
            ],
            'sample_onus'            => $this->buildSampleOnus($rawItems),
            'calculated_summary'     => [
                'online'          => $summary['online'] ?? 0,
                'offline'         => $summary['offline'] ?? 0,
                'pwr_fail'        => $summary['pwr_fail'] ?? 0,
                'los'             => $summary['los'] ?? 0,
                'na'              => $summary['na'] ?? 0,
                'low_signal'      => $summary['low_signal'] ?? 0,
                'online_no_reading' => $summary['online_without_reading'] ?? 0,
            ],
            'available_fields'       => $availableFields,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $rawItems
     * @return array<int, array<string, mixed>>
     */
    private function buildSampleOnus(array $rawItems): array
    {
        $samples = [];
        $targets = ['online', 'pwr_fail', 'los', 'na', 'online_no_reading'];

        foreach ($targets as $target) {
            foreach ($rawItems as $raw) {
                $operationalStatus = $this->resolveOperationalStatus($raw);
                $signalMeta = $this->resolveSignalMeta($raw);
                $category = $operationalStatus['category'];

                $match = match ($target) {
                    'online'            => $category === 'online' && $signalMeta['has_reading'],
                    'online_no_reading' => $category === 'online' && ! $signalMeta['has_reading'],
                    default             => $category === $target,
                };

                if (! $match) {
                    continue;
                }

                $samples[] = [
                    'sn'               => $raw['sn'] ?? null,
                    'olt'              => $raw['olt_name'] ?? null,
                    'status'           => $raw[self::STATUS_FIELD] ?? null,
                    'signal_1310'      => $raw['signal_1310'] ?? null,
                    'signal'           => $raw['signal'] ?? null,
                    'signal_1490'      => $raw['signal_1490'] ?? null,
                    'board'            => $raw['board'] ?? null,
                    'port'             => $raw['port'] ?? null,
                    'onu_type'         => $raw['onu_type_name'] ?? $raw['onu_type'] ?? null,
                    'category'         => $category,
                    'has_signal_reading' => $signalMeta['has_reading'],
                ];

                break;
            }
        }

        if ($samples === [] && $rawItems !== []) {
            $raw = $rawItems[0];
            $samples[] = [
                'sn'          => $raw['sn'] ?? null,
                'olt'         => $raw['olt_name'] ?? null,
                'status'      => $raw[self::STATUS_FIELD] ?? null,
                'signal_1310' => $raw['signal_1310'] ?? null,
                'signal'      => $raw['signal'] ?? null,
                'board'       => $raw['board'] ?? null,
                'port'        => $raw['port'] ?? null,
            ];
        }

        return array_slice($samples, 0, 5);
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{raw: string, token: string, category: string}
     */
    private function resolveOperationalStatus(array $raw): array
    {
        $rawStatus = trim((string) ($raw[self::STATUS_FIELD] ?? ''));
        $token = strtolower($rawStatus);

        $category = match (true) {
            $token === 'online' => 'online',
            $this->isPowerFailStatus($token) => 'pwr_fail',
            $this->isLosStatus($token) => 'los',
            $this->isNaStatus($token) => 'na',
            default => 'other',
        };

        return [
            'raw'      => $rawStatus,
            'token'    => $token,
            'category' => $category,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    public function resolveDualRxSignal(array $raw): array
    {
        // 1490 nm = Rx en la ONU (downstream). 1310 nm = Rx en la OLT (upstream).
        $onuMeta = $this->resolveSignalMetaFromField($raw, 'signal_1490');
        if (! ($onuMeta['has_reading'] ?? false)) {
            $onuMeta = $this->resolveSignalMetaFromField($raw, 'signal');
        }
        $oltMeta = $this->resolveSignalMetaFromField($raw, 'signal_1310');

        $hasOnu = (bool) ($onuMeta['has_reading'] ?? false);
        $hasOlt = (bool) ($oltMeta['has_reading'] ?? false);
        $hasBoth = $hasOnu && $hasOlt;
        $hasAny = $hasOnu || $hasOlt;
        $threshold = self::RX_THRESHOLD_DBM;
        $ok = $hasBoth
            && $onuMeta['dbm'] !== null
            && $oltMeta['dbm'] !== null
            && $onuMeta['dbm'] > $threshold
            && $oltMeta['dbm'] > $threshold;

        return [
            'has_reading'       => $hasAny,
            'has_both_readings' => $hasBoth,
            'ok'                => $ok,
            'threshold_dbm'     => $threshold,
            'onu'               => $onuMeta,
            'olt'               => $oltMeta,
            'display'           => match (true) {
                $hasBoth => sprintf(
                    'Señal Rx ONU/OLT: %s / %s',
                    $onuMeta['display'] ?? '—',
                    $oltMeta['display'] ?? '—',
                ),
                $hasOnu => sprintf('Señal Rx ONU: %s (esperando lectura OLT)', $onuMeta['display'] ?? '—'),
                $hasOlt => sprintf('Señal Rx OLT: %s (esperando lectura ONU)', $oltMeta['display'] ?? '—'),
                default => null,
            },
        ];
    }

    /**
     * @param  array<string, mixed>|null  $onu
     * @return array<string, mixed>
     */
    public function resolveDualRxForOnu(?array $onu): array
    {
        if ($onu === null) {
            return $this->emptyDualRxSignal();
        }

        $raw = [];
        foreach (['signal_1310', 'signal_1490', 'signal'] as $field) {
            if (array_key_exists($field, $onu) && $onu[$field] !== null && $onu[$field] !== '') {
                $raw[$field] = $onu[$field];
            } elseif (is_array($onu['raw'] ?? null) && array_key_exists($field, $onu['raw'])) {
                $raw[$field] = $onu['raw'][$field];
            }
        }

        if ($raw === []) {
            return $this->emptyDualRxSignal();
        }

        return $this->resolveDualRxSignal($raw);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyDualRxSignal(): array
    {
        return [
            'has_reading'       => false,
            'has_both_readings' => false,
            'ok'                => false,
            'threshold_dbm'     => self::RX_THRESHOLD_DBM,
            'onu'               => $this->emptySignalMeta('signal_1490'),
            'olt'               => $this->emptySignalMeta('signal_1310'),
            'display'           => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{has_reading: bool, dbm: ?float, display: ?string, field: string}
     */
    private function resolveSignalMetaFromField(array $raw, string $field): array
    {
        $value = $raw[$field] ?? null;
        if (! $this->isValidSignalValue($value)) {
            return $this->emptySignalMeta($field);
        }

        return [
            'has_reading' => true,
            'dbm'         => $this->parseSignalDbm($value),
            'display'     => $this->formatSignal($value),
            'field'       => $field,
        ];
    }

    /**
     * @return array{has_reading: bool, dbm: null, display: null, field: string}
     */
    private function emptySignalMeta(string $field): array
    {
        return [
            'has_reading' => false,
            'dbm'         => null,
            'display'     => null,
            'field'       => $field,
        ];
    }

    /**
     * @param  array<string, mixed>  $raw
     * @return array{has_reading: bool, dbm: ?float, display: ?string, field: ?string}
     */
    private function resolveSignalMeta(array $raw): array
    {
        foreach (self::SIGNAL_FIELDS as $field) {
            $value = $raw[$field] ?? null;
            if (! $this->isValidSignalValue($value)) {
                continue;
            }

            return [
                'has_reading' => true,
                'dbm'         => $this->parseSignalDbm($value),
                'display'     => $this->formatSignal($value),
                'field'       => $field,
            ];
        }

        return [
            'has_reading' => false,
            'dbm'         => null,
            'display'     => null,
            'field'       => null,
        ];
    }

    /**
     * @param  array{raw: string, token: string, category: string}  $operationalStatus
     */
    private function normalizeOnuStatusLabel(array $operationalStatus, bool $hasSignalReading): string
    {
        return match ($operationalStatus['category']) {
            'online'   => $hasSignalReading ? 'Online' : 'Online (sin lectura)',
            'pwr_fail' => 'Power fail',
            'los'      => 'LOS',
            'na'       => $operationalStatus['raw'] === '' ? 'N/A' : ucfirst($operationalStatus['raw']),
            default    => $operationalStatus['raw'] === '' ? 'Desconocido' : ucfirst($operationalStatus['raw']),
        };
    }

    private function isPowerFailStatus(string $token): bool
    {
        return in_array($token, [
            'power fail',
            'powerfail',
            'pwr fail',
            'pwrfail',
            'power failure',
            'dying gasp',
            'dyinggasp',
        ], true);
    }

    private function isLosStatus(string $token): bool
    {
        return in_array($token, [
            'los',
            'loss of signal',
            'fiber cut',
            'fibercut',
        ], true);
    }

    private function isNaStatus(string $token): bool
    {
        return $token === ''
            || in_array($token, ['offline', 'n/a', 'na', 'unknown'], true);
    }

    private function isValidSignalValue(mixed $value): bool
    {
        if ($value === null || $value === '') {
            return false;
        }

        $normalized = strtolower(trim((string) $value));

        return ! in_array($normalized, ['n/a', 'na', '-', 'null', 'none'], true);
    }

    /**
     * @param  array<string, mixed>  $raw
     */
    private function extractVlanFromServicePorts(array $raw): ?string
    {
        $ports = $raw['service_ports'] ?? null;
        if (! is_array($ports) || $ports === []) {
            return null;
        }

        $first = $ports[0] ?? null;

        return is_array($first) ? ($first['vlan'] ?? null) : null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<string, array<int, string>>
     */
    private function buildFilterOptions(array $items): array
    {
        $unique = fn (string $key) => collect($items)
            ->pluck($key)
            ->filter(fn ($v) => $v !== null && $v !== '')
            ->map(fn ($v) => (string) $v)
            ->unique()
            ->sort()
            ->values()
            ->all();

        return [
            'olt'       => $unique('olt'),
            'board'     => $unique('board'),
            'port'      => $unique('port'),
            'zone'      => $unique('zone'),
            'onu_type'  => $unique('onu_type'),
            'status'    => $unique('status'),
        ];
    }

    private function formatSignal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return (string) $value;
        }

        return trim((string) $value);
    }

    private function parseSignalDbm(mixed $value): ?float
    {
        if (! $this->isValidSignalValue($value)) {
            return null;
        }

        if (is_numeric($value)) {
            return (float) $value;
        }

        if (preg_match('/-?\d+(?:\.\d+)?/', (string) $value, $matches)) {
            return (float) $matches[0];
        }

        return null;
    }

    /**
     * @param  array<mixed>  $value
     */
    private function isListArray(array $value): bool
    {
        if ($value === []) {
            return true;
        }

        return array_keys($value) === range(0, count($value) - 1);
    }

    public function resolveOnuExternalIdBySn(
        string $sn,
        ?string $oltId = null,
        ?string $board = null,
        ?string $port = null,
    ): ?string {
        $this->assertIntegrationReady();

        $sn = strtoupper(trim($sn));
        if ($sn === '') {
            return null;
        }

        $query = array_filter([
            'olt_id' => trim((string) $oltId) !== '' ? trim((string) $oltId) : null,
            'board'  => trim((string) $board) !== '' ? trim((string) $board) : null,
            'port'   => trim((string) $port) !== '' ? trim((string) $port) : null,
        ]);

        try {
            $setting = $this->settingsService->get();
            $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
            $url = $this->smartoltService->buildApiUrl($baseUrl, self::CONFIGURED_PATH);
            if ($query !== []) {
                $url .= '?' . http_build_query($query);
            }

            $http = \Illuminate\Support\Facades\Http::withHeaders(
                $this->smartoltService->buildHeaders($setting->decrypted_api_key)
            )->timeout(90);

            if (app()->environment('local')) {
                $http = $http->withoutVerifying();
            }

            $body = $http->get($url)->json();
            $items = $body['onus'] ?? $body['response'] ?? [];

            if (! is_array($items)) {
                return null;
            }

            foreach ($items as $row) {
                if (! is_array($row)) {
                    continue;
                }

                $candidateSn = strtoupper(trim((string) ($row['sn'] ?? $row['serial'] ?? '')));
                if ($candidateSn !== $sn) {
                    continue;
                }

                $externalId = trim((string) ($row['unique_external_id'] ?? $row['onu_external_id'] ?? ''));
                if ($externalId !== '') {
                    return $externalId;
                }

                return $sn;
            }
        } catch (\Throwable $e) {
            Log::warning('SmartOLT resolve external id failed', ['sn' => $sn, 'error' => $e->getMessage()]);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function setOnuMgmtIpDhcp(string $externalId, array $config): array
    {
        $vlan = trim((string) ($config['mgmt_vlan_id'] ?? '3002'));

        return $this->callOnuAction(self::SET_MGMT_IP_DHCP_PATH, $externalId, array_filter([
            'vlan'            => $vlan,
            'tr069_profile'   => (string) ($config['tr069_profile'] ?? 'SmartOLT'),
            'mgmt_ip_mode'    => 'DHCP',
        ]));
    }

    /**
     * @param  array<string, mixed>  $config
     * @return array<string, mixed>
     */
    public function enableOnuTr069(string $externalId, array $config): array
    {
        return $this->callOnuAction(self::ENABLE_TR069_PATH, $externalId, [
            'tr069_profile' => (string) ($config['tr069_profile'] ?? 'SmartOLT'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function setOnuWanModePppoe(string $externalId, string $username, string $password): array
    {
        return $this->callOnuAction(self::SET_WAN_PPPOE_PATH, $externalId, [
            'username' => $username,
            'password' => $password,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function resyncOnuConfig(string $externalId): array
    {
        return $this->callOnuAction(self::RESYNC_CONFIG_PATH, $externalId, []);
    }

    /**
     * @param  array<string, string>  $form
     * @return array<string, mixed>
     */
    private function callOnuAction(string $pathTemplate, string $externalId, array $form): array
    {
        $this->assertIntegrationReady();

        $externalId = preg_replace('/[^A-Za-z0-9]/', '', trim($externalId)) ?? '';
        if ($externalId === '') {
            throw new RuntimeException('ONU external ID inválido.');
        }

        $path = rtrim($pathTemplate, '/') . '/' . $externalId;
        $setting = $this->settingsService->get();
        $baseUrl = $this->smartoltService->resolveBaseUrl($setting->base_url);
        $urlCalled = $this->smartoltService->buildApiUrl((string) $baseUrl, $path);

        $response = $this->smartoltService->requestForm('POST', $path, $form);
        $body = $response['body'];
        $message = $this->extractSmartoltMessage($body);
        $success = ($response['ok'] ?? false)
            && ($body['status'] ?? false) !== false
            && strtolower((string) ($body['response_code'] ?? 'success')) !== 'error';

        if (! $success) {
            throw new RuntimeException($message ?: 'SmartOLT rechazó la operación.');
        }

        return [
            'success'    => true,
            'message'    => $message ?: 'Operación completada en SmartOLT.',
            'endpoint'   => $path,
            'url_called' => $urlCalled,
            'status_code'=> $response['status'] ?? null,
            'payload'    => $form,
            'response'   => $body,
        ];
    }
}
