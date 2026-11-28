<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$ncrId = 0;
$capaId = 0;
$productId = 0;
$orderId = 0;
$defectId = 0;
$suffix = date('His') . random_int(100, 999);
$ncrNo = 'NCR-M07-T-' . $suffix;
$orderNo = 'INSP-M07-T-' . $suffix;
$workOrderNo = 'WO-M07-T-' . $suffix;

function api7(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok7(bool $condition, string $message): void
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

    $login = api7('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok7(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];
    $adminId = (int) ($login['data']['user']['id'] ?? 0);
    ok7($adminId > 0, 'login exposes administrator id');

    $now = date('Y-m-d H:i:s');
    $product = api7('POST', '/api/product/save', [
        'product_code' => 'P-M07-' . $suffix,
        'product_name' => 'M07 测试产品 ' . $suffix,
        'model' => 'M07',
        'unit' => 'pcs',
        'status' => 1,
    ], $token);
    ok7(($product['code'] ?? -1) === 0, 'create isolated M07 product');
    $productId = (int) $product['data']['id'];

    $pdo->prepare(
        'INSERT INTO ' . $prefix . 'inspection_order '
        . '(order_no,inspection_type,work_order_no,product_id,workshop,order_qty,sample_qty,inspector_id,inspect_date,status,result,remark,created_by,updated_by,created_at,updated_at) '
        . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([
        $orderNo, 'FQC', $workOrderNo, $productId, 'M07-LINE', '100.0000', '20.0000',
        $adminId, date('Y-m-d'), 3, 2, 'M07 test order', $adminId, $adminId, $now, $now,
    ]);
    $orderId = (int) $pdo->lastInsertId();
    $pdo->prepare(
        'INSERT INTO ' . $prefix . 'defect_record '
        . '(order_id,defect_qty,defect_desc,severity,handler_id,status,created_by,updated_by,created_at,updated_at) '
        . 'VALUES (?,?,?,?,?,?,?,?,?,?)'
    )->execute([$orderId, '2.0000', 'M07 集成测试缺陷', 2, $adminId, 1, $adminId, $adminId, $now, $now]);
    $defectId = (int) $pdo->lastInsertId();

    $pdo->prepare(
        'INSERT INTO ' . $prefix . 'nonconformance '
        . '(ncr_no,source_type,order_id,defect_desc,qty,status,owner_id,remark,created_by,updated_by,created_at,updated_at) '
        . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
    )->execute([$ncrNo, 'FQC', $orderId, 'M07 集成测试不合格', '12.5000', 1, $adminId, 'M07 test', $adminId, $adminId, $now, $now]);
    $ncrId = (int) $pdo->lastInsertId();

    $ncrPath = '/api/ncr/list?page=1&page_size=10&keyword=' . urlencode($ncrNo);
    $lookup = api7('GET', $ncrPath, null, $token);
    $lookupRow = $lookup['data']['list'][0] ?? [];
    ok7(($lookup['code'] ?? -1) === 0 && ($lookupRow['ncr_no'] ?? '') === $ncrNo, 'NCR is selectable by its business number');

    $capa = api7('POST', '/api/capa/save', [
        'source_type' => 'NCR',
        'source_id' => $lookupRow['id'],
        'problem_desc' => 'M07 CAPA 关联测试',
        'root_cause' => '联调根因',
        'action' => '联调整改措施',
        'owner_id' => $adminId,
        'complete_date' => date('Y-m-d'),
    ], $token);
    $capaId = (int) ($capa['data']['id'] ?? 0);
    $capaNo = (string) ($capa['data']['capa_no'] ?? '');
    ok7(($capa['code'] ?? -1) === 0 && $capaId > 0 && ($capa['data']['source_no'] ?? '') === $ncrNo, 'CAPA save links back to the selected NCR');

    $list = api7('GET', $ncrPath, null, $token);
    ok7(($list['code'] ?? -1) === 0 && (int) ($list['data']['total'] ?? 0) === 1, 'NCR list finds isolated test record');
    $row = $list['data']['list'][0] ?? [];
    ok7((int) ($row['status'] ?? 0) === 1 && ($row['status_name'] ?? '') === '待处理', 'NCR list exposes pending state');
    ok7(($row['next_action'] ?? '') === 'MRB_REVIEW' && !empty($row['can_submit_mrb']), 'pending NCR points to MRB review');
    ok7(($row['inspection_order_no'] ?? '') === $orderNo && ($row['work_order_no'] ?? '') === $workOrderNo, 'NCR list resolves inspection order and work order');
    ok7(($row['product_name'] ?? '') === 'M07 测试产品 ' . $suffix && count($row['defects'] ?? []) === 1, 'NCR list resolves product and defect records');
    ok7((string) ($row['owner_name'] ?? '') !== '' && (int) ($row['owner_id'] ?? 0) === $adminId, 'NCR list resolves owner');
    ok7(count($row['capas'] ?? []) === 1 && ($row['capas'][0]['capa_no'] ?? '') === $capaNo, 'NCR list exposes read-only CAPA relation');

    $pendingCapa = api7('POST', '/api/capa/save', ['id' => $capaId, 'status' => 2], $token);
    ok7(($pendingCapa['code'] ?? -1) === 0, 'submit NCR-linked CAPA for verification');
    $pendingNcr = api7('GET', $ncrPath, null, $token);
    $pendingLink = $pendingNcr['data']['list'][0]['capas'][0] ?? [];
    ok7((int) ($pendingLink['status'] ?? 0) === 2 && (int) ($pendingLink['verify_result'] ?? 0) === 3, 'NCR list shows CAPA awaiting verification');

    $verifiedCapa = api7('POST', '/api/capa/verify', ['id' => $capaId, 'verify_result' => 1], $token);
    ok7(($verifiedCapa['code'] ?? -1) === 0, 'verify and close NCR-linked CAPA');
    $verifiedNcr = api7('GET', $ncrPath, null, $token);
    $verifiedLink = $verifiedNcr['data']['list'][0]['capas'][0] ?? [];
    ok7(($verifiedLink['capa_no'] ?? '') === $capaNo
        && (int) ($verifiedLink['status'] ?? 0) === 3
        && (int) ($verifiedLink['verify_result'] ?? 0) === 1, 'NCR list shows the same CAPA closed with effective verification');

    $workOrderList = api7('GET', '/api/ncr/list?page=1&page_size=10&keyword=' . urlencode($workOrderNo), null, $token);
    ok7(($workOrderList['code'] ?? -1) === 0 && (int) ($workOrderList['data']['total'] ?? 0) === 1, 'NCR keyword searches linked work order');

    $invalidDisposition = api7('POST', '/api/ncr/mrb', [
        'id' => $ncrId,
        'disposition' => 9,
        'mrb_result' => '非法处置测试',
    ], $token);
    ok7(($invalidDisposition['code'] ?? -1) === 422, 'MRB rejects undocumented disposition');
    $invalidOwner = api7('POST', '/api/ncr/mrb', [
        'id' => $ncrId,
        'disposition' => 3,
        'mrb_result' => '返工处置',
        'owner_id' => 99999999,
    ], $token);
    ok7(($invalidOwner['code'] ?? -1) === 422, 'MRB rejects missing owner');

    $mrb = api7('POST', '/api/ncr/mrb', [
        'id' => $ncrId,
        'disposition' => 3,
        'mrb_result' => 'MRB 同意返工，返工后复检',
        'owner_id' => $adminId,
        'remark' => 'M07 MRB test',
    ], $token);
    ok7(($mrb['code'] ?? -1) === 0, 'MRB review is submitted');
    ok7((int) ($mrb['data']['status'] ?? 0) === 2 && (int) ($mrb['data']['disposition'] ?? 0) === 3, 'MRB moves NCR to reviewing with disposition');
    ok7(($mrb['data']['disposition_name'] ?? '') === '返工' && ($mrb['data']['next_action'] ?? '') === 'DISPOSE', 'MRB response exposes rework next action');

    $filtered = api7('GET', '/api/ncr/list?page=1&page_size=10&status=2&disposition=3&keyword=' . urlencode($ncrNo), null, $token);
    ok7(($filtered['code'] ?? -1) === 0 && (int) ($filtered['data']['total'] ?? 0) === 1, 'NCR list filters by reviewing status and disposition');

    $disposed = api7('POST', '/api/ncr/dispose', ['id' => $ncrId, 'close' => false], $token);
    ok7(($disposed['code'] ?? -1) === 0 && (int) ($disposed['data']['status'] ?? 0) === 3, 'disposition execution moves NCR to disposed');
    ok7(($disposed['data']['next_action'] ?? '') === 'CLOSE' && !empty($disposed['data']['can_dispose']), 'disposed NCR points to close action');

    $duplicateDispose = api7('POST', '/api/ncr/dispose', ['id' => $ncrId, 'close' => false], $token);
    ok7(($duplicateDispose['code'] ?? -1) === 4009, 'disposed NCR cannot be executed twice');

    $closed = api7('POST', '/api/ncr/dispose', ['id' => $ncrId, 'close' => true], $token);
    ok7(($closed['code'] ?? -1) === 0 && (int) ($closed['data']['status'] ?? 0) === 4, 'close action completes NCR workflow');
    ok7(!empty($closed['data']['close_date']) && ($closed['data']['next_action'] ?? '') === 'CLOSED', 'closed NCR records close date');
    ok7(empty($closed['data']['can_submit_mrb']) && empty($closed['data']['can_dispose']), 'closed NCR exposes no further actions');

    $afterCloseMrb = api7('POST', '/api/ncr/mrb', [
        'id' => $ncrId,
        'disposition' => 4,
        'mrb_result' => '关闭后再次评审',
    ], $token);
    ok7(($afterCloseMrb['code'] ?? -1) === 4009, 'closed NCR rejects repeated MRB review');

    $sourceFiltered = api7('GET', '/api/ncr/list?page=1&page_size=10&source_type=FQC&status=4&keyword=' . urlencode($ncrNo), null, $token);
    ok7(($sourceFiltered['code'] ?? -1) === 0 && (int) ($sourceFiltered['data']['total'] ?? 0) === 1, 'NCR list filters closed records by source');

    fwrite(STDOUT, 'M07 NCR/MRB workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
} finally {
    if (isset($pdo)) {
        $now = date('Y-m-d H:i:s');
        if ($ncrId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'capa SET status=3,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $capaId]);
            $pdo->prepare('UPDATE ' . $prefix . 'nonconformance SET status=4,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $ncrId]);
        }
        if ($defectId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'defect_record SET status=0,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $defectId]);
        }
        if ($orderId > 0) {
            $pdo->prepare('UPDATE ' . $prefix . 'inspection_order SET status=4,deleted_at=?,updated_at=? WHERE id=?')
                ->execute([$now, $now, $orderId]);
        }
        if ($productId > 0 && $token !== '') {
            api7('POST', '/api/product/delete', ['id' => $productId], $token);
        }
    }
}
