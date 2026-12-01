<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$productId = 0;
$customerId = 0;
$standardId = 0;
$npiId = 0;
$suffix = date('His') . random_int(100, 999);
$npiNo = 'NPI-M11-T-' . $suffix;
$standardNo = 'SIP-M11-T-' . $suffix;

function api11(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok11(bool $condition, string $message): void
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

    $login = api11('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok11(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];
    $adminId = (int) ($login['data']['user']['id'] ?? 0);
    ok11($adminId > 0, 'login exposes administrator id');

    $product = api11('POST', '/api/product/save', [
        'product_code' => 'P-M11-' . $suffix,
        'product_name' => 'M11 NPI 测试产品 ' . $suffix,
        'model' => 'M11',
        'unit' => 'pcs',
        'status' => 1,
    ], $token);
    ok11(($product['code'] ?? -1) === 0, 'create isolated M11 product');
    $productId = (int) $product['data']['id'];

    $customer = api11('POST', '/api/customer/save', [
        'customer_code' => 'C-M11-' . $suffix,
        'customer_name' => 'M11 NPI 测试客户 ' . $suffix,
        'level' => 'A',
        'status' => 1,
    ], $token);
    ok11(($customer['code'] ?? -1) === 0, 'create isolated M11 customer');
    $customerId = (int) $customer['data']['id'];

    $items = api11('GET', '/api/inspectionItem/list?page=1&page_size=1&status=1', null, $token);
    ok11(($items['code'] ?? -1) === 0 && !empty($items['data']['list'][0]['id']), 'seeded inspection item available');
    $itemId = (int) $items['data']['list'][0]['id'];
    $standard = api11('POST', '/api/standard/save', [
        'std_no' => $standardNo,
        'std_name' => 'M11 产品试产 SIP',
        'std_type' => 2,
        'target_id' => $productId,
        'version' => 'V1.0',
        'effective_date' => date('Y-m-d'),
        'owner_id' => $adminId,
        'items' => [[
            'item_id' => $itemId,
            'seq' => 1,
            'lsl' => '0.0000',
            'usl' => '1.0000',
            'target' => '0.5000',
            'unit' => 'pcs',
            'judge_type' => 1,
        ]],
    ], $token);
    ok11(($standard['code'] ?? -1) === 0, 'create draft SIP for NPI');
    $standardId = (int) $standard['data']['id'];

    $missingName = api11('POST', '/api/npi/save', ['project_name' => ''], $token);
    ok11(($missingName['code'] ?? -1) === 422, 'NPI project name required');

    $project = api11('POST', '/api/npi/save', [
        'npi_no' => '',
        'project_name' => 'M11 新产品导入测试 ' . $suffix,
        'product_id' => $productId,
        'customer_id' => $customerId,
        'stage' => 'EV',
        'sample_eval' => '',
        'risk_desc' => '',
        'trial_status' => '',
        'owner_id' => $adminId,
    ], $token);
    ok11(($project['code'] ?? -1) === 0, 'create NPI project');
    $npiId = (int) $project['data']['id'];
    $npiNo = (string) ($project['data']['npi_no'] ?? '');
    ok11(str_starts_with($npiNo, 'NPI'), 'NPI number uses code rule');
    ok11((int) ($project['data']['status'] ?? 0) === 1 && ($project['data']['stage'] ?? '') === 'EV', 'new NPI starts in progress at EV');
    ok11(($project['data']['product_name'] ?? '') === 'M11 NPI 测试产品 ' . $suffix, 'NPI resolves product');
    ok11(($project['data']['customer_name'] ?? '') === 'M11 NPI 测试客户 ' . $suffix, 'NPI resolves customer');
    ok11(($project['data']['next_stage'] ?? '') === 'DV' && !empty($project['data']['can_advance']), 'EV project exposes DV advance action');
    ok11(empty($project['data']['can_complete']), 'new EV project cannot complete');

    $duplicate = api11('POST', '/api/npi/save', [
        'npi_no' => $npiNo,
        'project_name' => '重复 NPI 编号',
        'stage' => 'EV',
    ], $token);
    ok11(($duplicate['code'] ?? -1) === 422, 'duplicate NPI number rejected');

    $invalidStart = api11('POST', '/api/npi/save', [
        'project_name' => '非法起始阶段',
        'stage' => 'PV',
    ], $token);
    ok11(($invalidStart['code'] ?? -1) === 422, 'new NPI must start at EV');

    $edited = api11('POST', '/api/npi/save', [
        'id' => $npiId,
        'project_name' => 'M11 新产品导入测试修订 ' . $suffix,
        'trial_status' => 'EV 样机试装中',
    ], $token);
    ok11(($edited['code'] ?? -1) === 0 && ($edited['data']['trial_status'] ?? '') === 'EV 样机试装中', 'NPI project details can be edited');

    $skipStage = api11('POST', '/api/npi/save', ['id' => $npiId, 'stage' => 'PV'], $token);
    ok11(($skipStage['code'] ?? -1) === 4009, 'NPI stage cannot skip DV');

    $dv = api11('POST', '/api/npi/save', ['id' => $npiId, 'stage' => 'DV'], $token);
    ok11(($dv['code'] ?? -1) === 0 && ($dv['data']['stage'] ?? '') === 'DV', 'NPI advances EV to DV');
    $backward = api11('POST', '/api/npi/save', ['id' => $npiId, 'stage' => 'EV'], $token);
    ok11(($backward['code'] ?? -1) === 4009, 'NPI stage cannot move backward');
    $pv = api11('POST', '/api/npi/save', ['id' => $npiId, 'stage' => 'PV'], $token);
    ok11(($pv['code'] ?? -1) === 0 && ($pv['data']['stage'] ?? '') === 'PV', 'NPI advances DV to PV');
    $mp = api11('POST', '/api/npi/save', ['id' => $npiId, 'stage' => 'MP'], $token);
    ok11(($mp['code'] ?? -1) === 0 && ($mp['data']['stage'] ?? '') === 'MP', 'NPI advances PV to MP');
    ok11(empty($mp['data']['next_stage']) && empty($mp['data']['can_advance']), 'MP is the final NPI stage');

    $missingCompletion = api11('POST', '/api/npi/save', ['id' => $npiId, 'status' => 2], $token);
    ok11(($missingCompletion['code'] ?? -1) === 4009, 'NPI completion requires sample, risk and trial data');

    $filled = api11('POST', '/api/npi/save', [
        'id' => $npiId,
        'sample_eval' => '三轮样品尺寸、功能与可靠性均满足试产准入要求。',
        'risk_desc' => '关键尺寸 CPK 不足，量产前需完成模具修正并复核。',
        'trial_status' => 'PV 试产 500 件完成，待 SIP 生效后转量产。',
        'sip_id' => $standardId,
    ], $token);
    ok11(($filled['code'] ?? -1) === 0, 'complete NPI substantive fields');
    ok11(in_array('EFFECTIVE_SIP', $filled['data']['completion_missing'] ?? [], true), 'draft SIP blocks NPI completion');
    ok11(($filled['data']['sip_no'] ?? '') === $standardNo, 'NPI resolves linked SIP');

    $draftCompletion = api11('POST', '/api/npi/save', ['id' => $npiId, 'status' => 2], $token);
    ok11(($draftCompletion['code'] ?? -1) === 4009, 'NPI cannot complete with draft SIP');

    $publish = api11('POST', '/api/standard/publish', ['id' => $standardId, 'status' => 2], $token);
    ok11(($publish['code'] ?? -1) === 0, 'publish NPI product SIP');

    $beforeComplete = api11('GET', '/api/npi/list?page=1&page_size=10&keyword=' . urlencode($npiNo), null, $token);
    $beforeRow = $beforeComplete['data']['list'][0] ?? [];
    ok11(!empty($beforeRow['can_complete']) && ($beforeRow['next_action'] ?? '') === 'COMPLETE', 'effective SIP enables NPI completion');

    $completed = api11('POST', '/api/npi/save', ['id' => $npiId, 'status' => 2], $token);
    ok11(($completed['code'] ?? -1) === 0 && (int) ($completed['data']['status'] ?? 0) === 2, 'complete NPI project');
    ok11(($completed['data']['status_name'] ?? '') === '已完成' && ($completed['data']['next_action'] ?? '') === 'CLOSED', 'completed NPI is terminal');
    ok11((int) ($completed['data']['stage_progress'] ?? 0) === 100, 'completed NPI reports full stage progress');

    $completedEdit = api11('POST', '/api/npi/save', ['id' => $npiId, 'project_name' => '不能修改'], $token);
    ok11(($completedEdit['code'] ?? -1) === 4009, 'completed NPI cannot be edited');

    $filtered = api11('GET', '/api/npi/list?page=1&page_size=10&stage=MP&status=2&keyword=' . urlencode($npiNo), null, $token);
    ok11(($filtered['code'] ?? -1) === 0 && (int) ($filtered['data']['total'] ?? 0) === 1, 'NPI list filters completed MP project');
    ok11((int) ($filtered['data']['list'][0]['stage_index'] ?? 0) === 4, 'NPI list exposes stage index');
    ok11(empty($filtered['data']['list'][0]['completion_missing']), 'completed NPI has no missing completion data');

    $invalidFilter = api11('GET', '/api/npi/list?page=1&page_size=10&stage=XX', null, $token);
    ok11(($invalidFilter['code'] ?? -1) === 422, 'NPI list rejects unknown stage filter');

    fwrite(STDOUT, 'M11 NPI workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
} finally {
    if (isset($pdo)) {
        $now = date('Y-m-d H:i:s');
        if ($npiId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'npi_project SET status=2,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $npiId]);
        }
        if ($standardId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'standard_item SET status=0,deleted_at=?,updated_at=? WHERE standard_id=?')
                ->execute([$now, $now, $standardId]);
            $pdo->prepare('UPDATE ' . $prefix . 'inspection_standard SET status=3,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $standardId]);
        }
        if ($productId > 0 && $token !== '') {
            api11('POST', '/api/product/delete', ['id' => $productId], $token);
        }
        if ($customerId > 0 && $token !== '') {
            api11('POST', '/api/customer/delete', ['id' => $customerId], $token);
        }
    }
}
