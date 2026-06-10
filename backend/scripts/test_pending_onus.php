<?php

require __DIR__ . '/../vendor/autoload.php';

$app = require __DIR__ . '/../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$service = app(App\Services\SmartoltService::class);
$settings = app(App\Services\SmartoltSettingsService::class)->get();
$baseUrl = $service->resolveBaseUrl($settings->base_url);

// get OLT ids first
$oltsBody = $service->request('GET', '/api/system/get_olts')['body'] ?? [];
$olts = $oltsBody['response'] ?? $oltsBody['olts'] ?? [];
$oltIds = [];
if (is_array($olts)) {
    foreach ($olts as $olt) {
        if (is_array($olt) && isset($olt['id'])) {
            $oltIds[] = (string) $olt['id'];
        }
    }
}
echo 'olt_ids=' . implode(',', $oltIds) . "\n\n";

$endpoints = [
    'get_unconfigured_onus' => '/api/onu/get_unconfigured_onus',
    'get_all_unconfigured_onus' => '/api/onu/get_all_unconfigured_onus',
    'get_onus_authorizations_report' => '/api/onu/get_onus_authorizations_report',
    'unconfigured_onus' => '/api/onu/unconfigured_onus',
    'get_waiting_authorization_onus' => '/api/onu/get_waiting_authorization_onus',
    'get_new_onus' => '/api/onu/get_new_onus',
    'get_unconfigured' => '/api/onu/get_unconfigured',
];

foreach ($oltIds as $oltId) {
    $endpoints["get_unconfigured_onus_{$oltId}"] = "/api/onu/get_unconfigured_onus/{$oltId}";
    $endpoints["unconfigured_by_olt_{$oltId}"] = "/api/onu/get_all_unconfigured_onus/{$oltId}";
}

foreach ($endpoints as $key => $path) {
    $url = $service->buildApiUrl($baseUrl, $path);
    echo "=== {$key} ===\n";
    echo "url={$url}\n";
    try {
        $r = $service->request('GET', $path);
        $body = $r['body'];
        $list = $body['response'] ?? $body['onus'] ?? $body['data'] ?? null;
        $count = is_array($list) ? count($list) : 0;
        echo "status={$r['status']} count={$count}\n";
        if (is_array($list) && $list !== []) {
            $first = $list[0] ?? reset($list);
            if (is_array($first)) {
                echo 'keys=' . implode(',', array_keys($first)) . "\n";
                echo 'sample=' . json_encode($first, JSON_UNESCAPED_UNICODE) . "\n";
            }
        } else {
            echo 'body_keys=' . (is_array($body) ? implode(',', array_keys($body)) : 'null') . "\n";
            echo 'response_snippet=' . mb_substr(json_encode($body, JSON_UNESCAPED_UNICODE), 0, 400) . "\n";
        }
    } catch (Throwable $e) {
        echo 'error=' . $e->getMessage() . "\n";
    }
    echo "\n";
}
