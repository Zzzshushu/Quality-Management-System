<?php

namespace app\service;

use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;
use Throwable;

class AttachmentBackupService
{
    private const MIN_RETENTION_DAYS = 30;

    public function backup(?string $outputDirectory = null, ?string $sourceDirectory = null): array
    {
        $directory = $this->resolveDirectory(
            $outputDirectory ?: env('ATTACHMENT_BACKUP_DIR', 'storage/backups/attachments')
        );
        $source = $this->resolveDirectory(
            $sourceDirectory ?: env('ATTACHMENT_SOURCE_DIR', 'public/storage')
        );
        if (!is_dir($source)) {
            throw new RuntimeException('Attachment source directory is missing: ' . $source);
        }
        $this->ensureDirectory($directory);

        $timestamp = date('Ymd_His');
        $target = $directory . DIRECTORY_SEPARATOR . 'attachments-' . $timestamp . '.tar.gz';
        $temporary = $target . '.tmp';
        $command = [
            'tar',
            '-czf',
            $temporary,
            '-C',
            dirname($source),
            basename($source),
        ];

        $process = null;
        try {
            $process = proc_open($command, [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ], $pipes);
            if (!is_resource($process)) {
                throw new RuntimeException('Unable to start attachment backup');
            }
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }
            $stdout = isset($pipes[1]) && is_resource($pipes[1]) ? stream_get_contents($pipes[1]) : '';
            $stderr = isset($pipes[2]) && is_resource($pipes[2]) ? stream_get_contents($pipes[2]) : '';
            if (isset($pipes[1]) && is_resource($pipes[1])) {
                fclose($pipes[1]);
            }
            if (isset($pipes[2]) && is_resource($pipes[2])) {
                fclose($pipes[2]);
            }
            $exitCode = proc_close($process);
            $process = null;
            if ($exitCode !== 0 || !is_file($temporary) || filesize($temporary) === 0) {
                throw new RuntimeException(
                    'Attachment backup failed with exit code ' . $exitCode
                    . ($stderr !== '' ? ': ' . trim((string) $stderr) : '')
                );
            }
            if (!@rename($temporary, $target)) {
                throw new RuntimeException('Unable to finalize attachment backup');
            }
            @chmod($target, 0600);
            $retentionDays = max(self::MIN_RETENTION_DAYS, (int) env('ATTACHMENT_BACKUP_RETENTION_DAYS', 30));
            $pruned = $this->cleanupExpired($directory, $retentionDays);

            return [
                'path' => $target,
                'size' => (int) filesize($target),
                'file_count' => $this->countFiles($source),
                'retention_days' => $retentionDays,
                'pruned' => $pruned,
            ];
        } catch (Throwable $exception) {
            @unlink($temporary);
            throw $exception instanceof RuntimeException
                ? $exception
                : new RuntimeException($exception->getMessage(), 0, $exception);
        } finally {
            if (is_resource($process)) {
                proc_terminate($process);
                proc_close($process);
            }
        }
    }

    public function cleanupExpired(string $directory, int $retentionDays, ?int $now = null): int
    {
        $retentionDays = max(self::MIN_RETENTION_DAYS, $retentionDays);
        $cutoff = ($now ?? time()) - ($retentionDays * 86400);
        $pruned = 0;
        foreach (glob($directory . DIRECTORY_SEPARATOR . 'attachments-*.tar.gz') ?: [] as $file) {
            if (!is_file($file) || !preg_match('/^attachments-\d{8}_\d{6}\.tar\.gz$/', basename($file))) {
                continue;
            }
            if ((int) filemtime($file) < $cutoff && @unlink($file)) {
                $pruned++;
            }
        }
        return $pruned;
    }

    private function countFiles(string $directory): int
    {
        $count = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file instanceof SplFileInfo && $file->isFile()) {
                $count++;
            }
        }
        return $count;
    }

    private function resolveDirectory(?string $configured): string
    {
        $configured = trim((string) ($configured ?: env('ATTACHMENT_BACKUP_DIR', 'storage/backups/attachments')));
        if ((bool) preg_match('/^(?:[A-Za-z]:[\\\\\/]|[\\\\\/]{1,2})/', $configured)) {
            return rtrim($configured, '\\/');
        }
        return $this->appRoot() . trim($configured, '\\/');
    }

    private function ensureDirectory(string $directory): void
    {
        if (is_dir($directory)) {
            if (!is_writable($directory)) {
                throw new RuntimeException('Attachment backup directory is not writable: ' . $directory);
            }
            return;
        }
        if (!mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create attachment backup directory: ' . $directory);
        }
    }

    private function appRoot(): string
    {
        return dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
    }
}
