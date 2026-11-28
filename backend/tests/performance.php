<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$username = getenv('PERF_USERNAME') ?: 'admin';
$password = getenv('PERF_PASSWORD') ?: 'Admin@123456';
$p95LimitMs = max(1, (int) (getenv('PERF_P95_MS') ?: 1000));
$concurrency = max(1, (int) (getenv('PERF_CONCURRENT') ?: 50));
$concurrencyLimitMs = max(1, (int) (getenv('PERF_CONCURRENT_MAX_MS') ?: 10000));
$iterations = max(1, (int) (getenv('PERF_ITERATIONS') ?: 5));
$endDate = date('Y-m-d');
$startDate = date('Y-m-d', strtotime('-365 days'));

function perfRequest(string $method, string $path, ?array $json = null, ?string $token = null): array
{
    global $base;
    $headers = ['Accept: application/json'];
    if ($token !== null) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($json !== null) {
        $headers[] = 'Content-Type: application/json';
    }
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    if ($json !== null) {
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE));
    }
    $started = hrtime(true);
    $raw = curl_exec($curl);
    $duration = (hrtime(true) - $started) / 1000000;
    $status = (int) curl_getinfo($curl, CURLINFO_HTTP_CODE);
    $error = curl_error($curl);
    curl_close($curl);
    if ($raw === false || $error !== '') {
        throw new RuntimeException($error ?: 'HTTP request failed');
    }

    return [$status, json_decode((string) $raw, true), $duration];
}

function percentile(array $values, float $percentile): float
{
    sort($values, SORT_NUMERIC);
    $index = max(0, (int) ceil(count($values) * $percentile) - 1);
    return (float) $values[$index];
}

[, $login] = perfRequest('POST', '/api/login', ['username' => $username, 'password' => $password]);
if (($login['code'] ?? -1) !== 0) {
    throw new RuntimeException('Performance login failed');
}
$token = (string) ($login['data']['token'] ?? '');
if ($token === '') {
    throw new RuntimeException('Performance token is missing');
}

$endpoints = [
    'user info' => '/api/user/info',
    'users' => '/api/user/list?page=1&page_size=20',
    'suppliers' => '/api/supplier/list?page=1&page_size=20',
    'inspection items' => '/api/inspectionItem/list?page=1&page_size=20',
    'IQC lots' => '/api/iqc/lot/list?page=1&page_size=20',
    'IPQC tasks' => '/api/ipqc/order/list?page=1&page_size=20',
    'FQC tasks' => '/api/fqc/order/list?page=1&page_size=20',
    'NCR' => '/api/ncr/list?page=1&page_size=20',
    'complaints' => '/api/complaint/list?page=1&page_size=20',
    'lab samples' => '/api/lab/sample/list?page=1&page_size=20',
    'documents' => '/api/document/list?page=1&page_size=20',
    'NPI' => '/api/npi/list?page=1&page_size=20',
    'supplier assessments' => '/api/supplierAssess/list?page=1&page_size=20',
    'quality dashboard' => '/api/stat/dashboard?start_date=' . $startDate . '&end_date=' . $endDate,
];

$slow = [];
foreach ($endpoints as $name => $path) {
    [$status, $warmup] = perfRequest('GET', $path, null, $token);
    if ($status !== 200 || ($warmup['code'] ?? -1) !== 0) {
        throw new RuntimeException("Warmup failed for {$name}: " . json_encode($warmup, JSON_UNESCAPED_UNICODE));
    }

    $durations = [];
    for ($index = 0; $index < $iterations; $index++) {
        [$status, $body, $duration] = perfRequest('GET', $path, null, $token);
        if ($status !== 200 || ($body['code'] ?? -1) !== 0) {
            throw new RuntimeException("Performance request failed for {$name}");
        }
        $durations[] = $duration;
    }
    $p50 = percentile($durations, 0.50);
    $p95 = percentile($durations, 0.95);
    $maximum = max($durations);
    printf(
        "%-22s p50=%7.2fms p95=%7.2fms max=%7.2fms\n",
        $name,
        $p50,
        $p95,
        $maximum
    );
    if ($p95 > $p95LimitMs) {
        $slow[] = sprintf('%s (%0.2fms > %dms)', $name, $p95, $p95LimitMs);
    }
}
if ($slow !== []) {
    throw new RuntimeException('P95 threshold exceeded: ' . implode(', ', $slow));
}

$multi = curl_multi_init();
$handles = [];
$headers = ['Accept: application/json', 'Authorization: Bearer ' . $token];
for ($index = 0; $index < $concurrency; $index++) {
    $curl = curl_init($base . '/api/user/info');
    curl_setopt_array($curl, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => $headers,
    ]);
    curl_multi_add_handle($multi, $curl);
    $handles[(int) $curl] = $curl;
}

$started = hrtime(true);
$responses = 0;
$errors = [];
do {
    do {
        $multiStatus = curl_multi_exec($multi, $active);
    } while ($multiStatus === CURLM_CALL_MULTI_PERFORM);

    while ($info = curl_multi_info_read($multi)) {
        $handle = $info['handle'];
        $id = (int) $handle;
        $body = json_decode((string) curl_multi_getcontent($handle), true);
        $status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        if (($info['result'] ?? -1) !== CURLE_OK || $status !== 200 || ($body['code'] ?? -1) !== 0) {
            $errors[] = 'request ' . $id . ' failed';
        }
        $responses++;
        curl_multi_remove_handle($multi, $handle);
        curl_close($handle);
        unset($handles[$id]);
    }
    if ($active) {
        curl_multi_select($multi, 1.0);
    }
} while ($active);
curl_multi_close($multi);

$elapsedMs = (hrtime(true) - $started) / 1000000;
printf(
    "Concurrent user/info requests=%d elapsed=%.2fms errors=%d\n",
    $concurrency,
    $elapsedMs,
    count($errors)
);
if ($responses !== $concurrency || $errors !== []) {
    throw new RuntimeException('Concurrency validation failed: ' . implode(', ', $errors));
}
if ($elapsedMs > $concurrencyLimitMs) {
    throw new RuntimeException(sprintf(
        'Concurrency threshold exceeded: %.2fms > %dms',
        $elapsedMs,
        $concurrencyLimitMs
    ));
}

echo "Performance test passed.\n";
