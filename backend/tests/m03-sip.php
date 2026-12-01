<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$materialId = 0;
$standardIds = [];
$suffix = (string) time();

function api3(string $method, string $path, ?array $body = null, ?string $token = null): array
{
    global $base;
    $headers = ['Accept: application/json'];
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [CURLOPT_CUSTOMREQUEST => $method, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/json';
        curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_UNICODE));
    }
    curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
    $raw = curl_exec($curl);
    $error = curl_error($curl);
    curl_close($curl);
    if ($raw === false || $error !== '') {
        throw new RuntimeException($error ?: 'HTTP failed');
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        throw new RuntimeException('Invalid JSON: ' . $raw);
    }
    return $decoded;
}

function ok3(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    fwrite(STDOUT, 'PASS ' . $message . PHP_EOL);
}

try {
    $login = api3('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok3(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];
    $itemResult = api3('GET', '/api/inspectionItem/list?page=1&page_size=100&status=1', null, $token);
    $planResult = api3('GET', '/api/samplingPlan/list?page=1&page_size=100&status=1', null, $token);
    ok3(($itemResult['code'] ?? -1) === 0 && count($itemResult['data']['list']) >= 2, 'seeded inspection items available');
    ok3(($planResult['code'] ?? -1) === 0 && count($planResult['data']['list']) >= 1, 'seeded sampling plans available');
    $items = $itemResult['data']['list'];
    $planId = (int) $planResult['data']['list'][0]['id'];

    $material = api3('POST', '/api/material/save', [
        'material_code' => 'M03-' . $suffix,
        'material_name' => 'SIP Test Material ' . $suffix,
        'unit' => 'pcs',
        'status' => 1,
    ], $token);
    ok3(($material['code'] ?? -1) === 0, 'create SIP target material');
    $materialId = (int) $material['data']['id'];

    $itemPayload = [
        ['item_id' => (int) $items[0]['id'], 'seq' => 1, 'sample_plan_id' => $planId, 'judge_type' => 1,
         'lsl' => '9.5000', 'usl' => '10.5000', 'target' => '10.0000'],
        ['item_id' => (int) $items[1]['id'], 'seq' => 2, 'sample_plan_id' => $planId, 'judge_type' => 2],
    ];
    $stdNoV1 = 'SIP-M03-' . $suffix . '-V1';
    $stdNoV2 = 'SIP-M03-' . $suffix . '-V2';

    $saveV1 = api3('POST', '/api/standard/save', [
        'std_no' => $stdNoV1, 'std_name' => 'Incoming SIP V1', 'std_type' => 1,
        'target_id' => $materialId, 'version' => 'V1.0', 'effective_date' => date('Y-m-d'),
        'remark' => 'M03 integration test', 'items' => $itemPayload,
    ], $token);
    ok3(($saveV1['code'] ?? -1) === 0, 'save draft SIP with details');
    $standardIds[] = (int) $saveV1['data']['id'];
    ok3(count($saveV1['data']['items'] ?? []) === 2, 'SIP detail contains two items');
    ok3(($saveV1['data']['target_name'] ?? '') !== '', 'SIP target name resolved');

    $detail = api3('GET', '/api/standard/detail?id=' . $standardIds[0], null, $token);
    ok3(($detail['data']['items'][0]['item_code'] ?? '') !== '', 'inspection item name resolved');
    ok3(($detail['data']['items'][0]['sample_plan_code'] ?? '') !== '', 'sampling plan resolved');
    $list = api3('GET', '/api/standard/list?page=1&page_size=20&keyword=' . urlencode($stdNoV1), null, $token);
    ok3(($list['code'] ?? -1) === 0 && (int) $list['data']['total'] === 1, 'SIP keyword filter');

    $duplicate = api3('POST', '/api/standard/save', [
        'std_no' => $stdNoV1, 'std_name' => 'Duplicate SIP', 'std_type' => 1,
        'target_id' => $materialId, 'version' => 'V9.9', 'items' => $itemPayload,
    ], $token);
    ok3(($duplicate['code'] ?? -1) === 422, 'duplicate SIP number rejected');

    $badLimits = $itemPayload;
    $badLimits[0]['lsl'] = '10.8000';
    $badLimits[0]['usl'] = '10.2000';
    $invalid = api3('POST', '/api/standard/save', [
        'std_no' => $stdNoV1 . '-BAD', 'std_name' => 'Invalid Limits', 'std_type' => 1,
        'target_id' => $materialId, 'version' => 'V0.1', 'items' => $badLimits,
    ], $token);
    ok3(($invalid['code'] ?? -1) === 422, 'invalid LSL/USL rejected');

    $publishV1 = api3('POST', '/api/standard/publish', ['id' => $standardIds[0], 'status' => 2], $token);
    ok3(($publishV1['code'] ?? -1) === 0 && (int) $publishV1['data']['status'] === 2, 'publish SIP V1');

    $editPublished = api3('POST', '/api/standard/save', [
        'id' => $standardIds[0], 'std_no' => $stdNoV1, 'std_name' => 'Edited after publish', 'std_type' => 1,
        'target_id' => $materialId, 'version' => 'V1.0', 'items' => $itemPayload,
    ], $token);
    ok3(($editPublished['code'] ?? -1) === 4009, 'published SIP cannot be edited');

    $saveV2 = api3('POST', '/api/standard/save', [
        'std_no' => $stdNoV2, 'std_name' => 'Incoming SIP V2', 'std_type' => 1,
        'target_id' => $materialId, 'version' => 'V2.0', 'items' => $itemPayload,
    ], $token);
    ok3(($saveV2['code'] ?? -1) === 0, 'save SIP V2');
    $standardIds[] = (int) $saveV2['data']['id'];
    $publishV2 = api3('POST', '/api/standard/publish', ['id' => $standardIds[1], 'status' => 2], $token);
    ok3(($publishV2['code'] ?? -1) === 0 && (int) $publishV2['data']['status'] === 2, 'publish SIP V2');
    $oldDetail = api3('GET', '/api/standard/detail?id=' . $standardIds[0], null, $token);
    ok3(($oldDetail['code'] ?? -1) === 0 && (int) $oldDetail['data']['status'] === 3, 'publishing V2 obsoletes V1');

    $obsoleteV2 = api3('POST', '/api/standard/publish', ['id' => $standardIds[1], 'status' => 3], $token);
    ok3(($obsoleteV2['code'] ?? -1) === 0 && (int) $obsoleteV2['data']['status'] === 3, 'obsolete effective SIP');
    fwrite(STDOUT, 'M03 SIP workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
} finally {
    if ($standardIds !== []) {
        $env = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
        $pdo = new PDO(
            'mysql:host=' . $env['DB_HOST'] . ';port=' . $env['DB_PORT'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4',
            $env['DB_USER'],
            $env['DB_PASSWORD'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
        );
        $prefix = $env['DB_PREFIX'];
        $marks = implode(',', array_fill(0, count($standardIds), '?'));
        $now = date('Y-m-d H:i:s');
        $pdo->prepare('UPDATE ' . $prefix . 'standard_item SET status=0,deleted_at=? WHERE standard_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $standardIds));
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_standard SET status=3,deleted_at=? WHERE id IN (' . $marks . ')')
            ->execute(array_merge([$now], $standardIds));
    }
    if ($materialId > 0 && $token !== '') {
        api3('POST', '/api/material/delete', ['id' => $materialId], $token);
    }
}
