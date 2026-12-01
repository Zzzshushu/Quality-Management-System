<?php

/**
 * QMS 自动化测试编排器。
 *
 * 用例定义保存在 qa-suite.json，用例与执行结果写入独立 qms_qa 数据库。
 */

declare(strict_types=1);

$options = getopt('', ['suite::', 'case::', 'dry-run', 'db::', 'help']);
if (isset($options['help'])) {
    echo <<<'TEXT'
Usage:
  php tests/qa/run-qa-suite.php [--suite=path] [--case=QA-M01-001] [--dry-run] [--db=qms_qa]

Exit codes:
  0  all executed cases passed
  1  at least one case failed
  2  runner/configuration error
TEXT;
    exit(0);
}

$backendRoot = dirname(__DIR__, 2);
$projectRoot = dirname($backendRoot);
$suitePath = (string) ($options['suite'] ?? __DIR__ . '/qa-suite.json');
$onlyCase = isset($options['case']) ? (string) $options['case'] : null;
$dryRun = array_key_exists('dry-run', $options);
$databaseName = (string) ($options['db'] ?? '');

if (!is_file($suitePath)) {
    fwrite(STDERR, "Suite file not found: {$suitePath}\n");
    exit(2);
}

$suite = json_decode((string) file_get_contents($suitePath), true, 512, JSON_THROW_ON_ERROR);
$cases = $suite['cases'] ?? null;
if (!is_array($cases) || $cases === []) {
    fwrite(STDERR, "Suite file has no cases.\n");
    exit(2);
}
if ($onlyCase !== null) {
    $cases = array_values(array_filter(
        $cases,
        static fn (array $case): bool => ($case['case_no'] ?? '') === $onlyCase
    ));
    if ($cases === []) {
        fwrite(STDERR, "Case not found: {$onlyCase}\n");
        exit(2);
    }
}

if ($dryRun) {
    foreach ($cases as $case) {
        printf("%s %s\n", $case['case_no'], $case['scenario']);
    }
    printf("QA suite loaded: %d cases. No database or commands used.\n", count($cases));
    exit(0);
}

/**
 * 读取 ThinkPHP .env，避免在测试代码中重复保存数据库口令。
 *
 * @return array<string, string>
 */
function readDotEnv(string $file): array
{
    if (!is_file($file)) {
        throw new RuntimeException("Environment file not found: {$file}");
    }

    $values = [];
    foreach (file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#')) {
            continue;
        }
        $parts = explode('=', $line, 2);
        if (count($parts) !== 2) {
            continue;
        }
        $key = trim($parts[0]);
        $value = trim($parts[1]);
        if (
            strlen($value) >= 2
            && (($value[0] === '"' && $value[-1] === '"') || ($value[0] === "'" && $value[-1] === "'"))
        ) {
            $value = substr($value, 1, -1);
        }
        $values[$key] = $value;
    }

    return $values;
}

/**
 * @return array{0: string, 1: int}
 */
function runSimpleCommand(array $command, string $cwd, int $timeoutSeconds = 15): array
{
    $temporary = tmpfile();
    if ($temporary === false) {
        return ['', -1];
    }
    $process = proc_open(
        $command,
        [
            0 => ['file', 'NUL', 'r'],
            1 => $temporary,
            2 => $temporary,
        ],
        $pipes,
        $cwd
    );
    if (!is_resource($process)) {
        fclose($temporary);
        return ['', -1];
    }

    $started = microtime(true);
    $exitCode = -1;
    while (true) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }
        if (microtime(true) - $started > $timeoutSeconds) {
            proc_terminate($process);
            break;
        }
        usleep(100000);
    }
    proc_close($process);
    rewind($temporary);
    $output = stream_get_contents($temporary) ?: '';
    fclose($temporary);

    return [$output, $exitCode];
}

/**
 * @return array{
 *   exit_code: int,
 *   stdout: string,
 *   stderr: string,
 *   duration_ms: int,
 *   timed_out: bool
 * }
 */
