<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$docId = 0;
$blockedDocId = 0;
$auditId = 0;
$fileId = 0;
$suffix = date('His') . random_int(100, 999);
$docNo = 'DOC-M10-T-' . $suffix;
$auditNo = 'AUDIT-M10-T-' . $suffix;

function api10(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok10(bool $condition, string $message): void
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
    $now = date('Y-m-d H:i:s');
    $today = date('Y-m-d');
    $plannedDate = date('Y-m-d', strtotime('-2 days'));

    $login = api10('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok10(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];
    $adminId = (int) ($login['data']['user']['id'] ?? 0);
    ok10($adminId > 0, 'login exposes administrator id');

    $pdo->prepare(
        'INSERT INTO ' . $prefix . 'file '
        . '(biz_type,biz_id,file_name,file_path,file_size,file_ext,mime_type,uploader_id,created_by,updated_by,created_at,updated_at) '
        . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        'M10-T', null, 'M10 文件与稽核测试附件.pdf', '/storage/files/test/m10.pdf', 128,
        'pdf', 'application/pdf', $adminId, $adminId, $adminId, $now, $now,
    ]);
    $fileId = (int) $pdo->lastInsertId();

    $missingName = api10('POST', '/api/document/save', [
        'doc_name' => '',
        'doc_type' => '程序文件',
    ], $token);
    ok10(($missingName['code'] ?? -1) === 422, 'document name is required');

    $document = api10('POST', '/api/document/save', [
        'doc_no' => '',
        'doc_name' => 'M10 质量程序文件 ' . $suffix,
        'doc_type' => '程序文件',
        'version' => 'V1.0',
        'owner_id' => $adminId,
        'file_id' => $fileId,
        'remark' => 'M10 integration test',
    ], $token);
    ok10(($document['code'] ?? -1) === 0, 'create draft document');
    $docId = (int) $document['data']['id'];
    $docNo = (string) ($document['data']['doc_no'] ?? '');
    ok10(str_starts_with($docNo, 'DOC'), 'document number uses DOC code rule');
    ok10((int) ($document['data']['status'] ?? 0) === 1 && !empty($document['data']['can_edit']), 'new document starts as editable draft');
    ok10(($document['data']['file_name'] ?? '') === 'M10 文件与稽核测试附件.pdf', 'document resolves attachment');
    ok10(($document['data']['owner_name'] ?? '') !== '', 'document resolves owner');

    $duplicateDoc = api10('POST', '/api/document/save', [
        'doc_no' => $docNo,
        'doc_name' => '重复文件编号 ' . $suffix,
        'doc_type' => '记录',
    ], $token);
    ok10(($duplicateDoc['code'] ?? -1) === 422, 'duplicate document number rejected');

    $editedDocument = api10('POST', '/api/document/save', [
        'id' => $docId,
        'doc_name' => 'M10 质量程序文件修订 ' . $suffix,
        'version' => 'V1.1',
    ], $token);
    ok10(($editedDocument['code'] ?? -1) === 0 && ($editedDocument['data']['version'] ?? '') === 'V1.1', 'draft document can be edited');

    $review = api10('POST', '/api/document/save', ['id' => $docId, 'status' => 2], $token);
    ok10(($review['code'] ?? -1) === 0 && (int) ($review['data']['status'] ?? 0) === 2, 'draft document enters review');
    ok10(empty($review['data']['can_edit']) && !empty($review['data']['can_publish']), 'review document exposes publish action');

    $lockedEdit = api10('POST', '/api/document/save', ['id' => $docId, 'doc_name' => '不能修改'], $token);
    ok10(($lockedEdit['code'] ?? -1) === 4009, 'review document content cannot be edited');

    $published = api10('POST', '/api/document/save', [
        'id' => $docId,
        'status' => 3,
        'effective_date' => $today,
    ], $token);
    ok10(($published['code'] ?? -1) === 0 && (int) ($published['data']['status'] ?? 0) === 3, 'review document publishes effective');
    ok10(($published['data']['effective_date'] ?? '') === $today, 'published document records effective date');
    ok10(!empty($published['data']['can_obsolete']), 'effective document exposes obsolete action');

    $obsolete = api10('POST', '/api/document/save', ['id' => $docId, 'status' => 4], $token);
    ok10(($obsolete['code'] ?? -1) === 0 && (int) ($obsolete['data']['status'] ?? 0) === 4, 'effective document becomes obsolete');
    ok10(empty($obsolete['data']['can_edit']) && ($obsolete['data']['next_action'] ?? '') === 'CLOSED', 'obsolete document is terminal');

    $obsoleteAgain = api10('POST', '/api/document/save', ['id' => $docId, 'status' => 3], $token);
    ok10(($obsoleteAgain['code'] ?? -1) === 4009, 'obsolete document cannot be reopened');

    $blockedDocument = api10('POST', '/api/document/save', [
        'doc_no' => 'DOC-M10-B-' . $suffix,
        'doc_name' => '无附件发布拦截测试',
        'doc_type' => '记录',
    ], $token);
    ok10(($blockedDocument['code'] ?? -1) === 0, 'create document without attachment');
    $blockedDocId = (int) $blockedDocument['data']['id'];
    $blockedReview = api10('POST', '/api/document/save', ['id' => $blockedDocId, 'status' => 2], $token);
    ok10(($blockedReview['code'] ?? -1) === 0, 'document without attachment enters review');
    $blockedPublish = api10('POST', '/api/document/save', ['id' => $blockedDocId, 'status' => 3], $token);
    ok10(($blockedPublish['code'] ?? -1) === 4009, 'publishing requires a valid attachment');

    $documents = api10('GET', '/api/document/list?page=1&page_size=10&keyword=' . urlencode($docNo), null, $token);
    ok10(($documents['code'] ?? -1) === 0 && (int) ($documents['data']['total'] ?? 0) === 1, 'document list finds isolated document');
    ok10((int) ($documents['data']['list'][0]['status'] ?? 0) === 4, 'document list applies current state metadata');

    $missingScope = api10('POST', '/api/audit/save', [
        'audit_type' => '内部',
        'plan_date' => $plannedDate,
        'scope' => '',
        'auditor' => 'M10 Tester',
    ], $token);
    ok10(($missingScope['code'] ?? -1) === 422, 'audit scope is required');

    $audit = api10('POST', '/api/audit/save', [
        'audit_no' => '',
        'audit_type' => '内部',
        'plan_date' => $plannedDate,
        'scope' => 'M10 质量体系过程稽核',
        'auditor' => 'M10 Tester',
        'finding' => '',
        'nc_count' => 0,
        'report_file_id' => $fileId,
    ], $token);
    ok10(($audit['code'] ?? -1) === 0, 'create planned audit');
    $auditId = (int) $audit['data']['id'];
    $auditNo = (string) ($audit['data']['audit_no'] ?? '');
    ok10(str_starts_with($auditNo, 'AUDIT'), 'audit number uses AUDIT code rule');
    ok10((int) ($audit['data']['status'] ?? 0) === 1 && !empty($audit['data']['can_start']), 'new audit starts in planned state');
    ok10(!empty($audit['data']['is_overdue']), 'planned audit reports overdue schedule');
    ok10(($audit['data']['report_file_name'] ?? '') === 'M10 文件与稽核测试附件.pdf', 'audit resolves report attachment');

    $duplicateAudit = api10('POST', '/api/audit/save', [
        'audit_no' => $auditNo,
        'audit_type' => '内部',
        'plan_date' => $today,
        'scope' => '重复稽核单号',
        'auditor' => 'M10 Tester',
    ], $token);
    ok10(($duplicateAudit['code'] ?? -1) === 422, 'duplicate audit number rejected');

    $skipStart = api10('POST', '/api/audit/save', [
        'id' => $auditId,
        'status' => 3,
        'audit_date' => $today,
    ], $token);
    ok10(($skipStart['code'] ?? -1) === 4009, 'planned audit cannot complete before starting');

    $started = api10('POST', '/api/audit/save', ['id' => $auditId, 'status' => 2], $token);
    ok10(($started['code'] ?? -1) === 0 && (int) ($started['data']['status'] ?? 0) === 2, 'planned audit starts in progress');
    ok10(!empty($started['data']['can_complete']), 'in-progress audit exposes complete action');

    $missingAuditDate = api10('POST', '/api/audit/save', [
        'id' => $auditId,
        'status' => 3,
    ], $token);
    ok10(($missingAuditDate['code'] ?? -1) === 422, 'completing audit requires actual date');

    $missingFinding = api10('POST', '/api/audit/save', [
        'id' => $auditId,
        'status' => 3,
        'audit_date' => $today,
        'nc_count' => 2,
        'finding' => '',
    ], $token);
    ok10(($missingFinding['code'] ?? -1) === 422, 'nonconformance count requires findings');

    $completed = api10('POST', '/api/audit/save', [
        'id' => $auditId,
        'status' => 3,
        'audit_date' => $today,
        'nc_count' => 2,
        'finding' => '1. 文件发放记录缺失；2. 培训记录未更新。',
        'report_file_id' => $fileId,
    ], $token);
    ok10(($completed['code'] ?? -1) === 0, 'complete audit with findings and report');
    ok10((int) ($completed['data']['status'] ?? 0) === 3 && (int) ($completed['data']['nc_count'] ?? 0) === 2, 'completed audit records findings count');
    ok10(empty($completed['data']['is_overdue']) && ($completed['data']['next_action'] ?? '') === 'CLOSED', 'completed audit is no longer overdue or actionable');

    $completedEdit = api10('POST', '/api/audit/save', ['id' => $auditId, 'scope' => '不能修改'], $token);
    ok10(($completedEdit['code'] ?? -1) === 4009, 'completed audit cannot be edited');

    $audits = api10('GET', '/api/audit/list?page=1&page_size=10&status=3&keyword=' . urlencode($auditNo), null, $token);
    ok10(($audits['code'] ?? -1) === 0 && (int) ($audits['data']['total'] ?? 0) === 1, 'audit list filters completed record');
    ok10((int) ($audits['data']['list'][0]['nc_count'] ?? 0) === 2, 'audit list exposes nonconformance count');

    fwrite(STDOUT, 'M10 document/audit workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
} finally {
    if (isset($pdo)) {
        $now = date('Y-m-d H:i:s');
        if ($auditId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'audit_record SET deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $auditId]);
        }
        foreach (array_filter([$docId, $blockedDocId]) as $testDocId) {
            $pdo->prepare('UPDATE ' . $prefix . 'document SET deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $testDocId]);
        }
        if ($fileId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'file SET deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $fileId]);
        }
    }
}
