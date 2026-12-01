<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$productId = 0;
$processId = 0;
$standardId = 0;
$orderIds = [];
$suffix = date('His') . random_int(100, 999);

function api6(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok6(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    fwrite(STDOUT, 'PASS ' . $message . PHP_EOL);
}

function resultPayload6(array $results, bool $pass, int $rejectQty): array
{
    $payload = [];
    foreach ($results as $index => $row) {
        $payload[] = [
            'standard_item_id' => (int) $row['standard_item_id'],
            'measured_value' => (int) ($row['judge_type'] ?? 1) === 1 ? ($pass ? '10.0000' : '11.1000') : null,
            'qty_inspected' => (string) $row['qty_inspected'],
            'qty_defect' => (string) ($pass ? 0 : ($index === 0 ? 1 : $rejectQty)),
            'remark' => $pass ? 'M06 pass' : 'M06 fail',
        ];
    }

    return $payload;
}

try {
    $login = api6('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok6(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];

    $product = api6('POST', '/api/product/save', [
        'product_code' => 'FQC-P-' . $suffix,
        'product_name' => 'FQC Product ' . $suffix,
        'model' => 'M06',
        'unit' => 'pcs',
        'status' => 1,
    ], $token);
    ok6(($product['code'] ?? -1) === 0, 'create FQC product');
    $productId = (int) $product['data']['id'];

    $process = api6('POST', '/api/process/save', [
        'process_code' => 'FQC-PR-' . $suffix,
        'process_name' => 'FQC Packaging ' . $suffix,
        'workshop' => 'ASSEMBLY-A',
        'seq' => 20,
        'special_flag' => 0,
        'status' => 1,
    ], $token);
    ok6(($process['code'] ?? -1) === 0, 'create FQC process');
    $processId = (int) $process['data']['id'];

    $itemResult = api6('GET', '/api/inspectionItem/list?page=1&page_size=100&status=1', null, $token);
    $planResult = api6('GET', '/api/samplingPlan/list?page=1&page_size=100&status=1', null, $token);
    $items = $itemResult['data']['list'] ?? [];
    $plan = null;
    foreach (($planResult['data']['list'] ?? []) as $candidate) {
        if ((int) $candidate['lot_min'] <= 100 && ((int) $candidate['lot_max'] === 0 || (int) $candidate['lot_max'] >= 100)) {
            $plan = $candidate;
            break;
        }
    }
    ok6(count($items) >= 2 && $plan !== null, 'seeded inspection items and sampling plan available');
    $planId = (int) $plan['id'];

    $sip = api6('POST', '/api/standard/save', [
        'std_no' => 'SIP-M06-' . $suffix,
        'std_name' => 'FQC/OQC SIP ' . $suffix,
        'std_type' => 2,
        'target_id' => $productId,
        'version' => 'V1.0',
        'items' => [
            ['item_id' => (int) $items[0]['id'], 'seq' => 1, 'sample_plan_id' => $planId, 'judge_type' => 1,
             'lsl' => '9.5000', 'usl' => '10.5000', 'target' => '10.0000'],
            ['item_id' => (int) $items[1]['id'], 'seq' => 2, 'sample_plan_id' => $planId, 'judge_type' => 2],
        ],
    ], $token);
    ok6(($sip['code'] ?? -1) === 0, 'save product SIP for FQC/OQC');
    $standardId = (int) $sip['data']['id'];
    $publish = api6('POST', '/api/standard/publish', ['id' => $standardId, 'status' => 2], $token);
    ok6(($publish['code'] ?? -1) === 0 && (int) $publish['data']['status'] === 2, 'publish FQC/OQC SIP');

    $standardDetail = api6('GET', '/api/standard/detail?id=' . $standardId, null, $token);
    $sipItems = $standardDetail['data']['items'] ?? [];
    ok6(count($sipItems) === 2, 'load published SIP items');
    $sipItems = array_map(static function (array $row): array {
        $sampleSize = (int) ($row['sample_size'] ?? 0);
        return [
            'standard_item_id' => (int) $row['id'],
            'judge_type' => (int) ($row['judge_type'] ?? 1),
            'qty_inspected' => (string) ($sampleSize > 0 && $sampleSize < 100 ? $sampleSize : 100),
        ];
    }, $sipItems);

    $failWorkOrder = 'WO-M06-F-' . $suffix;
    $failPayload = resultPayload6($sipItems, false, (int) $plan['re']);
    $fqcFail = api6('POST', '/api/fqc/order/judge', [
        'work_order_no' => $failWorkOrder,
        'product_id' => $productId,
        'process_id' => $processId,
        'workshop' => 'ASSEMBLY-A',
        'order_qty' => '100.0000',
        'inspect_date' => date('Y-m-d'),
        'results' => $failPayload,
    ], $token);
    ok6(($fqcFail['code'] ?? -1) === 0 && (int) $fqcFail['data']['result'] === 2, 'FQC failing result is calculated by server');
    ok6((int) $fqcFail['data']['status'] === 3 && !empty($fqcFail['data']['ncr_no']), 'failed FQC completes and creates NCR');
    ok6(count($fqcFail['data']['defects'] ?? []) === 2, 'failed FQC records item defects');
    ok6(
        empty($fqcFail['data']['oqc_order_no']) && ($fqcFail['data']['released'] ?? true) === false,
        'failed FQC generates no OQC and cannot release shipment'
    );
    $orderIds[] = (int) $fqcFail['data']['id'];

    $failOqcList = api6('GET', '/api/oqc/shipment/list?page=1&page_size=10&keyword=' . urlencode($failWorkOrder), null, $token);
    ok6(
        ($failOqcList['code'] ?? -1) === 0 && (int) $failOqcList['data']['total'] === 0,
        'failed FQC does not create a releasable OQC task'
    );

    $passWorkOrder = 'WO-M06-P-' . $suffix;
    $fqcPass = api6('POST', '/api/fqc/order/judge', [
        'work_order_no' => $passWorkOrder,
        'product_id' => $productId,
        'process_id' => $processId,
        'workshop' => 'ASSEMBLY-A',
        'order_qty' => '100.0000',
        'inspect_date' => date('Y-m-d'),
        'results' => resultPayload6($sipItems, true, (int) $plan['re']),
    ], $token);
    ok6(($fqcPass['code'] ?? -1) === 0 && (int) $fqcPass['data']['result'] === 1, 'passing FQC completes as accepted');
    ok6(
        !empty($fqcPass['data']['oqc_order_no']) && $fqcPass['data']['next_action'] === 'OQC_PENDING',
        'passing FQC automatically generates pending OQC'
    );
    $orderIds[] = (int) $fqcPass['data']['id'];

    $fqcList = api6('GET', '/api/fqc/order/list?page=1&page_size=10&keyword=' . urlencode($passWorkOrder), null, $token);
    ok6(
        ($fqcList['code'] ?? -1) === 0 && (int) $fqcList['data']['total'] === 1,
        'FQC list filters by work order'
    );
    ok6((bool) ($fqcList['data']['list'][0]['oqc_generated'] ?? false), 'FQC list exposes generated OQC');

    $oqcList = api6('GET', '/api/oqc/shipment/list?page=1&page_size=10&keyword=' . urlencode($passWorkOrder), null, $token);
    $oqc = $oqcList['data']['list'][0] ?? null;
    ok6(
        ($oqcList['code'] ?? -1) === 0 && $oqc !== null && (int) $oqc['status'] === 1,
        'OQC list exposes the pending task generated from FQC'
    );
    ok6(
        (string) $oqc['fqc_order_no'] === (string) $fqcPass['data']['order_no'],
        'OQC keeps traceability to its source FQC'
    );
    $orderIds[] = (int) $oqc['id'];

    $oqcPass = api6('POST', '/api/oqc/shipment/judge', [
        'order_id' => (int) $oqc['id'],
        'results' => resultPayload6($oqc['results'], true, (int) $plan['re']),
    ], $token);
    ok6(
        ($oqcPass['code'] ?? -1) === 0 && (int) $oqcPass['data']['result'] === 1,
        'passing OQC completes as accepted'
    );
    ok6(
        ($oqcPass['data']['released'] ?? false) === true && $oqcPass['data']['next_action'] === 'RELEASED',
        'only passing OQC returns shipment released'
    );

    $duplicateJudge = api6('POST', '/api/oqc/shipment/judge', [
        'order_id' => (int) $oqc['id'],
        'results' => resultPayload6($oqc['results'], true, (int) $plan['re']),
    ], $token);
    ok6(($duplicateJudge['code'] ?? -1) === 4009, 'completed OQC cannot be judged twice');

    $blockedWorkOrder = 'WO-M06-B-' . $suffix;
    $blockedFqc = api6('POST', '/api/fqc/order/judge', [
        'work_order_no' => $blockedWorkOrder,
        'product_id' => $productId,
        'process_id' => $processId,
        'workshop' => 'ASSEMBLY-A',
        'order_qty' => '100.0000',
        'results' => resultPayload6($sipItems, true, (int) $plan['re']),
    ], $token);
    ok6(
        ($blockedFqc['code'] ?? -1) === 0 && (int) $blockedFqc['data']['result'] === 1,
        'create second passing FQC for OQC rejection'
    );
    $orderIds[] = (int) $blockedFqc['data']['id'];

    $blockedList = api6('GET', '/api/oqc/shipment/list?page=1&page_size=10&keyword=' . urlencode($blockedWorkOrder), null, $token);
    $blockedOqc = $blockedList['data']['list'][0] ?? null;
    ok6($blockedOqc !== null, 'second OQC task is generated');
    $orderIds[] = (int) $blockedOqc['id'];

    $oqcFail = api6('POST', '/api/oqc/shipment/judge', [
        'order_id' => (int) $blockedOqc['id'],
        'results' => resultPayload6($blockedOqc['results'], false, (int) $plan['re']),
        'remark' => '出货抽检不合格',
    ], $token);
    ok6(
        ($oqcFail['code'] ?? -1) === 0 && (int) $oqcFail['data']['result'] === 2,
        'failing OQC completes as rejected'
    );
    ok6(
        ($oqcFail['data']['released'] ?? true) === false && !empty($oqcFail['data']['ncr_no']),
        'failing OQC blocks release and creates OQC NCR'
    );
    ok6($oqcFail['data']['next_action'] === 'REWORK_OR_NCR', 'failing OQC reports rework or NCR next action');

    fwrite(STDOUT, 'M06 FQC/OQC workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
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
        $pdo->prepare('UPDATE ' . $prefix . 'nonconformance SET status=4,deleted_at=? WHERE order_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_result SET deleted_at=? WHERE order_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
        $pdo->prepare('UPDATE ' . $prefix . 'defect_record SET status=0,deleted_at=? WHERE order_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_order SET status=4,deleted_at=? WHERE id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
    }
    if ($standardId > 0) {
        $pdo->prepare('UPDATE ' . $prefix . 'standard_item SET status=0,deleted_at=? WHERE standard_id=?')
            ->execute([$now, $standardId]);
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_standard SET status=3,deleted_at=? WHERE id=?')
            ->execute([$now, $standardId]);
    }
    if ($productId > 0 && $token !== '') {
        api6('POST', '/api/product/delete', ['id' => $productId], $token);
    }
    if ($processId > 0 && $token !== '') {
        api6('POST', '/api/process/delete', ['id' => $processId], $token);
    }
}
