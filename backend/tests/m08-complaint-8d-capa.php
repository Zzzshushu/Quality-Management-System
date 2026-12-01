<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$customerId = 0;
$complaintId = 0;
$reportId = 0;
$capaId = 0;
$suffix = date('His') . random_int(100, 999);

function api8(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok8(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    fwrite(STDOUT, 'PASS ' . $message . PHP_EOL);
}

try {
    $testUsername = getenv('QMS_TEST_USERNAME');
    $testPassword = getenv('QMS_TEST_PASSWORD');
    if ($testUsername === false || $testUsername === '' || $testPassword === false || $testPassword === '') {
        throw new RuntimeException('Set QMS_TEST_USERNAME and QMS_TEST_PASSWORD to an authorized QMS application test account.');
    }

    $env = parse_ini_file(__DIR__ . '/../.env', false, INI_SCANNER_RAW);
    $pdo = new PDO(
        'mysql:host=' . $env['DB_HOST'] . ';port=' . $env['DB_PORT'] . ';dbname=' . $env['DB_NAME'] . ';charset=utf8mb4',
        $env['DB_USER'],
        $env['DB_PASSWORD'],
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
    $prefix = $env['DB_PREFIX'];

    $login = api8('POST', '/api/login', ['username' => $testUsername, 'password' => $testPassword]);
    ok8(($login['code'] ?? -1) === 0, 'test account login');
    $token = $login['data']['token'];
    $adminId = (int) ($login['data']['user']['id'] ?? 0);
    ok8($adminId > 0, 'login exposes administrator id');

    $customer = api8('POST', '/api/customer/save', [
        'customer_code' => 'C-M08-' . $suffix,
        'customer_name' => 'M08 客诉测试客户 ' . $suffix,
        'level' => 'A',
        'status' => 1,
    ], $token);
    ok8(($customer['code'] ?? -1) === 0, 'create isolated M08 customer');
    $customerId = (int) $customer['data']['id'];

    $complaint = api8('POST', '/api/complaint/save', [
        'customer_id' => $customerId,
        'complaint_date' => date('Y-m-d'),
        'level' => 2,
        'source' => '测试门户',
        'description' => 'M08 自动 8D 闭环测试 ' . $suffix,
        'qty_affected' => '12.5000',
        'need_8d' => true,
        'handler_id' => $adminId,
        'remark' => '仅供内部跟进 ' . $suffix,
    ], $token);
    ok8(($complaint['code'] ?? -1) === 0, 'register complaint requiring 8D');
    $complaintId = (int) $complaint['data']['id'];
    $complaintNo = (string) ($complaint['data']['complaint_no'] ?? '');
    $reportId = (int) ($complaint['data']['report_id'] ?? 0);
    $reportNo = (string) ($complaint['data']['report_no'] ?? '');
    ok8($complaintNo !== '', 'complaint receives generated complaint number');
    ok8((int) ($complaint['data']['status'] ?? 0) === 2, 'complaint requiring 8D moves to processing');
    ok8($reportId > 0 && $reportNo !== '', '8D draft is generated automatically');
    ok8((int) ($complaint['data']['report_status'] ?? 0) === 1, 'generated 8D starts in progress');

    $complaintList = api8(
        'GET',
        '/api/complaint/list?page=1&page_size=10&need_8d=1&keyword=' . urlencode($complaintNo),
        null,
        $token
    );
    ok8(($complaintList['code'] ?? -1) === 0 && (int) ($complaintList['data']['total'] ?? 0) === 1, 'complaint list finds generated 8D relation');
    ok8((int) ($complaintList['data']['list'][0]['report_id'] ?? 0) === $reportId, 'complaint list exposes related 8D id');

    $earlyClose = api8('POST', '/api/complaint/reply', [
        'id' => $complaintId,
        'reply' => '试图提前关闭',
        'close' => true,
    ], $token);
    ok8(($earlyClose['code'] ?? -1) === 4009, 'complaint cannot close before 8D closure');

    $incompleteReview = api8('POST', '/api/8d/submit', [
        'id' => $reportId,
        'target_status' => 2,
    ], $token);
    ok8(($incompleteReview['code'] ?? -1) === 4009, '8D review rejects incomplete D1-D7');

    $reportSaved = api8('POST', '/api/8d/save', [
        'id' => $reportId,
        'd1_team' => '质量、生产、工程联合小组',
        'd2_problem' => '客户批次外观不良 ' . $suffix,
        'd3_containment' => '库存隔离并通知客户筛选',
        'd4_root_cause' => '定位工装松动导致尺寸偏移',
        'd5_corrective' => '更换定位销并增加首件确认',
        'd6_implement' => '已完成工装整改和过程能力验证',
        'd7_prevent' => '更新作业标准并横向展开至同类工位',
        'owner_id' => $adminId,
        'due_date' => date('Y-m-d', strtotime('+7 days')),
    ], $token);
    ok8(($reportSaved['code'] ?? -1) === 0, 'save 8D D1-D7');
    ok8((int) ($reportSaved['data']['status'] ?? 0) === 1, 'saving 8D keeps it in progress');

    $reviewing = api8('POST', '/api/8d/submit', [
        'id' => $reportId,
        'target_status' => 2,
    ], $token);
    ok8(($reviewing['code'] ?? -1) === 0, 'submit complete D1-D7 for review');
    ok8((int) ($reviewing['data']['status'] ?? 0) === 2, '8D moves to reviewing');

    $closeWithoutD8 = api8('POST', '/api/8d/submit', [
        'id' => $reportId,
        'target_status' => 3,
    ], $token);
    ok8(($closeWithoutD8['code'] ?? -1) === 4009, '8D closure rejects missing D8');

    $d8Saved = api8('POST', '/api/8d/save', [
        'id' => $reportId,
        'd8_close' => '团队确认措施有效，客户批次已完成闭环',
    ], $token);
    ok8(($d8Saved['code'] ?? -1) === 0 && (int) ($d8Saved['data']['status'] ?? 0) === 2, 'D8 can be completed while reviewing');

    $reportClosed = api8('POST', '/api/8d/submit', [
        'id' => $reportId,
        'target_status' => 3,
    ], $token);
    ok8(($reportClosed['code'] ?? -1) === 0, 'close reviewed 8D');
    ok8((int) ($reportClosed['data']['status'] ?? 0) === 3, '8D moves to closed');

    $complaintClosed = api8('POST', '/api/complaint/reply', [
        'id' => $complaintId,
        'reply' => '已向客户提交整改证据并确认关闭',
        'close' => true,
    ], $token);
    ok8(($complaintClosed['code'] ?? -1) === 0, 'reply and close complaint after 8D closure');
    ok8(($complaintClosed['data']['remark'] ?? '') === '仅供内部跟进 ' . $suffix
        && ($complaintClosed['data']['reply_content'] ?? '') === '已向客户提交整改证据并确认关闭', 'reply preserves internal remarks');
    ok8((int) ($complaintClosed['data']['status'] ?? 0) === 4 && !empty($complaintClosed['data']['close_date']), 'complaint records closed status and date');

    $reportList = api8('GET', '/api/8d/list?page=1&page_size=10&status=3&keyword=' . urlencode($reportNo), null, $token);
    ok8(($reportList['code'] ?? -1) === 0 && (int) ($reportList['data']['total'] ?? 0) === 1, '8D list filters closed report');
    $reportRow = $reportList['data']['list'][0] ?? [];
    ok8(empty($reportRow['can_save']) && empty($reportRow['can_submit_review']) && empty($reportRow['can_close']), 'closed 8D exposes no further actions');

    $invalidVerifySubmit = api8('POST', '/api/capa/save', [
        'source_type' => 'COMPLAINT',
        'source_id' => $complaintId,
        'problem_desc' => 'CAPA 提交验证字段完整性测试',
        'status' => 2,
    ], $token);
    ok8(($invalidVerifySubmit['code'] ?? -1) === 422, 'CAPA verification submission requires root cause, action and completion date');

    $capa = api8('POST', '/api/capa/save', [
        'source_type' => 'COMPLAINT',
        'source_id' => $complaintId,
        'problem_desc' => 'M08 CAPA 闭环测试 ' . $suffix,
        'root_cause' => '工装定位销磨损',
        'action' => '更换定位销并增加周期点检',
        'action_type' => 1,
        'owner_id' => $adminId,
        'due_date' => date('Y-m-d', strtotime('+7 days')),
        'complete_date' => date('Y-m-d'),
        'status' => 1,
    ], $token);
    ok8(($capa['code'] ?? -1) === 0, 'create CAPA');
    $capaId = (int) $capa['data']['id'];
    $capaNo = (string) ($capa['data']['capa_no'] ?? '');
    ok8($capaId > 0 && (int) ($capa['data']['status'] ?? 0) === 1, 'CAPA starts in progress');

    $unlinkedCapa = api8('POST', '/api/capa/save', [
        'id' => $capaId,
        'source_id' => null,
    ], $token);
    ok8(($unlinkedCapa['code'] ?? -1) === 0
        && array_key_exists('source_id', $unlinkedCapa['data'])
        && $unlinkedCapa['data']['source_id'] === null, 'explicit null clears the existing CAPA source');

    $relinkedCapa = api8('POST', '/api/capa/save', [
        'id' => $capaId,
        'source_type' => 'COMPLAINT',
        'source_id' => $complaintId,
    ], $token);
    ok8(($relinkedCapa['code'] ?? -1) === 0
        && ($relinkedCapa['data']['source_no'] ?? '') === $complaintNo, 'CAPA can be linked again by selecting its source');

    $pendingVerify = api8('POST', '/api/capa/save', [
        'id' => $capaId,
        'status' => 2,
    ], $token);
    ok8(($pendingVerify['code'] ?? -1) === 0, 'submit CAPA for effect verification');
    ok8((int) ($pendingVerify['data']['status'] ?? 0) === 2 && (int) ($pendingVerify['data']['verify_result'] ?? 0) === 3, 'CAPA moves to pending verification');
    ok8((int) ($pendingVerify['data']['source_id'] ?? 0) === $complaintId, 'omitting the CAPA source preserves its association');

    $invalidResult = api8('POST', '/api/capa/verify', [
        'id' => $capaId,
        'verify_result' => 2,
    ], $token);
    ok8(($invalidResult['code'] ?? -1) === 0, 'record ineffective CAPA verification');
    ok8((int) ($invalidResult['data']['status'] ?? 0) === 1 && (int) ($invalidResult['data']['verify_result'] ?? 0) === 2, 'ineffective verification returns CAPA to in progress');

    $resubmitted = api8('POST', '/api/capa/save', [
        'id' => $capaId,
        'status' => 2,
    ], $token);
    ok8(($resubmitted['code'] ?? -1) === 0 && (int) ($resubmitted['data']['status'] ?? 0) === 2, 'CAPA can be resubmitted after improvement');

    $validResult = api8('POST', '/api/capa/verify', [
        'id' => $capaId,
        'verify_result' => 1,
    ], $token);
    ok8(($validResult['code'] ?? -1) === 0, 'record effective CAPA verification');
    ok8((int) ($validResult['data']['status'] ?? 0) === 3 && (int) ($validResult['data']['verify_result'] ?? 0) === 1, 'effective verification closes CAPA');

    $repeatedVerify = api8('POST', '/api/capa/verify', [
        'id' => $capaId,
        'verify_result' => 2,
    ], $token);
    ok8((int) ($repeatedVerify['code'] ?? -1) === 4009, 'closed CAPA rejects repeated verification');

    $closedEdit = api8('POST', '/api/capa/save', [
        'id' => $capaId,
        'problem_desc' => 'Closed CAPA must retain its existing description',
    ], $token);
    ok8((int) ($closedEdit['code'] ?? -1) === 4009, 'closed CAPA rejects edits');

    $capaList = api8('GET', '/api/capa/list?page=1&page_size=10&status=3&verify_result=1&keyword=' . urlencode($capaNo), null, $token);
    ok8(($capaList['code'] ?? -1) === 0 && (int) ($capaList['data']['total'] ?? 0) === 1, 'CAPA list filters closed verified record');
    ok8(($capaList['data']['list'][0]['source_no'] ?? '') === $complaintNo, 'CAPA list resolves complaint source number');

    $complaintWithCapa = api8('GET', '/api/complaint/list?page=1&page_size=10&keyword=' . urlencode($complaintNo), null, $token);
    ok8(($complaintWithCapa['code'] ?? -1) === 0 && (int) ($complaintWithCapa['data']['total'] ?? 0) === 1, 'closed complaint remains searchable');
    $complaintRow = $complaintWithCapa['data']['list'][0] ?? [];
    ok8(count($complaintRow['capas'] ?? []) === 1 && ($complaintRow['capas'][0]['capa_no'] ?? '') === $capaNo, 'complaint list exposes read-only CAPA relation');

    fwrite(STDOUT, 'M08 complaint/8D/CAPA workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
} finally {
    if (isset($pdo)) {
        $now = date('Y-m-d H:i:s');
        if ($capaId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'capa SET status=3,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $capaId]);
        }
        if ($reportId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . '8d_report SET status=3,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $reportId]);
        }
        if ($complaintId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'complaint SET status=4,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $complaintId]);
        }
        if ($customerId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'customer SET deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $customerId]);
        }
    }
}
