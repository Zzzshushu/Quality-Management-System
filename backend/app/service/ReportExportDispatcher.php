<?php

namespace app\service;

use think\facade\Log;
use Throwable;

class ReportExportDispatcher
{
    public function dispatch(int $fileId): bool
    {
        if (!function_exists('proc_open')) {
            return false;
        }

        $root = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR;
        $logDirectory = $root . 'runtime' . DIRECTORY_SEPARATOR . 'log';
        if (!is_dir($logDirectory) && !mkdir($logDirectory, 0755, true) && !is_dir($logDirectory)) {
            return false;
        }
        $command = [
            PHP_BINARY,
            $root . 'think',
            'qms:report:export',
            (string) $fileId,
        ];

        try {
            $process = proc_open($command, [
                0 => ['pipe', 'r'],
                1 => ['file', $logDirectory . DIRECTORY_SEPARATOR . 'report-export.out.log', 'a'],
                2 => ['file', $logDirectory . DIRECTORY_SEPARATOR . 'report-export.err.log', 'a'],
            ], $pipes, $root);
            if (!is_resource($process)) {
                return false;
            }
            if (isset($pipes[0]) && is_resource($pipes[0])) {
                fclose($pipes[0]);
            }

            return true;
        } catch (Throwable $exception) {
            Log::warning('Report export dispatch failed: ' . $exception->getMessage(), ['file_id' => $fileId]);
            return false;
        }
    }
}
