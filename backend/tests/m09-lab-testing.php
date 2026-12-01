<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$productId = 0;
$sampleId = 0;
$taskId = 0;
$equipmentId = 0;
$suffix = date('His') . random_int(100, 999);
$equipCode = 'EQ-M09-T-' . $suffix;

function api9(string $method, string $path, ?array $body = null, ?string $token = null): array
{
    global $base;
    $headers = ['Accept: application/json'];
    $curl = curl_init($base . $path);
    curl_setopt_array($curl, [
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
    ]);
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

function ok9(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    fwrite(STDOUT, 'PASS ' . $message . PHP_EOL);
}

try {
    $env = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
    $pdo = new PDO(
        'mysql:host=' . $env['DB_HOST'] . ';port=' . $env['DB_PORT'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4',
        $env['DB_USER'],
        $env['DB_PASSWORD'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $prefix = $env['DB_PREFIX'];

    $login = api9('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok9(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];
    $adminId = (int) ($login['data']['user']['id'] ?? 0);
    ok9($adminId > 0, 'login exposes administrator id');

    $product = api9('POST', '/api/product/save', [
        'product_code' => 'P-M09-' . $suffix,
        'product_name' => 'M09 实验室测试产品 ' . $suffix,
        'model' => 'M09',
        'unit' => 'pcs',
        'status' => 1,
    ], $token);
    ok9(($product['code'] ?? -1) === 0, 'create isolated M09 product');
    $productId = (int) $product['data']['id'];

    $now = date('Y-m-d H:i:s');
    $today = date('Y-m-d');
    $samplePayload = [
        'sample_name' => 'M09 可靠性样品 ' . $suffix,
        'product_id' => $productId,
        'sample_type' => 1,
        'received_date' => $today,
        'qty' => '5.0000',
        'remark' => 'M09 integration test',
    ];
    $sample = api9('POST', '/api/lab/sample/create', $samplePayload, $token);
    $sampleId = (int) ($sample['data']['id'] ?? 0);
    $sampleNo = (string) ($sample['data']['sample_no'] ?? '');
    ok9(($sample['code'] ?? -1) === 0 && $sampleId > 0
        && $sampleNo !== '' && (int) ($sample['data']['status'] ?? 0) === 1, 'register and number sample in pending inspection');
    $samplePayload['sample_no'] = $sampleNo;
    $duplicateSample = api9('POST', '/api/lab/sample/create', $samplePayload, $token);
    ok9(($duplicateSample['code'] ?? -1) === 422, 'sample registration rejects a duplicate number');

    $taskPayload = [
        'sample_id' => $sampleId,
        'test_type' => '可靠性',
        'standard_ref' => 'GB/T 2423',
        'test_condition' => '高温高湿',
        'plan_start' => $today,
        'plan_end' => date('Y-m-d', strtotime('+2 days')),
    ];
    $task = api9('POST', '/api/lab/task/create', $taskPayload, $token);
    $taskId = (int) ($task['data']['id'] ?? 0);
    $taskNo = (string) ($task['data']['task_no'] ?? '');
    ok9(($task['code'] ?? -1) === 0 && $taskId > 0 && $taskNo !== ''
        && ($task['data']['sample_no'] ?? '') === $sampleNo, 'create and number task for the registered sample');
    $taskPayload['task_no'] = $taskNo;
    $duplicateTask = api9('POST', '/api/lab/task/create', $taskPayload, $token);
    ok9(($duplicateTask['code'] ?? -1) === 422, 'task creation rejects a duplicate number');

    $pdo->prepare(
        'INSERT INTO ' . $prefix . 'equipment '
        . '(equip_code,equip_name,model,location,calibrate_cycle,last_calibrate_date,next_calibrate_date,status,owner_id,created_by,updated_by,created_at,updated_at) '
        . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $equipCode, 'M09 卡尺 ' . $suffix, '0-150mm', '实验室 A 区', 60,
        date('Y-m-d', strtotime('-61 days')), date('Y-m-d', strtotime('-1 day')),
        2, $adminId, $adminId, $adminId, $now, $now,
    ]);
    $equipmentId = (int) $pdo->lastInsertId();

    $sampleList = api9('GET', '/api/lab/sample/list?page=1&page_size=10&keyword=' . urlencode($sampleNo), null, $token);
    ok9(($sampleList['code'] ?? -1) === 0 && (int) ($sampleList['data']['total'] ?? 0) === 1, 'sample list finds isolated sample');
    $sampleRow = $sampleList['data']['list'][0] ?? [];
    ok9((int) ($sampleRow['status'] ?? 0) === 2 && ($sampleRow['status_name'] ?? '') === '测试中', 'first task moves the sample to testing');
    ok9(($sampleRow['product_name'] ?? '') === 'M09 实验室测试产品 ' . $suffix, 'sample list resolves product');
    ok9(empty($sampleRow['can_admit']), 'sample in testing cannot be admitted');

    $taskList = api9('GET', '/api/lab/task/list?page=1&page_size=10&keyword=' . urlencode($taskNo), null, $token);
    ok9(($taskList['code'] ?? -1) === 0 && (int) ($taskList['data']['total'] ?? 0) === 1, 'task list finds isolated task');
    $taskRow = $taskList['data']['list'][0] ?? [];
    ok9(($taskRow['sample_no'] ?? '') === $sampleNo && !empty($taskRow['can_finish']), 'task resolves sample and exposes finish action');
    ok9((int) ($taskRow['result_total'] ?? -1) === 0, 'new task has no results');

    $earlyAdmit = api9('POST', '/api/lab/sample/admit', ['id' => $sampleId], $token);
    ok9(($earlyAdmit['code'] ?? -1) === 4009, 'sample cannot be admitted before test completion');

    $missingResults = api9('POST', '/api/lab/task/finish', [
        'id' => $taskId,
        'conclusion' => '缺少结果测试',
        'results' => [],
    ], $token);
    ok9(($missingResults['code'] ?? -1) === 422, 'task finish requires at least one result');

    $finished = api9('POST', '/api/lab/task/finish', [
        'id' => $taskId,
        'conclusion' => '可靠性测试通过，样品可进入承认',
        'results' => [
            [
                'item_name' => '外观检查',
                'method' => '目视',
                'measured' => '无异常',
                'requirement' => '无裂纹、无变形',
                'judge' => 1,
            ],
            [
                'item_name' => '高温存储',
                'method' => 'GB/T 2423.2',
                'measured' => '48h',
                'requirement' => '48h 后功能正常',
                'judge' => 2,
                'remark' => '复测前记录一条模拟不合格',
            ],
        ],
    ], $token);
    ok9(($finished['code'] ?? -1) === 0, 'finish task with test results');
    ok9((int) ($finished['data']['status'] ?? 0) === 3, 'finished task moves to completed');
    ok9((int) ($finished['data']['result_total'] ?? 0) === 2 && (int) ($finished['data']['result_failed'] ?? 0) === 1, 'task response summarizes pass and fail results');
    ok9(empty($finished['data']['can_finish']), 'finished task exposes no repeat finish action');

    $duplicateFinish = api9('POST', '/api/lab/task/finish', [
        'id' => $taskId,
        'conclusion' => '重复提交',
        'results' => [[
            'item_name' => '重复项',
            'judge' => 1,
        ]],
    ], $token);
    ok9(($duplicateFinish['code'] ?? -1) === 4009, 'finished task rejects repeated completion');

    $completedSample = api9('GET', '/api/lab/sample/list?page=1&page_size=10&keyword=' . urlencode($sampleNo), null, $token);
    $completedRow = $completedSample['data']['list'][0] ?? [];
    ok9((int) ($completedRow['status'] ?? 0) === 3 && !empty($completedRow['can_admit']), 'all tasks completed moves sample to completable admission state');

    $admitted = api9('POST', '/api/lab/sample/admit', [
        'id' => $sampleId,
        'remark' => '承认结论：允许进入量产',
    ], $token);
    ok9(($admitted['code'] ?? -1) === 0, 'admit completed admission sample');
    ok9((int) ($admitted['data']['status'] ?? 0) === 4, 'admitted sample moves to admitted state');
    ok9(empty($admitted['data']['can_admit']), 'admitted sample exposes no repeat admit action');

    $duplicateAdmit = api9('POST', '/api/lab/sample/admit', ['id' => $sampleId], $token);
    ok9(($duplicateAdmit['code'] ?? -1) === 4009, 'admitted sample rejects repeated admission');

    $equipmentList = api9('GET', '/api/equipment/list?page=1&page_size=10&keyword=' . urlencode($equipCode), null, $token);
    ok9(($equipmentList['code'] ?? -1) === 0 && (int) ($equipmentList['data']['total'] ?? 0) === 1, 'equipment list finds isolated gauge');
    $equipmentRow = $equipmentList['data']['list'][0] ?? [];
    ok9(($equipmentRow['due_status'] ?? '') === 'OVERDUE' && (int) ($equipmentRow['days_remaining'] ?? 0) < 0, 'equipment list reports overdue calibration');
    ok9(!empty($equipmentRow['can_calibrate']), 'due equipment exposes calibration action');

    $calibrated = api9('POST', '/api/equipment/calibrate', [
        'id' => $equipmentId,
        'calibrate_date' => $today,
        'calibrate_cycle' => 60,
    ], $token);
    ok9(($calibrated['code'] ?? -1) === 0, 'register equipment calibration');
    ok9(($calibrated['data']['last_calibrate_date'] ?? '') === $today, 'calibration records last date');
    ok9((int) ($calibrated['data']['calibrate_cycle'] ?? 0) === 60, 'calibration updates cycle');
    ok9((int) ($calibrated['data']['days_remaining'] ?? 0) === 60, 'calibration recalculates remaining days');
    ok9((int) ($calibrated['data']['status'] ?? 0) === 1 && ($calibrated['data']['due_status'] ?? '') === 'NORMAL', 'calibration restores normal equipment status');

    $filteredEquipment = api9('GET', '/api/equipment/list?page=1&page_size=10&status=1&date_from=' . urlencode($today) . '&keyword=' . urlencode($equipCode), null, $token);
    ok9(($filteredEquipment['code'] ?? -1) === 0 && (int) ($filteredEquipment['data']['total'] ?? 0) === 1, 'equipment list filters calibrated normal gauge');

    fwrite(STDOUT, 'M09 laboratory testing workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
} finally {
    if (isset($pdo)) {
        $now = date('Y-m-d H:i:s');
        if ($taskId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'test_result SET deleted_at=?,updated_at=? WHERE task_id=?')
                ->execute([$now, $now, $taskId]);
            $pdo->prepare('UPDATE ' . $prefix . 'test_task SET status=3,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $taskId]);
        }
        if ($sampleId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'lab_sample SET status=4,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $sampleId]);
        }
        if ($equipmentId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'equipment SET status=3,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $equipmentId]);
        }
        if ($productId > 0 && $token !== '') {
            api9('POST', '/api/product/delete', ['id' => $productId], $token);
        }
    }
}
