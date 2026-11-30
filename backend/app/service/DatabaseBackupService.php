<?php

namespace app\service;

use RuntimeException;
use Throwable;

class DatabaseBackupService
{
    private const MIN_RETENTION_DAYS = 30;

    public function backup(?string $outputDirectory = null, ?string $binary = null): array
    {
        $directory = $this->resolveDirectory($outputDirectory);
        $this->ensureDirectory($directory);
        $binary = trim((string) ($binary ?: env('MYSQLDUMP_BINARY', 'mysqldump')));
        if ($binary === '') {
            throw new RuntimeException('MYSQLDUMP_BINARY is empty');
        }

        $timestamp = date('Ymd_His');
        $target = $directory . DIRECTORY_SEPARATOR . 'qms-' . $timestamp . '.sql.gz';
        $sqlFile = $target . '.tmp.sql';
        $stdoutFile = $target . '.stdout.log';
        $stderrFile = $target . '.stderr.log';
        $connection = (array) config('database.connections.mysql');
        $command = [
            $binary,
            '--single-transaction',
            '--quick',
            '--routines',
            '--triggers',
            '--events',
            '--no-tablespaces',
            '--set-gtid-purged=OFF',
            '--default-character-set=' . ($connection['charset'] ?? 'utf8mb4'),
            '--host=' . ($connection['hostname'] ?? '127.0.0.1'),
            '--port=' . ($connection['hostport'] ?? '3306'),
            '--user=' . ($connection['username'] ?? 'root'),
            '--result-file=' . $sqlFile,
            '--databases',
            (string) ($connection['database'] ?? 'qms'),
        ];

        $previousPassword = getenv('MYSQL_PWD');
        $process = null;
        try {
            $environment = getenv();
            $environment['MYSQL_PWD'] = (string) ($connection['password'] ?? '');
            $process = proc_open($command, [
                0 => ['pipe', 'r'],
                1 => ['file', $stdoutFile, 'w'],
                2 => ['file', $stderrFile, 'w'],
            ], $pipes, $this->appRoot(), $environment);
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start mysqldump');
            }
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            $exitCode = proc_close($process);
            $process = null;
            $error = trim((string) @file_get_contents($stderrFile));
            if ($exitCode !== 0 || !is_file($sqlFile) || filesize($sqlFile) === 0) {
                throw new RuntimeException(
                    'mysqldump failed with exit code ' . $exitCode . ($error !== '' ? ': ' . $error : '')
                );
            }
            $this->gzip($sqlFile, $target);
            $this->appendBinlogPosition($target, $connection);
            @chmod($target, 0600);
            $retentionDays = max(self::MIN_RETENTION_DAYS, (int) env('DB_BACKUP_RETENTION_DAYS', 30));
            $expired = $this->cleanupExpired($directory, $retentionDays);

            return [
                'path' => $target,
                'size' => (int) filesize($target),
                'retention_days' => $retentionDays,
                'pruned' => $expired,
            ];
        } catch (Throwable $exception) {
            @unlink($target);
            throw $exception instanceof RuntimeException
                ? $exception
                : new RuntimeException($exception->getMessage(), 0, $exception);
        } finally {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
            @unlink($sqlFile);
            @unlink($stdoutFile);
            @unlink($stderrFile);
            if ($previousPassword === false) {
                putenv('MYSQL_PWD');
            } else {
                putenv('MYSQL_PWD=' . $previousPassword);
            }
        }
    }

    public function cleanupExpired(string $directory, int $retentionDays, ?int $now = null): int
    {
        $retentionDays = max(self::MIN_RETENTION_DAYS, $retentionDays);
        $cutoff = ($now ?? time()) - ($retentionDays * 86400);
        $pruned = 0;
        foreach (glob($directory . DIRECTORY_SEPARATOR . 'qms-*.sql.gz') ?: [] as $file) {
            if (!is_file($file) || !preg_match('/^qms-\d{8}_\d{6}\.sql\.gz$/', basename($file))) {
                continue;
            }
            if ((int) filemtime($file) < $cutoff && @unlink($file)) {
                $pruned++;
            }
        }
        return $pruned;
    }

    private function resolveDirectory(?string $configured): string
    {
        $configured = trim((string) ($configured ?: env(
            'BACKUP_DIR',
            'storage' . DIRECTORY_SEPARATOR . 'backups' . DIRECTORY_SEPARATOR . 'database'
        )));
        if ($this->isAbsolutePath($configured)) {
            return rtrim($configured, '\\/');
        }
        return $this->appRoot() . trim($configured, '\\/');
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            if (!is_writable($directory)) {
                throw new RuntimeException('Backup directory is not writable: ' . $directory);
            }
            return;
        }
        if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create backup directory: ' . $directory);
        }
    }

    private function gzip(string $source, string $target): void
    {
        $input = fopen($source, 'rb');
        $output = gzopen($target, 'wb9');
        if ($input === false || $output === false) {
            if (is_resource($input)) {
                fclose($input);
            }
            if (is_resource($output)) {
                gzclose($output);
            }
            throw new RuntimeException('Unable to open backup compression streams');
        }
        try {
            while (!feof($input)) {
                $chunk = fread($input, 1048576);
                if ($chunk === false || gzwrite($output, $chunk) === false) {
                    throw new RuntimeException('Backup compression failed');
                }
            }
        } finally {
            fclose($input);
            gzclose($output);
        }
    }

    private function appendBinlogPosition(string $archive, array $connection): void
    {
        $mysql = trim((string) env('MYSQL_BINARY', 'mysql'));
        if ($mysql === '') {
            return;
        }
        $command = [
            $mysql,
            '--host=' . ($connection['hostname'] ?? '127.0.0.1'),
            '--port=' . ($connection['hostport'] ?? '3306'),
            '--user=' . ($connection['username'] ?? 'root'),
            '--batch',
            '--skip-column-names',
            '-e',
            'SHOW MASTER STATUS',
        ];
        $stdoutFile = $archive . '.position.stdout.log';
        $stderrFile = $archive . '.position.stderr.log';
        $process = null;
        try {
            $environment = getenv();
            $environment['MYSQL_PWD'] = (string) ($connection['password'] ?? '');
            $process = proc_open($command, [
                0 => ['pipe', 'r'],
                1 => ['file', $stdoutFile, 'w'],
                2 => ['file', $stderrFile, 'w'],
            ], $pipes, $this->appRoot(), $environment);
            if (!is_resource($process)) {
                return;
            }
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            $exitCode = proc_close($process);
            $process = null;
            if ($exitCode !== 0) {
                return;
            }
            $line = trim((string) @file_get_contents($stdoutFile));
            if ($line === '') {
                return;
            }
            $parts = preg_split('/\s+/', $line);
            $file = $parts[0] ?? '';
            $position = $parts[1] ?? '';
            if ($file === '' || !ctype_digit($position)) {
                return;
            }

            $handle = gzopen($archive, 'rb');
            $output = gzopen($archive . '.positioned', 'wb9');
            if ($handle === false || $output === false) {
                if (is_resource($handle)) {
                    gzclose($handle);
                }
                if (is_resource($output)) {
                    gzclose($output);
                }
                return;
            }
            $inserted = false;
            try {
                while (!gzeof($handle)) {
                    $chunk = gzread($handle, 1048576);
                    if ($chunk === false) {
                        return;
                    }
                    if (!$inserted && strpos($chunk, 'CREATE DATABASE') !== false) {
                        $marker = "-- Binlog position at backup completion: {$file}:{$position}\n";
                        $chunk = $marker . $chunk;
                        $inserted = true;
                    }
                    if (gzwrite($output, $chunk) === false) {
                        return;
                    }
                }
            } finally {
                gzclose($handle);
                gzclose($output);
            }
            if ($inserted && rename($archive . '.positioned', $archive)) {
                return;
            }
            @unlink($archive . '.positioned');
        } finally {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
            @unlink($stdoutFile);
            @unlink($stderrFile);
        }
    }

    private function isAbsolutePath(string $path): bool
    {
        return (bool) preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/]{1,2})/', $path);
    }

    private function appRoot(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
    }
}
