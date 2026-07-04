<?php

namespace App\Services;

use App\Models\SmartoltSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class SmartoltService
{
    private const TIMEOUT_SECONDS = 15;

    public const DEFAULT_TIMEOUT_SECONDS = 15;

    /** Full ONU inventory can take minutes on large OLTs (1000+ ONUs). */
    public const CONFIGURED_ONUS_TIMEOUT_SECONDS = 150;

    public const PENDING_ONUS_TIMEOUT_SECONDS = 60;

    public const AUTHORIZE_TIMEOUT_SECONDS = 120;

    public const RESYNC_TIMEOUT_SECONDS = 45;

    public const DEFAULT_TEST_ENDPOINT = 'get_all_onus_details';

    /**
     * @var array<string, array{path: string, method: string, label: string, type: string, rate_limit_warning: bool}>
     */
    public const TEST_ENDPOINTS = [
        'get_all_onus_details' => [
            'path'               => '/api/onu/get_all_onus_details',
            'method'             => 'GET',
            'label'              => 'Listar ONUs configuradas',
            'type'               => 'onus',
            'rate_limit_warning' => true,
        ],
        'get_onus_authorizations_report' => [
            'path'               => '/api/onu/get_onus_authorizations_report',
            'method'             => 'GET',
            'label'              => 'Reporte de autorizaciones',
            'type'               => 'onus',
            'rate_limit_warning' => false,
        ],
        'get_olts' => [
            'path'               => '/api/system/get_olts',
            'method'             => 'GET',
            'label'              => 'Listar OLTs',
            'type'               => 'olts',
            'rate_limit_warning' => false,
        ],
    ];

    public function __construct(
        private readonly SmartoltSettingsService $settingsService,
    ) {}

    /**
     * @return array<int, array{value: string, label: string, rate_limit_warning: bool}>
     */
    public function testEndpointOptions(): array
    {
        return collect(self::TEST_ENDPOINTS)
            ->map(fn (array $config, string $key) => [
                'value'              => $key,
                'label'              => $config['label'],
                'rate_limit_warning' => $config['rate_limit_warning'],
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{success: bool, message: string, data?: array<string, mixed>}
     */
    public function testConnection(?SmartoltSetting $setting = null, ?string $testEndpointKey = null): array
    {
        $setting ??= $this->settingsService->get();
        $endpointKey = $this->resolveTestEndpointKey($testEndpointKey ?? $setting->test_endpoint);
        $endpointConfig = self::TEST_ENDPOINTS[$endpointKey];

        $apiKey = $setting->decrypted_api_key;
        if (empty($apiKey)) {
            return $this->finalizeTest($setting, false, 'No hay API Key configurada. Guarde una clave antes de probar.');
        }

        $baseUrl = $this->resolveBaseUrl($setting->base_url);
        if ($baseUrl === null) {
            return $this->finalizeTest($setting, false, 'Configure la URL base de SmartOLT antes de probar.');
        }

        $apiPath = $endpointConfig['path'];
        $method = $endpointConfig['method'];
        $urlCalled = $this->buildApiUrl($baseUrl, $apiPath);

        try {
            $response = $this->request($method, $apiPath, $apiKey, $baseUrl);
            $body = $response['body'];
            $statusCode = $response['status'];
            $recordCount = $this->countRecords($body);

            $diagnostics = $this->buildDiagnostics(
                $endpointKey,
                $endpointConfig,
                $urlCalled,
                $statusCode,
                $body,
                $response['raw_body'] ?? null,
                $recordCount,
            );

            if (! $response['ok']) {
                $message = $this->extractErrorMessage($body)
                    ?? "SmartOLT respondió con HTTP {$statusCode}.";

                return $this->finalizeTest($setting, false, $message, array_merge($diagnostics, [
                    'error_message' => $message,
                ]));
            }

            if ($body === null) {
                $message = 'SmartOLT respondió sin JSON válido. Revise URL base y API Key.';

                return $this->finalizeTest($setting, false, $message, array_merge($diagnostics, [
                    'error_message' => $message,
                ]));
            }

            if ($this->responseIndicatesFailure($body)) {
                $message = $this->extractErrorMessage($body)
                    ?? 'SmartOLT rechazó la solicitud. Verifique la API Key, URL base y permisos del endpoint.';

                return $this->finalizeTest($setting, false, $message, array_merge($diagnostics, [
                    'error_message' => $message,
                ]));
            }

            if ($recordCount === 0) {
                $label = $endpointConfig['type'] === 'onus' ? 'ONUs' : 'OLTs';
                $message = "API respondió correctamente, pero el endpoint no devolvió {$label}. Revise permisos o seleccione otro método de prueba.";

                return $this->finalizeTest($setting, false, $message, array_merge($diagnostics, [
                    'error_message' => $message,
                ]));
            }

            $methodLabel = $endpointKey;
            $countLabel = $endpointConfig['type'] === 'onus' ? 'ONUs encontradas' : 'OLTs encontradas';
            $message = "API conectada correctamente. Método usado: {$methodLabel}. {$countLabel}: {$recordCount}. Status code: {$statusCode}.";

            return $this->finalizeTest($setting, true, $message, $diagnostics);
        } catch (RuntimeException $e) {
            Log::warning('SmartOLT test connection failed', [
                'message'  => $e->getMessage(),
                'url'      => $urlCalled,
                'endpoint' => $endpointKey,
            ]);

            return $this->finalizeTest($setting, false, $e->getMessage(), [
                'test_endpoint'   => $endpointKey,
                'endpoint'        => $apiPath,
                'method'          => $method,
                'url_called'      => $urlCalled,
                'auth_header'     => 'X-Token',
                'error_message'   => $e->getMessage(),
            ]);
        } catch (\Throwable $e) {
            Log::error('SmartOLT test connection unexpected error', [
                'message'  => $e->getMessage(),
                'url'      => $urlCalled,
                'endpoint' => $endpointKey,
            ]);

            $message = 'No se pudo conectar con SmartOLT. Verifique URL base, API Key y conectividad.';

            return $this->finalizeTest($setting, false, $message, [
                'test_endpoint' => $endpointKey,
                'endpoint'      => $apiPath,
                'method'        => $method,
                'url_called'    => $urlCalled,
                'auth_header'   => 'X-Token',
                'error_message' => $e->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, scalar|null>  $form
     * @return array{ok: bool, status: int, body: array<string, mixed>|null, raw_body: string|null}
     */
    public function requestForm(
        string $method,
        string $path,
        array $form,
        ?string $apiKey = null,
        ?string $baseUrl = null,
        int $timeoutSeconds = self::TIMEOUT_SECONDS,
    ): array {
        $setting = $this->settingsService->get();
        $apiKey ??= $setting->decrypted_api_key;
        $baseUrl ??= $this->resolveBaseUrl($setting->base_url);

        if (empty($apiKey)) {
            throw new RuntimeException('No hay API Key configurada para SmartOLT.');
        }

        if ($baseUrl === null) {
            throw new RuntimeException('No hay URL base configurada para SmartOLT.');
        }

        $url = $this->buildApiUrl($baseUrl, $path);

        $http = Http::acceptJson()
            ->withHeaders($this->buildHeaders($apiKey))
            ->timeout($timeoutSeconds);

        if (app()->environment('local')) {
            $http = $http->withoutVerifying();
        }

        $payload = [];
        foreach ($form as $key => $value) {
            if ($value === null || $value === '') {
                continue;
            }
            $payload[(string) $key] = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
        }

        $response = match (strtoupper($method)) {
            'PUT'    => $http->asForm()->put($url, $payload),
            'PATCH'  => $http->asForm()->patch($url, $payload),
            default  => $http->asForm()->post($url, $payload),
        };

        $rawBody = $response->body();

        return [
            'ok'       => $response->successful(),
            'status'   => $response->status(),
            'body'     => $response->json(),
            'raw_body' => is_string($rawBody) ? $rawBody : null,
        ];
    }

    /**
     * @return array{ok: bool, status: int, body: array<string, mixed>|null, raw_body: string|null}
     */
    public function request(
        string $method,
        string $path,
        ?string $apiKey = null,
        ?string $baseUrl = null,
        ?int $timeoutSeconds = null,
    ): array {
        $setting = $this->settingsService->get();
        $apiKey ??= $setting->decrypted_api_key;
        $baseUrl ??= $this->resolveBaseUrl($setting->base_url);

        if (empty($apiKey)) {
            throw new RuntimeException('No hay API Key configurada para SmartOLT.');
        }

        if ($baseUrl === null) {
            throw new RuntimeException('No hay URL base configurada para SmartOLT.');
        }

        $url = $this->buildApiUrl($baseUrl, $path);

        $http = Http::acceptJson()
            ->withHeaders($this->buildHeaders($apiKey))
            ->timeout($timeoutSeconds ?? self::TIMEOUT_SECONDS);

        if (app()->environment('local')) {
            $http = $http->withoutVerifying();
        }

        $response = match (strtoupper($method)) {
            'POST'   => $http->post($url),
            'PUT'    => $http->put($url),
            'PATCH'  => $http->patch($url),
            'DELETE' => $http->delete($url),
            default  => $http->get($url),
        };

        $rawBody = $response->body();

        return [
            'ok'       => $response->successful(),
            'status'   => $response->status(),
            'body'     => $response->json(),
            'raw_body' => is_string($rawBody) ? $rawBody : null,
        ];
    }

    /**
     * @return array<string, string>
     */
    public function buildHeaders(string $apiKey): array
    {
        return [
            'X-Token' => $apiKey,
            'Accept'  => 'application/json',
        ];
    }

    public function resolveBaseUrl(?string $baseUrl): ?string
    {
        $value = trim((string) $baseUrl);

        if ($value === '') {
            return null;
        }

        if (! preg_match('#^https?://#i', $value)) {
            $value = 'https://' . $value;
        }

        $parsed = parse_url($value);
        if (! is_array($parsed) || empty($parsed['host'])) {
            $host = preg_replace('#^https?://#i', '', $value) ?? $value;
            $host = rtrim($host, '/');
            $host = preg_replace('#/api.*$#i', '', $host) ?? $host;

            if (! str_contains($host, '.')) {
                $host .= '.smartolt.com';
            }

            return 'https://' . $host;
        }

        $scheme = strtolower((string) ($parsed['scheme'] ?? 'https'));
        $host = $parsed['host'];
        $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';

        return "{$scheme}://{$host}{$port}";
    }

    public function buildApiUrl(string $baseOrigin, string $apiPath): string
    {
        $origin = rtrim($baseOrigin, '/');
        $path = '/' . ltrim($apiPath, '/');

        if (! str_starts_with($path, '/api/')) {
            $path = '/api/' . ltrim($path, '/api/');
        }

        return $origin . $path;
    }

    public function resolveTestEndpointKey(?string $key): string
    {
        $key = trim((string) $key);

        if ($key !== '' && isset(self::TEST_ENDPOINTS[$key])) {
            return $key;
        }

        return self::DEFAULT_TEST_ENDPOINT;
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function responseIndicatesFailure(?array $body): bool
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
    private function extractErrorMessage(?array $body): ?string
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
    private function countRecords(?array $body): int
    {
        if ($body === null) {
            return 0;
        }

        $list = $body['response'] ?? $body['data'] ?? $body['onus'] ?? $body['olts'] ?? null;

        if (is_array($list)) {
            if ($this->isListArray($list)) {
                return count($list);
            }

            foreach (['onus', 'olts', 'items', 'records'] as $nestedKey) {
                if (isset($list[$nestedKey]) && is_array($list[$nestedKey])) {
                    return count($list[$nestedKey]);
                }
            }

            return count($list);
        }

        return 0;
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

    /**
     * @param  array<string, mixed>  $endpointConfig
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private function buildDiagnostics(
        string $endpointKey,
        array $endpointConfig,
        string $urlCalled,
        int $statusCode,
        ?array $body,
        ?string $rawBody,
        int $recordCount,
    ): array {
        return [
            'test_endpoint'     => $endpointKey,
            'test_endpoint_label' => $endpointConfig['label'],
            'endpoint'          => $endpointConfig['path'],
            'method'            => $endpointConfig['method'],
            'url_called'        => $urlCalled,
            'status_code'       => $statusCode,
            'auth_header'       => 'X-Token',
            'record_type'       => $endpointConfig['type'],
            'record_count'      => $recordCount,
            'onus_count'        => $endpointConfig['type'] === 'onus' ? $recordCount : null,
            'olt_count'         => $endpointConfig['type'] === 'olts' ? $recordCount : null,
            'response_summary'  => $this->summarizeResponse($body, $rawBody),
            'rate_limit_warning' => $endpointConfig['rate_limit_warning']
                ? 'No usar repetidamente esta prueba: SmartOLT limita get_all_onus_details a 15 llamadas por hora.'
                : null,
            'error_message'     => null,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $body
     */
    private function summarizeResponse(?array $body, ?string $rawBody): string
    {
        if ($body !== null) {
            $summary = [
                'keys'           => array_keys($body),
                'status'         => $body['status'] ?? null,
                'response_code'  => $body['response_code'] ?? null,
                'response_type'  => isset($body['response']) ? gettype($body['response']) : null,
                'response_count' => is_array($body['response'] ?? null) ? count($body['response']) : null,
            ];

            if (is_array($body['response'] ?? null) && $body['response'] !== []) {
                $first = $body['response'][0] ?? reset($body['response']);
                if (is_array($first)) {
                    $summary['first_item_keys'] = array_keys($first);
                }
            }

            $encoded = json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

            return mb_substr((string) $encoded, 0, 500);
        }

        $snippet = trim((string) $rawBody);

        if ($snippet === '') {
            return 'Sin cuerpo de respuesta.';
        }

        return mb_substr($snippet, 0, 500);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{success: bool, message: string, data?: array<string, mixed>}
     */
    private function finalizeTest(SmartoltSetting $setting, bool $success, string $message, array $data = []): array
    {
        $fresh = $this->settingsService->recordTestResult($setting, $success, $message);

        return [
            'success' => $success,
            'message' => $message,
            'data'    => array_merge($data, [
                'last_test_status'  => $fresh->last_test_status,
                'last_test_message' => $fresh->last_test_message,
                'last_test_at'      => $fresh->last_test_at?->toIso8601String(),
            ]),
        ];
    }
}
