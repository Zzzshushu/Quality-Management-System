<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$date = '2036-04-10';
$suffix = date('His') . random_int(100, 999);
$orderNo = 'M14TEST-' . $suffix;
$orderId = 0;
$fileIds = [];
$exportFiles = [];

function api14(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok14(bool $condition, string $message): void
{
    global $assertions;
    $assertions++;
    if (!$condition) {
        throw new RuntimeException($message);
    }
    fwrite(STDOUT, 'PASS ' . $message . PHP_EOL);
}

function waitExport14(array $payload, string $token): array
{
    global $fileIds, $exportFiles;
    $created = api14('POST', '/api/report/export', $payload, $token);
    if (($created['code'] ?? -1) !== 0) {
        throw new RuntimeException(sprintf(
            '%s export task creation failed (code %s): %s',
            $payload['report_type'],
            $created['code'] ?? 'missing',
            $created['message'] ?? 'missing message'
        ));
    }
    ok14(true, $payload['report_type'] . ' export task created');
    $task = $created['data'] ?? [];
    $taskId = (int) ($task['task_id'] ?? 0);
    $fileId = $taskId;
    $fileIds[] = $fileId;
    $exportFiles[] = (string) ($task['file_path'] ?? '');
    ok14($fileId > 0, 'export response returns task_id');
    ok14(str_ends_with((string) ($task['file_path'] ?? ''), '.xlsx'), 'export response returns xlsx file_path');
    ok14(($task['file_name'] ?? '') !== '', 'export response returns file_name');

    for ($attempt = 0; $attempt < 160; $attempt++) {
        $status = api14('POST', '/api/report/export', ['action' => 'status', 'task_id' => $taskId], $token);
        if (($status['code'] ?? -1) !== 0) {
            throw new RuntimeException('Export status failed: ' . ($status['message'] ?? 'missing message'));
        }
        $task = $status['data'] ?? [];
        if (($task['status'] ?? '') === 'SUCCESS') {
            ok14(true, 'export status endpoint succeeds');
            return $task;
        }
        if (($task['status'] ?? '') === 'FAILED') {
            throw new RuntimeException('Export failed: ' . ($task['error_message'] ?? 'unknown'));
        }
        usleep(250000);
    }

    throw new RuntimeException('Export task timeout: ' . $taskId);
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

    $anonymous = api14('POST', '/api/report/export', ['report_type' => 'inspection_summary']);
    ok14(($anonymous['code'] ?? -1) === 401, 'report export requires login');

    $login = api14('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok14(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];

    $stmt = $pdo->prepare(
        'INSERT INTO ' . $prefix . 'inspection_order '
        . '(order_no,inspection_type,work_order_no,order_qty,sample_qty,inspect_date,status,result,remark,created_by,updated_by) '
        . 'VALUES (?,?,?,?,?,?,?,?,?,?,?)'
    );
    $stmt->execute([$orderNo, 'IQC', 'M14-WO-' . $suffix, 1000, 80, $date, 3, 2, 'M14 integration test', 1, 1]);
    $orderId = (int) $pdo->lastInsertId();
    ok14($orderId > 0, 'create isolated inspection order');

    $stmt = $pdo->prepare(
        'INSERT INTO ' . $prefix . 'defect_record '
        . '(order_id,defect_qty,defect_desc,severity,handler_id,status,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?)'
    );
    $stmt->execute([$orderId, 3, 'M14 测试外观不良', 2, 1, 1, 1, 1]);

    $summary = waitExport14([
        'report_type' => 'inspection_summary',
        'date_from' => $date,
        'date_to' => $date,
        'inspection_type' => 'IQC',
    ], $token);
    ok14(($summary['ready'] ?? false) === true, 'inspection summary is ready');
    ok14((int) ($summary['row_count'] ?? 0) === 1, 'inspection summary exports one isolated row');

    $ledger = waitExport14([
        'report_type' => 'defect_ledger',
        'date_from' => $date,
        'date_to' => $date,
        'inspection_type' => 'IQC',
    ], $token);
    ok14(($ledger['ready'] ?? false) === true, 'defect ledger is ready');
    ok14((int) ($ledger['row_count'] ?? 0) >= 1, 'defect ledger exports isolated defect row');

    foreach ($exportFiles as $relativePath) {
        $localPath = dirname(__DIR__) . '/public' . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        ok14(is_file($localPath), 'export file exists at storage path');
        $zip = new ZipArchive();
        ok14($zip->open($localPath) === true, 'export file is a readable xlsx package');
        ok14($zip->getFromName('xl/worksheets/sheet1.xml') !== false, 'xlsx contains worksheet data');
        $zip->close();
    }

    $fileRows = $pdo->prepare(
        'SELECT mime_type FROM ' . $prefix . 'file WHERE id IN (?, ?) AND deleted_at IS NULL'
    );
    $fileRows->execute($fileIds);
    $mimeTypes = $fileRows->fetchAll(PDO::FETCH_COLUMN);
    $xlsxMime = 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';
    ok14(count($mimeTypes) === 2, 'exports are registered in qms_file');
    ok14($mimeTypes === [$xlsxMime, $xlsxMime], 'both exports store the full XLSX MIME type');

    $invalidType = api14('POST', '/api/report/export', ['report_type' => 'unknown', 'date_from' => $date, 'date_to' => $date], $token);
    ok14(($invalidType['code'] ?? -1) === 422, 'invalid report type is rejected');
    $invalidRange = api14('POST', '/api/report/export', ['report_type' => 'inspection_summary', 'date_from' => '2036-04-11', 'date_to' => $date], $token);
    ok14(($invalidRange['code'] ?? -1) === 422, 'reversed report range is rejected');
    $missingTask = api14('POST', '/api/report/export', ['action' => 'status', 'task_id' => 999999999], $token);
    ok14(($missingTask['code'] ?? -1) === 4004, 'unknown export task is rejected');
} catch (Throwable $exception) {
    $failure = $exception;
} finally {
    foreach ($exportFiles as $relativePath) {
        $localPath = dirname(__DIR__) . '/public' . str_replace('/', DIRECTORY_SEPARATOR, $relativePath);
        @unlink($localPath);
    }
    foreach ($fileIds as $fileId) {
        @unlink(dirname(__DIR__) . '/storage/report-exports/' . (int) $fileId . '.json');
    }
    if (isset($pdo)) {
        try {
            if ($fileIds !== []) {
                $pdo->exec('UPDATE ' . $prefix . 'file SET deleted_at=NOW() WHERE id IN (' . implode(',', array_map('intval', $fileIds)) . ')');
            }
            if ($orderId > 0) {
                $pdo->prepare('UPDATE ' . $prefix . 'defect_record SET deleted_at=NOW() WHERE order_id=? AND deleted_at IS NULL')->execute([$orderId]);
                $pdo->prepare('UPDATE ' . $prefix . 'inspection_order SET deleted_at=NOW() WHERE id=? AND deleted_at IS NULL')->execute([$orderId]);
            }
        } catch (Throwable $cleanupError) {
            fwrite(STDERR, 'CLEANUP WARNING ' . $cleanupError->getMessage() . PHP_EOL);
        }
    }
}

if (isset($failure)) {
    fwrite(STDERR, 'FAIL ' . $failure->getMessage() . PHP_EOL);
    exit(1);
}

fwrite(STDOUT, 'M14 report export workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
