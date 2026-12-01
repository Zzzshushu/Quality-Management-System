<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$supplierId = 0;
$materialId = 0;
$sipIds = [];
$lotIds = [];
$orderIds = [];
$suffix = date('His') . random_int(100, 999);

function api4(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok4(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    fwrite(STDOUT, 'PASS ' . $message . PHP_EOL);
}

try {
    $login = api4('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok4(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];

    $supplier = api4('POST', '/api/supplier/save', [
        'supplier_code' => 'SUP-M04-' . $suffix,
        'supplier_name' => 'IQC Supplier ' . $suffix,
        'status' => 1,
    ], $token);
    ok4(($supplier['code'] ?? -1) === 0, 'create IQC supplier');
    $supplierId = (int) $supplier['data']['id'];

    $material = api4('POST', '/api/material/save', [
        'material_code' => 'MAT-M04-' . $suffix,
        'material_name' => 'IQC Material ' . $suffix,
        'unit' => 'pcs',
        'supplier_id' => $supplierId,
        'status' => 1,
    ], $token);
    ok4(($material['code'] ?? -1) === 0, 'create IQC material');
    $materialId = (int) $material['data']['id'];

    $itemResult = api4('GET', '/api/inspectionItem/list?page=1&page_size=100&status=1', null, $token);
    $planResult = api4('GET', '/api/samplingPlan/list?page=1&page_size=100&status=1', null, $token);
    $items = $itemResult['data']['list'] ?? [];
    $plan = null;
    foreach (($planResult['data']['list'] ?? []) as $candidate) {
        if ((int) $candidate['lot_min'] <= 100 && (int) $candidate['lot_max'] >= 100) {
            $plan = $candidate;
            break;
        }
    }
    ok4(count($items) >= 2 && $plan !== null, 'seeded inspection items and sampling plan available');
    $planId = (int) $plan['id'];

    $sip = api4('POST', '/api/standard/save', [
        'std_no' => 'SIP-M04-' . $suffix,
        'std_name' => 'IQC SIP ' . $suffix,
        'std_type' => 1,
        'target_id' => $materialId,
        'version' => 'V1.0',
        'items' => [
            ['item_id' => (int) $items[0]['id'], 'seq' => 1, 'sample_plan_id' => $planId, 'judge_type' => 1,
             'lsl' => '9.5000', 'usl' => '10.5000', 'target' => '10.0000'],
            ['item_id' => (int) $items[1]['id'], 'seq' => 2, 'sample_plan_id' => $planId, 'judge_type' => 2],
        ],
    ], $token);
    ok4(($sip['code'] ?? -1) === 0, 'save IQC SIP');
    $sipIds[] = (int) $sip['data']['id'];
    $publish = api4('POST', '/api/standard/publish', ['id' => $sipIds[0], 'status' => 2], $token);
    ok4(($publish['code'] ?? -1) === 0 && (int) $publish['data']['status'] === 2, 'publish IQC SIP');

    $lot = api4('POST', '/api/iqc/lot/save', [
        'lot_no' => 'LOT-M04-' . $suffix . '-A',
        'supplier_id' => $supplierId,
        'material_id' => $materialId,
        'po_no' => 'PO-M04-' . $suffix,
        'qty' => '100.0000',
        'arrival_date' => date('Y-m-d'),
        'warehouse' => 'IQC-WH',
    ], $token);
    ok4(($lot['code'] ?? -1) === 0 && (int) $lot['data']['lot_status'] === 1, 'register pending incoming lot');
    $lotIds[] = (int) $lot['data']['id'];

    $duplicateLot = api4('POST', '/api/iqc/lot/save', [
        'lot_no' => 'LOT-M04-' . $suffix . '-A',
        'supplier_id' => $supplierId,
        'material_id' => $materialId,
        'qty' => '100',
    ], $token);
    ok4(($duplicateLot['code'] ?? -1) === 422, 'duplicate lot number rejected');

    $order = api4('POST', '/api/iqc/order/save', [
        'lot_id' => $lotIds[0],
        'inspect_date' => date('Y-m-d'),
    ], $token);
    ok4(($order['code'] ?? -1) === 0, 'create IQC order from effective SIP');
    $orderIds[] = (int) $order['data']['id'];
    ok4((int) $order['data']['status'] === 1 && count($order['data']['results'] ?? []) === 2, 'order contains SIP result rows');
    ok4(bccomp((string) $order['data']['sample_qty'], (string) $plan['sample_size'], 4) === 0, 'sampling plan sample quantity applied');

    $passJudge = api4('POST', '/api/iqc/order/judge', [
        'order_id' => $orderIds[0],
        'results' => [
            ['standard_item_id' => (int) $order['data']['results'][0]['standard_item_id'], 'measured_value' => '10.0000',
             'qty_inspected' => (string) $plan['sample_size'], 'qty_defect' => '0'],
            ['standard_item_id' => (int) $order['data']['results'][1]['standard_item_id'],
             'qty_inspected' => (string) $plan['sample_size'], 'qty_defect' => '0'],
        ],
        'remark' => 'IQC pass',
    ], $token);
    ok4(($passJudge['code'] ?? -1) === 0 && (int) $passJudge['data']['result'] === 1, 'passing results auto-judge to accepted');
    ok4((int) $passJudge['data']['status'] === 3 && empty($passJudge['data']['ncr_no']), 'passing order completes without NCR');
    $passLot = api4('GET', '/api/iqc/lot/list?page=1&page_size=10&id=' . $lotIds[0], null, $token);
    ok4((int) ($passLot['data']['list'][0]['lot_status'] ?? 0) === 3, 'accepted lot released');

    $failLot = api4('POST', '/api/iqc/lot/save', [
        'lot_no' => 'LOT-M04-' . $suffix . '-B',
        'supplier_id' => $supplierId,
        'material_id' => $materialId,
        'qty' => '100.0000',
        'arrival_date' => date('Y-m-d'),
    ], $token);
    ok4(($failLot['code'] ?? -1) === 0, 'register second incoming lot');
    $lotIds[] = (int) $failLot['data']['id'];
    $failOrder = api4('POST', '/api/iqc/order/save', ['lot_id' => $lotIds[1]], $token);
    ok4(($failOrder['code'] ?? -1) === 0, 'create second IQC order');
    $orderIds[] = (int) $failOrder['data']['id'];

    $failedJudge = api4('POST', '/api/iqc/order/judge', [
        'order_id' => $orderIds[1],
        'results' => [
            ['standard_item_id' => (int) $failOrder['data']['results'][0]['standard_item_id'], 'measured_value' => '11.1000',
             'qty_inspected' => (string) $plan['sample_size'], 'qty_defect' => '1', 'remark' => '超上限'],
            ['standard_item_id' => (int) $failOrder['data']['results'][1]['standard_item_id'],
             'qty_inspected' => (string) $plan['sample_size'], 'qty_defect' => (string) $plan['re']],
        ],
        'remark' => 'IQC fail',
    ], $token);
    ok4(($failedJudge['code'] ?? -1) === 0 && (int) $failedJudge['data']['result'] === 2, 'server recomputes failed order result');
    ok4(!empty($failedJudge['data']['ncr_no']), 'failed judge automatically creates NCR');
    ok4(count($failedJudge['data']['defects'] ?? []) === 2, 'failed items create defect records');
    $failLotList = api4('GET', '/api/iqc/lot/list?page=1&page_size=10&id=' . $lotIds[1], null, $token);
    ok4((int) ($failLotList['data']['list'][0]['lot_status'] ?? 0) === 4, 'failed lot isolated');

    $ncrNo = (string) $failedJudge['data']['ncr_no'];
    $ncrAgain = api4('POST', '/api/iqc/ncr/create', ['order_id' => $orderIds[1]], $token);
    ok4(($ncrAgain['code'] ?? -1) === 0 && (string) ($ncrAgain['data']['ncr_no'] ?? '') === $ncrNo, 'NCR transfer is idempotent');

    fwrite(STDOUT, 'M04 IQC workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
} finally {
    $env = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
    $pdo = new PDO(
        'mysql:host=' . $env['DB_HOST'] . ';port=' . $env['DB_PORT'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4',
        $env['DB_USER'],
        $env['DB_PASSWORD'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $prefix = $env['DB_PREFIX'];
    $now = date('Y-m-d H:i:s');
    if ($orderIds !== []) {
        $marks = implode(',', array_fill(0, count($orderIds), '?'));
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_result SET deleted_at=? WHERE order_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
        $pdo->prepare('UPDATE ' . $prefix . 'defect_record SET status=0,deleted_at=? WHERE order_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
        $pdo->prepare('UPDATE ' . $prefix . 'nonconformance SET status=4,deleted_at=? WHERE order_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_order SET status=4,deleted_at=? WHERE id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
    }
    if ($lotIds !== []) {
        $marks = implode(',', array_fill(0, count($lotIds), '?'));
        $pdo->prepare('UPDATE ' . $prefix . 'incoming_lot SET deleted_at=? WHERE id IN (' . $marks . ')')
            ->execute(array_merge([$now], $lotIds));
    }
    if ($sipIds !== []) {
        $marks = implode(',', array_fill(0, count($sipIds), '?'));
        $pdo->prepare('UPDATE ' . $prefix . 'standard_item SET status=0,deleted_at=? WHERE standard_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $sipIds));
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_standard SET status=3,deleted_at=? WHERE id IN (' . $marks . ')')
            ->execute(array_merge([$now], $sipIds));
    }
    if ($materialId > 0 && $token !== '') {
        api4('POST', '/api/material/delete', ['id' => $materialId], $token);
    }
    if ($supplierId > 0 && $token !== '') {
        api4('POST', '/api/supplier/delete', ['id' => $supplierId], $token);
    }
}