function executeCase(array $command, string $cwd, int $timeoutSeconds, array $environment): array
{
    $stdoutFile = tmpfile();
    $stderrFile = tmpfile();
    if ($stdoutFile === false || $stderrFile === false) {
        throw new RuntimeException('Unable to allocate temporary output files.');
    }

    $startedAt = hrtime(true);
    $process = proc_open(
        $command,
        [
            0 => ['file', 'NUL', 'r'],
            1 => $stdoutFile,
            2 => $stderrFile,
        ],
        $pipes,
        $cwd,
        $environment
    );
    if (!is_resource($process)) {
        fclose($stdoutFile);
        fclose($stderrFile);
        throw new RuntimeException('Unable to start test process.');
    }

    $started = microtime(true);
    $timedOut = false;
    $exitCode = -1;
    while (true) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            $exitCode = (int) $status['exitcode'];
            break;
        }
        if (microtime(true) - $started > $timeoutSeconds) {
            $timedOut = true;
            proc_terminate($process);
            usleep(200000);
            $status = proc_get_status($process);
            $exitCode = (int) $status['exitcode'];
            break;
        }
        usleep(100000);
    }

    $durationMs = (int) round((hrtime(true) - $startedAt) / 1000000);
    proc_close($process);
    rewind($stdoutFile);
    rewind($stderrFile);
    $stdout = stream_get_contents($stdoutFile) ?: '';
    $stderr = stream_get_contents($stderrFile) ?: '';
    fclose($stdoutFile);
    fclose($stderrFile);

    return [
        'exit_code' => $exitCode,
        'stdout' => $stdout,
        'stderr' => $stderr,
        'duration_ms' => $durationMs,
        'timed_out' => $timedOut,
    ];
}

/**
 * @param array<int, string> $command
 * @return array<int, string>
 */
function resolveCommand(array $command, array $tokens): array
{
    return array_map(
        static fn (string $part): string => strtr($part, $tokens),
        $command
    );
}

function truncateDatabaseText(string $text, int $limit = 1048576): string
{
    if (strlen($text) <= $limit) {
        return $text;
    }

    return substr($text, 0, $limit) . "\n...[output truncated by QMS QA runner]";
}

function executablePath(string $candidate): ?string
{
    return is_file($candidate) ? $candidate : null;
}

function detectGit(array $environment): array
{
    $gitCandidates = [
        $environment['QMS_GIT_BINARY'] ?? '',
        'git',
    ];
    foreach ($gitCandidates as $candidate) {
        if ($candidate === '') {
            continue;
        }
        [$branch, $branchCode] = runSimpleCommand([$candidate, 'rev-parse', '--abbrev-ref', 'HEAD'], dirname(__DIR__, 3));
        if ($branchCode !== 0) {
            continue;
        }
        [$commit, $commitCode] = runSimpleCommand([$candidate, 'rev-parse', '--short=12', 'HEAD'], dirname(__DIR__, 3));
        if ($commitCode === 0) {
            return [trim($branch), trim($commit)];
        }
    }

    return [null, null];
}

