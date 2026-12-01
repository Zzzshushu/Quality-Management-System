<?php

$base = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
$assertions = 0;
$token = '';
$date = '2035-03-15';
$suffix = date('His') . random_int(100, 999);
$orderNo = 'M13TEST-' . $suffix;
$orderId = 0;

function api13(string $method, string $path, ?array $body = null, ?string $token = null): array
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

function ok13(bool $condition, string $message): void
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

    $anonymous = api13('GET', '/api/stat/yield');
    ok13(($anonymous['code'] ?? -1) === 401, 'statistics require login');

    $login = api13('POST', '/api/login', ['username' => 'admin', 'password' => 'Admin@123456']);
    ok13(($login['code'] ?? -1) === 0, 'admin login');
    $token = $login['data']['token'];

    $stmt = $pdo->prepare(
        'INSERT INTO ' . $prefix . 'inspection_order '
        . '(order_no,inspection_type,work_order_no,order_qty,sample_qty,inspect_date,status,result,created_by,updated_by) '
        . 'VALUES (?,?,?,?,?,?,?,?,?,?)'
    );
    $stmt->execute([$orderNo, 'FQC', 'M13-WO-' . $suffix, 1000, 1000, $date, 3, 1, 1, 1]);
    $orderId = (int) $pdo->lastInsertId();
    ok13($orderId > 0, 'create isolated inspection order');

    $stmt = $pdo->prepare(
        'INSERT INTO ' . $prefix . 'defect_record '
        . '(order_id,defect_qty,defect_desc,severity,handler_id,status,created_by,updated_by) VALUES (?,?,?,?,?,?,?,?)'
    );
    $stmt->execute([$orderId, 25, 'M13 测试不良甲', 1, 1, 1, 1, 1]);
    $stmt->execute([$orderId, 15, 'M13 测试不良乙', 2, 1, 1, 1, 1]);

    $stmt = $pdo->prepare(
        'INSERT INTO ' . $prefix . 'quality_stat '
        . '(stat_date,stat_type,dim_type,dim_id,inspect_qty,pass_qty,defect_qty,yield_rate,defect_rate,remark,created_by,updated_by) '
        . 'VALUES (?,?,?,?,?,?,?,?,?,?,?,?)'
    );
    $stmt->execute([$date, 1, 1, null, 1000, 960, 40, 96, 4, 'M13 integration test', 1, 1]);

    $yield = api13('GET', '/api/stat/yield?start_date=' . $date . '&end_date=' . $date . '&stat_type=1&dim_type=1', null, $token);
    ok13(($yield['code'] ?? -1) === 0, 'yield statistics succeeds');
    ok13((float) ($yield['data']['summary']['inspect_qty'] ?? 0) === 1000.0, 'yield summary aggregates inspect quantity');
    ok13((float) ($yield['data']['summary']['defect_qty'] ?? 0) === 40.0, 'yield summary aggregates defect quantity');
    ok13((float) ($yield['data']['summary']['yield_rate'] ?? 0) === 96.0, 'yield summary calculates yield rate');
    ok13((float) ($yield['data']['summary']['defect_rate'] ?? 0) === 4.0, 'yield summary calculates defect rate');
    ok13(count($yield['data']['list'] ?? []) === 1, 'yield statistics returns daily snapshot');

    $defect = api13('GET', '/api/stat/defect?start_date=' . $date . '&end_date=' . $date, null, $token);
    ok13(($defect['code'] ?? -1) === 0, 'defect statistics succeeds');
    ok13((float) ($defect['data']['summary']['defect_detail_qty'] ?? 0) === 40.0, 'defect details aggregate source quantities');
    ok13(count($defect['data']['list'] ?? []) === 2, 'defect details group by descriptions');
    ok13(abs((float) ($defect['data']['list'][0]['ratio'] ?? 0) - 62.5) < 0.001, 'defect ranking calculates ratio');

    $trend = api13('GET', '/api/stat/trend?start_date=' . $date . '&end_date=' . $date . '&stat_type=1&dim_type=1', null, $token);
    ok13(($trend['code'] ?? -1) === 0, 'trend endpoint succeeds');
    ok13((float) ($trend['data']['list'][0]['yield_rate'] ?? 0) === 96.0, 'trend returns yield point');

    $dashboard = api13('GET', '/api/stat/dashboard?start_date=' . $date . '&end_date=' . $date, null, $token);
    ok13(($dashboard['code'] ?? -1) === 0, 'dashboard endpoint succeeds');
    ok13(count($dashboard['data']['trend'] ?? []) === 1, 'dashboard includes trend points');
    ok13(count($dashboard['data']['top_defects'] ?? []) === 2, 'dashboard includes defect ranking');
    ok13(count($dashboard['data']['kpis'] ?? []) >= 2, 'dashboard includes KPI summary');
    ok13(isset($dashboard['data']['defect_summary']['defect_detail_qty'])
        && (int) ($dashboard['data']['kpi_total'] ?? 0) >= count($dashboard['data']['kpi_list'] ?? [])
        && count($dashboard['data']['kpi_list'] ?? []) >= 2, 'dashboard provides defect totals and full KPI list for the page');
    ok13(($dashboard['data']['data_freshness']['latest_stat_date'] ?? '') === $date, 'dashboard exposes data freshness');

    $kpis = api13('GET', '/api/kpi/list?start_date=' . $date . '&end_date=' . $date . '&keyword=YIELD_RATE', null, $token);
    ok13(($kpis['code'] ?? -1) === 0, 'KPI list succeeds');
    ok13((float) ($kpis['data']['list'][0]['current_value'] ?? 0) === 96.0, 'KPI list resolves current yield value');
    ok13(($kpis['data']['list'][0]['status'] ?? '') === 'WARNING', 'KPI compares current value with target and warning threshold');

    $warning = api13('GET', '/api/kpi/list?start_date=' . $date . '&end_date=' . $date . '&status=WARNING', null, $token);
    ok13(($warning['code'] ?? -1) === 0 && ($warning['data']['total'] ?? 0) >= 2, 'KPI status filter returns warning items');

    $invalidPeriod = api13('GET', '/api/stat/yield?start_date=' . $date . '&end_date=' . $date . '&stat_type=9', null, $token);
    ok13(($invalidPeriod['code'] ?? -1) === 422, 'statistics reject invalid period');
    $invalidRange = api13('GET', '/api/stat/yield?start_date=' . $date . '&end_date=2035-03-14', null, $token);
    ok13(($invalidRange['code'] ?? -1) === 422, 'statistics reject reversed date range');
} catch (Throwable $exception) {
    $failure = $exception;
} finally {
    if (isset($pdo)) {
        try {
            $pdo->prepare('UPDATE ' . $prefix . 'quality_stat SET deleted_at=NOW() WHERE stat_date=? AND remark=?')
                ->execute([$date, 'M13 integration test']);
            if ($orderId > 0) {
                $pdo->prepare('UPDATE ' . $prefix . 'defect_record SET deleted_at=NOW() WHERE order_id=? AND deleted_at IS NULL')
                    ->execute([$orderId]);
                $pdo->prepare('UPDATE ' . $prefix . 'inspection_order SET deleted_at=NOW() WHERE id=? AND deleted_at IS NULL')
                    ->execute([$orderId]);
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

fwrite(STDOUT, 'M13 quality dashboard workflow passed: ' . $assertions . ' assertions.' . PHP_EOL);
