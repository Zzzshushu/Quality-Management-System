<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$supplierId = 0;
$assessId = 0;
$lowAssessId = 0;
$improveId = 0;
$manualImproveId = 0;
$suffix = date('His') . random_int(100, 999);
$period = date('Y-m');
$lowPeriod = date('Y-m', strtotime('+1 month'));

function api12(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok12(bool $condition, string $message): void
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

    $login = api12('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok12(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];
    $adminId = (int) ($login['data']['user']['id'] ?? 0);
    ok12($adminId > 0, 'login exposes administrator id');

    $supplier = api12('POST', '/api/supplier/save', [
        'supplier_code' => 'S-M12-' . $suffix,
        'supplier_name' => 'M12 供应商质量测试 ' . $suffix,
        'short_name' => 'M12',
        'category' => 'RAW',
        'grade' => 'A',
        'contact' => '测试联系人',
        'status' => 1,
    ], $token);
    ok12(($supplier['code'] ?? -1) === 0, 'create isolated M12 supplier');
    $supplierId = (int) $supplier['data']['id'];

    $missingSupplier = api12('POST', '/api/supplierAssess/save', [
        'supplier_id' => 0,
        'period' => $period,
        'quality_score' => 90,
        'deliver_score' => 90,
        'service_score' => 90,
    ], $token);
    ok12(($missingSupplier['code'] ?? -1) === 422, 'assessment requires existing supplier');

    $invalidPeriod = api12('POST', '/api/supplierAssess/save', [
        'supplier_id' => $supplierId,
        'period' => '2026-13',
        'quality_score' => 90,
        'deliver_score' => 90,
        'service_score' => 90,
    ], $token);
    ok12(($invalidPeriod['code'] ?? -1) === 422, 'assessment rejects invalid period');

    $invalidScore = api12('POST', '/api/supplierAssess/save', [
        'supplier_id' => $supplierId,
        'period' => $period,
        'quality_score' => 101,
        'deliver_score' => 90,
        'service_score' => 90,
    ], $token);
    ok12(($invalidScore['code'] ?? -1) === 422, 'assessment rejects score outside 0-100');

    $assessment = api12('POST', '/api/supplierAssess/save', [
        'assess_no' => '',
        'supplier_id' => $supplierId,
        'period' => $period,
        'quality_score' => 95,
        'deliver_score' => 90,
        'service_score' => 88,
        'assess_date' => date('Y-m-d'),
        'assessor_id' => $adminId,
        'remark' => 'M12 加权评级测试',
    ], $token);
    ok12(($assessment['code'] ?? -1) === 0, 'create supplier assessment');
    $assessId = (int) $assessment['data']['id'];
    ok12(str_starts_with((string) ($assessment['data']['assess_no'] ?? ''), 'SA'), 'assessment number uses ASSESS code rule');
    ok12((float) ($assessment['data']['total_score'] ?? 0) === 92.1, 'assessment calculates weighted total score');
    ok12(($assessment['data']['grade'] ?? '') === 'A', 'assessment maps total score to grade A');
    ok12(($assessment['data']['supplier_name'] ?? '') === 'M12 供应商质量测试 ' . $suffix, 'assessment resolves supplier');
    ok12(($assessment['data']['assessor_name'] ?? '') !== '', 'assessment resolves assessor');
    ok12(empty($assessment['data']['is_low_grade']) && empty($assessment['data']['improvement_id']), 'grade A does not trigger improvement');

    $duplicatePeriod = api12('POST', '/api/supplierAssess/save', [
        'supplier_id' => $supplierId,
        'period' => $period,
        'quality_score' => 80,
        'deliver_score' => 80,
        'service_score' => 80,
    ], $token);
    ok12(($duplicatePeriod['code'] ?? -1) === 422, 'same supplier and period cannot be assessed twice');

    $updatedAssessment = api12('POST', '/api/supplierAssess/save', [
        'id' => $assessId,
        'quality_score' => 85,
        'deliver_score' => 82,
        'service_score' => 80,
    ], $token);
    ok12(($updatedAssessment['code'] ?? -1) === 0, 'assessment scores can be edited');
    ok12((float) ($updatedAssessment['data']['total_score'] ?? 0) === 83.1 && ($updatedAssessment['data']['grade'] ?? '') === 'B', 'assessment edit recalculates total and grade');

    $lowAssessment = api12('POST', '/api/supplierAssess/save', [
        'supplier_id' => $supplierId,
        'period' => $lowPeriod,
        'quality_score' => 60,
        'deliver_score' => 50,
        'service_score' => 40,
        'assess_date' => date('Y-m-d'),
        'assessor_id' => $adminId,
        'remark' => '低评级触发整改',
    ], $token);
    ok12(($lowAssessment['code'] ?? -1) === 0, 'create grade D assessment');
    $lowAssessId = (int) $lowAssessment['data']['id'];
    ok12((float) ($lowAssessment['data']['total_score'] ?? 0) === 53.0 && ($lowAssessment['data']['grade'] ?? '') === 'D', 'low assessment maps to grade D');
    ok12(!empty($lowAssessment['data']['is_low_grade']), 'grade D is marked as low grade');
    ok12(!empty($lowAssessment['data']['improvement_id']), 'grade D automatically creates improvement');
    ok12(str_starts_with((string) ($lowAssessment['data']['improvement_no'] ?? ''), 'SI'), 'automatic improvement uses IMPROVE code rule');
    $improveId = (int) ($lowAssessment['data']['improvement_id'] ?? 0);

    $assessFilter = api12('GET', '/api/supplierAssess/list?page=1&page_size=10&grade=D&period=' . urlencode($lowPeriod), null, $token);
    ok12(($assessFilter['code'] ?? -1) === 0 && (int) ($assessFilter['data']['total'] ?? 0) >= 1, 'assessment list filters grade and period');
    $invalidGrade = api12('GET', '/api/supplierAssess/list?page=1&page_size=10&grade=E', null, $token);
    ok12(($invalidGrade['code'] ?? -1) === 422, 'assessment list rejects invalid grade');

    $improveList = api12('GET', '/api/supplierImprove/list?page=1&page_size=10&keyword=' . urlencode((string) $lowAssessment['data']['improvement_no']), null, $token);
    $improveRow = $improveList['data']['list'][0] ?? [];
    ok12(($improveList['code'] ?? -1) === 0 && (int) ($improveRow['id'] ?? 0) === $improveId, 'improvement list finds automatic assessment improvement');
    ok12((int) ($improveRow['status'] ?? 0) === 1 && !empty($improveRow['can_reply']) && empty($improveRow['can_verify']), 'new improvement starts pending reply');
    ok12(($improveRow['source_type'] ?? '') === 'ASSESS' && ($improveRow['source_type_label'] ?? '') === '考核', 'improvement exposes assessment source');
    ok12(($improveRow['source_no'] ?? '') === ($lowAssessment['data']['assess_no'] ?? ''), 'improvement resolves source assessment number');

    $verifyBeforeReply = api12('POST', '/api/supplierImprove/verify', [
        'action' => 'verify',
        'id' => $improveId,
        'verify_result' => 1,
    ], $token);
    ok12(($verifyBeforeReply['code'] ?? -1) === 4009, 'improvement cannot be verified before supplier reply');

    $emptyReply = api12('POST', '/api/supplierImprove/verify', [
        'action' => 'reply',
        'id' => $improveId,
        'reply_content' => '',
    ], $token);
    ok12(($emptyReply['code'] ?? -1) === 422, 'supplier reply cannot be empty');

    $reply = api12('POST', '/api/supplierImprove/verify', [
        'action' => 'reply',
        'id' => $improveId,
        'reply_content' => '已完成供应商过程审核，增加首件确认并提交 8D 改善报告。',
    ], $token);
    ok12(($reply['code'] ?? -1) === 0 && (int) ($reply['data']['status'] ?? 0) === 2, 'supplier reply moves improvement to pending verification');
    ok12((int) ($reply['data']['verify_result'] ?? 0) === 3 && !empty($reply['data']['can_verify']), 'reply keeps verification pending');

    $invalidVerify = api12('POST', '/api/supplierImprove/verify', [
        'action' => 'verify',
        'id' => $improveId,
        'verify_result' => 2,
    ], $token);
    ok12(($invalidVerify['code'] ?? -1) === 0 && (int) ($invalidVerify['data']['status'] ?? 0) === 1, 'invalid verification returns improvement to pending reply');
    ok12((int) ($invalidVerify['data']['verify_result'] ?? 0) === 2, 'invalid verification records result');

    $secondReply = api12('POST', '/api/supplierImprove/verify', [
        'action' => 'reply',
        'id' => $improveId,
        'reply_content' => '追加关键尺寸全检并完成两周效果跟踪。',
    ], $token);
    ok12(($secondReply['code'] ?? -1) === 0 && (int) ($secondReply['data']['status'] ?? 0) === 2, 'improvement can reply again after invalid verification');

    $validVerify = api12('POST', '/api/supplierImprove/verify', [
        'action' => 'verify',
        'id' => $improveId,
        'verify_result' => 1,
    ], $token);
    ok12(($validVerify['code'] ?? -1) === 0 && (int) ($validVerify['data']['status'] ?? 0) === 3, 'effective verification closes improvement');
    ok12(($validVerify['data']['close_date'] ?? '') === date('Y-m-d'), 'closed improvement records close date');
    ok12(($validVerify['data']['next_action'] ?? '') === 'CLOSED', 'closed improvement exposes no next action');

    $closedVerify = api12('POST', '/api/supplierImprove/verify', [
        'action' => 'verify',
        'id' => $improveId,
        'verify_result' => 1,
    ], $token);
    ok12(($closedVerify['code'] ?? -1) === 4009, 'closed improvement cannot be verified again');

    $missingProblem = api12('POST', '/api/supplierImprove/verify', [
        'action' => 'create',
        'supplier_id' => $supplierId,
        'source_type' => 'INCOMING',
        'problem' => '',
        'require_desc' => '提交整改',
    ], $token);
    ok12(($missingProblem['code'] ?? -1) === 422, 'manual improvement requires problem description');

    $manual = api12('POST', '/api/supplierImprove/verify', [
        'action' => 'create',
        'supplier_id' => $supplierId,
        'source_type' => 'INCOMING',
        'source_id' => null,
        'problem' => '来料关键尺寸连续两批超差，影响装配。',
        'require_desc' => '提供根因分析、批次追溯及 30 天改善计划。',
        'deadline' => date('Y-m-d', strtotime('-1 day')),
    ], $token);
    ok12(($manual['code'] ?? -1) === 0, 'manual incoming-quality improvement can be created');
    $manualImproveId = (int) $manual['data']['id'];
    ok12(str_starts_with((string) ($manual['data']['improve_no'] ?? ''), 'SI'), 'manual improvement uses IMPROVE code rule');
    ok12(!empty($manual['data']['is_overdue']) && ($manual['data']['deadline_status'] ?? '') === 'OVERDUE', 'overdue improvement exposes deadline alert');

    $improveFilter = api12('GET', '/api/supplierImprove/list?page=1&page_size=10&status=1&source_type=INCOMING', null, $token);
    ok12(($improveFilter['code'] ?? -1) === 0 && (int) ($improveFilter['data']['total'] ?? 0) >= 1, 'improvement list filters status and source');
    $invalidSource = api12('GET', '/api/supplierImprove/list?page=1&page_size=10&source_type=UNKNOWN', null, $token);
    ok12(($invalidSource['code'] ?? -1) === 422, 'improvement list rejects unknown source');

    fwrite(STDOUT, 'M12 supplier quality workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
} finally {
    if (isset($pdo)) {
        $now = date('Y-m-d H:i:s');
        if ($supplierId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'supplier_improve SET deleted_at=?,updated_at=? WHERE supplier_id=?')
                ->execute([$now, $now, $supplierId]);
            $pdo->prepare('UPDATE ' . $prefix . 'supplier_assess SET deleted_at=?,updated_at=? WHERE supplier_id=?')
                ->execute([$now, $now, $supplierId]);
        }
        if ($supplierId > 0 && $token !== '') {
            api12('POST', '/api/supplier/delete', ['id' => $supplierId], $token);
        }
    }
}