try {
    $dotEnv = readDotEnv($backendRoot . '/.env');
    $host = $dotEnv['DB_HOST'] ?? '127.0.0.1';
    $businessDatabase = $dotEnv['DB_NAME'] ?? '';
    $qaKey = $dotEnv['QMS_QA_KEY'] ?? '';
    if (!in_array($host, ['127.0.0.1', 'localhost'], true)
        || !preg_match('/^qms_test(?:_[a-z0-9]+)?$/D', $businessDatabase)
        || strlen($qaKey) < 32) {
        throw new RuntimeException('Use a local qms_test database and set QMS_QA_KEY to at least 32 characters.');
    }
    $apiBase = rtrim(getenv('API_BASE_URL') ?: 'http://127.0.0.1:8000', '/');
    if (!preg_match('~^http://127\.0\.0\.1(?::([0-9]{1,5}))?$~D', $apiBase, $port)
        || (isset($port[1]) && ((int) $port[1] < 1 || (int) $port[1] > 65535))) {
        throw new RuntimeException('Use an HTTP API address on 127.0.0.1 for the isolated suite.');
    }
    $databaseName = $databaseName !== '' ? $databaseName : (string) ($suite['database'] ?? 'qms_qa');
    if (!preg_match('/^qms_(qa|test)(?:_[a-z0-9]+)?$/', $databaseName)) {
        throw new RuntimeException('QA database name must start with qms_qa or qms_test: ' . $databaseName);
    }
    if ($databaseName === $businessDatabase) {
        throw new RuntimeException('QA results and business test data must use separate databases.');
    }

    $dsnServer = sprintf(
        'mysql:host=%s;port=%s;charset=utf8mb4',
        $dotEnv['DB_HOST'] ?? '127.0.0.1',
        $dotEnv['DB_PORT'] ?? '3306'
    );
    $pdo = new PDO(
        $dsnServer,
        $dotEnv['DB_USER'] ?? 'root',
        $dotEnv['DB_PASSWORD'] ?? '',
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]
    );
    $pdo->exec("USE `{$businessDatabase}`");
    $identity = (string) $pdo->query("SELECT CONCAT(@@server_uuid, ':', DATABASE())")->fetchColumn();
    $nonce = bin2hex(random_bytes(16));
    $context = stream_context_create(['http' => [
        'header' => "X-QMS-QA-Nonce: {$nonce}\r\n",
        'timeout' => 5,
        'follow_location' => 0,
    ]]);
    $health = json_decode((string) @file_get_contents($apiBase . '/api/health', false, $context), true);
    if (!hash_equals(hash_hmac('sha256', $nonce . ':' . $identity, $qaKey), (string) ($health['data']['qa_proof'] ?? ''))) {
        throw new RuntimeException('The API was not verified against the configured business test database.');
    }
    $pdo->exec(
        "CREATE DATABASE IF NOT EXISTS `{$databaseName}`
         DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci"
    );
    $pdo->exec("USE `{$databaseName}`");

    $schemaSql = (string) file_get_contents(__DIR__ . '/schema.sql');
    foreach (preg_split('/;\s*(?:\r?\n|$)/', $schemaSql) ?: [] as $statement) {
        if (trim($statement) !== '') {
            $pdo->exec($statement);
        }
    }

    $seedStatement = $pdo->prepare(
        'INSERT INTO qms_qa_test_case (
            case_no, module_code, module_name, scenario, test_type, priority,
            preconditions, steps, expected_result, automation_command, script_path,
            enabled, created_at, updated_at
         ) VALUES (
            :case_no, :module_code, :module_name, :scenario, :test_type, :priority,
            :preconditions, :steps, :expected_result, :automation_command, :script_path,
            1, NOW(), NOW()
         ) ON DUPLICATE KEY UPDATE
            module_code = VALUES(module_code),
            module_name = VALUES(module_name),
            scenario = VALUES(scenario),
            test_type = VALUES(test_type),
            priority = VALUES(priority),
            preconditions = VALUES(preconditions),
            steps = VALUES(steps),
            expected_result = VALUES(expected_result),
            automation_command = VALUES(automation_command),
            script_path = VALUES(script_path),
            enabled = 1,
            updated_at = NOW(),
            deleted_at = NULL'
    );
    foreach ($cases as $case) {
        $seedStatement->execute([
            'case_no' => $case['case_no'],
            'module_code' => $case['module_code'],
            'module_name' => $case['module_name'],
            'scenario' => $case['scenario'],
            'test_type' => $case['test_type'],
            'priority' => $case['priority'],
            'preconditions' => json_encode($case['preconditions'] ?? [], JSON_UNESCAPED_UNICODE),
            'steps' => json_encode($case['steps'] ?? [], JSON_UNESCAPED_UNICODE),
            'expected_result' => $case['expected_result'],
            'automation_command' => json_encode($case['command'] ?? [], JSON_UNESCAPED_UNICODE),
            'script_path' => $case['script_path'] ?? null,
        ]);
    }

    $php = executablePath($dotEnv['QMS_PHP_BINARY'] ?? '')
        ?? executablePath(PHP_BINARY)
        ?? PHP_BINARY;
    $node = executablePath($dotEnv['QMS_NODE_BINARY'] ?? '')
        ?? 'C:\\Users\\ZhaoPin\\Documents\\Codex\\tools\\node-v20.20.2-win-x64\\node.exe';
    $npmCli = executablePath($dotEnv['QMS_NPM_CLI'] ?? '')
        ?? 'C:\\Users\\ZhaoPin\\Documents\\Codex\\tools\\node-v20.20.2-win-x64\\node_modules\\npm\\bin\\npm-cli.js';
    $tokens = [
        '{php}' => $php,
        '{node}' => $node,
        '{npm_cli}' => $npmCli,
        '{backend}' => $backendRoot,
        '{frontend}' => $projectRoot . '/frontend',
        '{project_root}' => $projectRoot,
    ];

    $environment = getenv();
    if (!is_array($environment)) {
        $environment = [];
    }
    $environment['API_BASE_URL'] = $apiBase;
    $environment['SMOKE_USERNAME'] = $environment['SMOKE_USERNAME'] ?? 'admin';
    $environment['SMOKE_PASSWORD'] = $environment['SMOKE_PASSWORD'] ?? 'Admin@123456';
    $environment['PERF_USERNAME'] = $environment['PERF_USERNAME'] ?? 'admin';
    $environment['PERF_PASSWORD'] = $environment['PERF_PASSWORD'] ?? 'Admin@123456';
    $pathKey = 'Path';
    foreach (array_keys($environment) as $environmentKey) {
        if (strtolower((string) $environmentKey) === 'path') {
            $pathKey = (string) $environmentKey;
            break;
        }
    }
    $environment[$pathKey] = dirname($node)
        . PATH_SEPARATOR
        . ($environment[$pathKey] ?? '');

    [$gitBranch, $gitCommit] = detectGit($environment);
    $runNo = 'QA-' . date('Ymd-His') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
    $pdo->prepare(
        'INSERT INTO qms_qa_test_run (
            run_no, environment, git_branch, git_commit, status, total_count,
            passed_count, failed_count, skipped_count, started_at, created_at, updated_at
         ) VALUES (
            :run_no, :environment, :git_branch, :git_commit, "running", :total_count,
            0, 0, 0, NOW(), NOW(), NOW()
         )'
    )->execute([
        'run_no' => $runNo,
        'environment' => 'local/dev',
        'git_branch' => $gitBranch,
        'git_commit' => $gitCommit,
        'total_count' => count($cases),
    ]);
    $runId = (int) $pdo->lastInsertId();

    $caseIdStatement = $pdo->prepare('SELECT id FROM qms_qa_test_case WHERE case_no = :case_no');
    $itemStatement = $pdo->prepare(
        'INSERT INTO qms_qa_test_run_item (
            run_id, case_id, case_no, command, expected_exit_code, actual_exit_code,
            status, duration_ms, stdout, stderr, failure_reason, started_at, finished_at,
            created_at, updated_at
         ) VALUES (
            :run_id, :case_id, :case_no, :command, :expected_exit_code, :actual_exit_code,
            :status, :duration_ms, :stdout, :stderr, :failure_reason, :started_at, :finished_at,
            NOW(), NOW()
         )'
    );

    $passed = 0;
    $failed = 0;
    $skipped = 0;
    printf("QMS QA run %s: %d cases\n", $runNo, count($cases));

    foreach ($cases as $case) {
        $command = resolveCommand($case['command'], $tokens);
        $cwd = strtr((string) ($case['cwd'] ?? $projectRoot), $tokens);
        $caseStartedAt = date('Y-m-d H:i:s');
        $expected = $case['expected'] ?? ['exit_codes' => [0]];
        $expectedExitCodes = array_map('intval', $expected['exit_codes'] ?? [0]);
        $status = 'failed';
        $result = null;
        $failureReason = null;

        if (
            !is_dir($cwd)
            || !is_file($command[0])
            || (str_ends_with($command[0], '.js') && !is_file($command[0]))
        ) {
            $status = 'skipped';
            $skipped++;
            $failureReason = 'Executable or working directory is unavailable.';
            $result = [
                'exit_code' => null,
                'stdout' => '',
                'stderr' => '',
                'duration_ms' => 0,
            ];
        } else {
            printf("[RUN ] %-14s %s\n", $case['case_no'], $case['scenario']);
            try {
                $result = executeCase(
                    $command,
                    $cwd,
                    max(10, (int) ($case['timeout_seconds'] ?? 300)),
                    $environment
                );
                $combinedOutput = $result['stdout'] . "\n" . $result['stderr'];
                $outputMatches = true;
                foreach ($expected['output_contains'] ?? [] as $needle) {
                    if (!str_contains($combinedOutput, (string) $needle)) {
                        $outputMatches = false;
                        $failureReason = 'Expected output was not found: ' . $needle;
                        break;
                    }
                }
                if ($result['timed_out']) {
                    $status = 'timeout';
                    $failureReason = 'Command exceeded timeout.';
                } elseif (in_array((int) $result['exit_code'], $expectedExitCodes, true) && $outputMatches) {
                    $status = 'passed';
                    $passed++;
                } else {
                    $status = 'failed';
                    $failureReason = $failureReason
                        ?? sprintf(
                            'Exit code %d not in expected [%s].',
                            (int) $result['exit_code'],
                            implode(',', $expectedExitCodes)
                        );
                }
            } catch (Throwable $exception) {
                $status = 'failed';
                $failureReason = $exception->getMessage();
                $result = [
                    'exit_code' => null,
                    'stdout' => '',
                    'stderr' => $exception->getMessage(),
                    'duration_ms' => 0,
                ];
            }

            if ($status !== 'passed') {
                $failed++;
            }
        }

        $caseIdStatement->execute(['case_no' => $case['case_no']]);
        $caseId = (int) $caseIdStatement->fetchColumn();
        $itemStatement->execute([
            'run_id' => $runId,
            'case_id' => $caseId,
            'case_no' => $case['case_no'],
            'command' => json_encode($command, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'expected_exit_code' => implode(',', $expectedExitCodes),
            'actual_exit_code' => $result['exit_code'],
            'status' => $status,
            'duration_ms' => $result['duration_ms'],
            'stdout' => truncateDatabaseText($result['stdout']),
            'stderr' => truncateDatabaseText($result['stderr']),
            'failure_reason' => $failureReason,
            'started_at' => $caseStartedAt,
            'finished_at' => date('Y-m-d H:i:s'),
        ]);

        printf(
            "[%s] %-14s %sms%s\n",
            strtoupper($status),
            $case['case_no'],
            $result['duration_ms'],
            $failureReason === null ? '' : ' - ' . $failureReason
        );
    }

    $runStatus = $failed === 0 ? 'passed' : 'failed';
    $pdo->prepare(
        'UPDATE qms_qa_test_run
         SET status = :status, passed_count = :passed_count, failed_count = :failed_count,
             skipped_count = :skipped_count, finished_at = NOW(), updated_at = NOW()
         WHERE id = :id'
    )->execute([
        'status' => $runStatus,
        'passed_count' => $passed,
        'failed_count' => $failed,
        'skipped_count' => $skipped,
        'id' => $runId,
    ]);

    printf(
        "\nResult: %s | total=%d passed=%d failed=%d skipped=%d | db=%s run=%s\n",
        strtoupper($runStatus),
        count($cases),
        $passed,
        $failed,
        $skipped,
        $databaseName,
        $runNo
    );
    exit($failed === 0 ? 0 : 1);
} catch (Throwable $exception) {
    fwrite(STDERR, 'QA runner error: ' . $exception->getMessage() . PHP_EOL);
    exit(2);
}
