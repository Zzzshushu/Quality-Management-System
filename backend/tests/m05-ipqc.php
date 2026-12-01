<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$productId = 0;
$processId = 0;
$standardIds = [];
$orderIds = [];
$stopIds = [];
$suffix = date('His') . random_int(100, 999);

function api5(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok5(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    fwrite(STDOUT, 'PASS ' . $message . PHP_EOL);
}

try {
    $login = api5('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok5(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];

    $product = api5('POST', '/api/product/save', [
        'product_code' => 'IPQC-P-' . $suffix,
        'product_name' => 'IPQC Product ' . $suffix,
        'model' => 'M05',
        'unit' => 'pcs',
        'status' => 1,
    ], $token);
    ok5(($product['code'] ?? -1) === 0, 'create IPQC product');
    $productId = (int) $product['data']['id'];

    $process = api5('POST', '/api/process/save', [
        'process_code' => 'IPQC-PR-' . $suffix,
        'process_name' => 'IPQC Process ' . $suffix,
        'workshop' => 'IPQC-LINE-A',
        'seq' => 10,
        'special_flag' => 0,
        'status' => 1,
    ], $token);
    ok5(($process['code'] ?? -1) === 0, 'create IPQC process');
    $processId = (int) $process['data']['id'];

    $itemResult = api5('GET', '/api/inspectionItem/list?page=1&page_size=100&status=1', null, $token);
    $planResult = api5('GET', '/api/samplingPlan/list?page=1&page_size=100&status=1', null, $token);
    $items = $itemResult['data']['list'] ?? [];
    $plan = $planResult['data']['list'][0] ?? null;
    ok5(count($items) >= 2 && $plan !== null, 'seeded inspection items and sampling plan available');

    $itemPayload = [
        ['item_id' => (int) $items[0]['id'], 'seq' => 1, 'sample_plan_id' => (int) $plan['id'], 'judge_type' => 2],
        ['item_id' => (int) $items[1]['id'], 'seq' => 2, 'sample_plan_id' => (int) $plan['id'], 'judge_type' => 1,
         'lsl' => '9.5000', 'usl' => '10.5000', 'target' => '10.0000'],
    ];
    $sip = api5('POST', '/api/standard/save', [
        'std_no' => 'SIP-IPQC-' . $suffix,
        'std_name' => 'IPQC Product SIP ' . $suffix,
        'std_type' => 2,
        'target_id' => $productId,
        'version' => 'V1.0',
        'effective_date' => date('Y-m-d'),
        'items' => $itemPayload,
    ], $token);
    ok5(($sip['code'] ?? -1) === 0, 'save product SIP for IPQC');
    $standardIds[] = (int) $sip['data']['id'];
    $publish = api5('POST', '/api/standard/publish', ['id' => $standardIds[0], 'status' => 2], $token);
    ok5(($publish['code'] ?? -1) === 0, 'publish product SIP for IPQC');

    $workOrderNo = 'WO-IPQC-' . $suffix;
    $taskBase = [
        'work_order_no' => $workOrderNo,
        'product_id' => $productId,
        'process_id' => $processId,
        'workshop' => 'IPQC-LINE-A',
        'order_qty' => '100',
        'inspect_date' => date('Y-m-d'),
    ];
    $faiDraft = api5('POST', '/api/ipqc/firstArticle/save', $taskBase, $token);
    ok5(($faiDraft['code'] ?? -1) === 0, 'generate first-article task by work order and line');
    $faiId = (int) $faiDraft['data']['id'];
    $orderIds[] = $faiId;
    ok5((int) $faiDraft['data']['status'] === 1 && count($faiDraft['data']['results'] ?? []) === 2, 'draft task contains SIP results');
    ok5((string) $faiDraft['data']['work_order_no'] === $workOrderNo, 'new work order number persisted');

    $faiResults = [];
    foreach ($faiDraft['data']['results'] as $index => $row) {
        $faiResults[] = [
            'standard_item_id' => (int) $row['standard_item_id'],
            'measured_value' => $index === 1 ? '10.0000' : null,
            'qty_inspected' => (string) $row['qty_inspected'],
            'qty_defect' => '0',
            'remark' => '',
        ];
    }
    $faiDone = api5('POST', '/api/ipqc/firstArticle/save', $taskBase + ['id' => $faiId, 'results' => $faiResults], $token);
    ok5(
        ($faiDone['code'] ?? -1) === 0 && (int) $faiDone['data']['status'] === 3 && (int) $faiDone['data']['result'] === 1,
        'first-article server-side judgment completes order as accepted'
    );

    $patrol = api5('POST', '/api/ipqc/patrol/save', $taskBase + ['results' => $faiResults], $token);
    ok5(
        ($patrol['code'] ?? -1) === 0 && (int) $patrol['data']['status'] === 3,
        'patrol task saves and judges from effective SIP'
    );
    $orderIds[] = (int) $patrol['data']['id'];

    $list = api5('GET', '/api/ipqc/order/list?page=1&page_size=20&keyword=' . urlencode($workOrderNo), null, $token);
    ok5(($list['code'] ?? -1) === 0 && (int) $list['data']['total'] >= 2, 'IPQC task list supports work-order keyword');

    $start = date('Y-m-d H:i:s', time() - 120);
    $stop = api5('POST', '/api/ipqc/lineStop/save', [
        'workshop' => 'IPQC-LINE-A',
        'product_id' => $productId,
        'process_id' => $processId,
        'reason' => '制程参数异常',
        'start_time' => $start,
    ], $token);
    ok5(($stop['code'] ?? -1) === 0 && (int) $stop['data']['approve_status'] === 1, 'initiate pending line stop');
    $stopId = (int) $stop['data']['id'];
    $stopIds[] = $stopId;

    $earlyResume = api5('POST', '/api/ipqc/lineStop/resume', ['id' => $stopId], $token);
    ok5(($earlyResume['code'] ?? -1) === 4009, 'resume rejected before approval');
    $approved = api5('POST', '/api/ipqc/lineStop/approve', [
        'id' => $stopId,
        'approve_status' => 2,
        'handle_measure' => '调整参数并复检',
    ], $token);
    ok5(($approved['code'] ?? -1) === 0 && (int) $approved['data']['approve_status'] === 2, 'line stop approved');
    $resumeAt = date('Y-m-d H:i:s', strtotime($start) + 120);
    $resumed = api5('POST', '/api/ipqc/lineStop/resume', ['id' => $stopId, 'resume_time' => $resumeAt], $token);
    ok5(($resumed['code'] ?? -1) === 0 && (int) $resumed['data']['status'] === 2, 'approved line stop resumed');
    ok5((int) $resumed['data']['duration_min'] === 2, 'line stop duration calculated in minutes');

    $rejectedStop = api5('POST', '/api/ipqc/lineStop/save', [
        'workshop' => 'IPQC-LINE-A',
        'reason' => '误报停线验证',
        'start_time' => date('Y-m-d H:i:s', time() - 60),
    ], $token);
    ok5(($rejectedStop['code'] ?? -1) === 0, 'create second stop request');
    $rejectedId = (int) $rejectedStop['data']['id'];
    $stopIds[] = $rejectedId;
    $rejected = api5('POST', '/api/ipqc/lineStop/approve', ['id' => $rejectedId, 'approve_status' => 3], $token);
    ok5(($rejected['code'] ?? -1) === 0 && (int) $rejected['data']['approve_status'] === 3
        && (int) $rejected['data']['status'] === 2, 'rejected stop automatically resumes production');

    fwrite(STDOUT, 'M05 IPQC workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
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
    if ($stopIds !== []) {
        $marks = implode(',', array_fill(0, count($stopIds), '?'));
        $pdo->prepare('UPDATE ' . $prefix . 'line_stop SET deleted_at=? WHERE id IN (' . $marks . ')')
            ->execute(array_merge([$now], $stopIds));
    }
    if ($orderIds !== []) {
        $marks = implode(',', array_fill(0, count($orderIds), '?'));
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_result SET deleted_at=? WHERE order_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
        $pdo->prepare('UPDATE ' . $prefix . 'defect_record SET status=0,deleted_at=? WHERE order_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_order SET status=4,deleted_at=? WHERE id IN (' . $marks . ')')
            ->execute(array_merge([$now], $orderIds));
    }
    if ($standardIds !== []) {
        $marks = implode(',', array_fill(0, count($standardIds), '?'));
        $pdo->prepare('UPDATE ' . $prefix . 'standard_item SET status=0,deleted_at=? WHERE standard_id IN (' . $marks . ')')
            ->execute(array_merge([$now], $standardIds));
        $pdo->prepare('UPDATE ' . $prefix . 'inspection_standard SET status=3,deleted_at=? WHERE id IN (' . $marks . ')')
            ->execute(array_merge([$now], $standardIds));
    }
    if ($productId > 0 && $token !== '') {
        api5('POST', '/api/product/delete', ['id' => $productId], $token);
    }
    if ($processId > 0 && $token !== '') {
        api5('POST', '/api/process/delete', ['id' => $processId], $token);
    }
}
