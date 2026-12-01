<?php

namespace app\service;

use RuntimeException;

class BackupVerificationService
{
    private const REQUIRED_TABLE_PATTERN = '/CREATE\s+TABLE\s+`qms_user`/i';
    private const FOREIGN_KEY_PATTERN = '/\bFOREIGN\s+KEY\b/i';
    private const SOURCE_DATA_PATTERN = '/^\h*(?:--\h*)?CHANGE\h+(?:MASTER\h+TO|REPLICATION\h+SOURCE\h+TO)\h+(?:MASTER|SOURCE)_LOG_FILE\h*=\h*[\'"]([^\'"]+)[\'"]\h*,\h*(?:MASTER|SOURCE)_LOG_POS\h*=\h*(\d+)\h*;/im';

    public static function snapshotPosition(string $sql): ?array
    {
        return preg_match(self::SOURCE_DATA_PATTERN, $sql, $matches) && (int) $matches[2] > 0
            ? [$matches[1], (int) $matches[2]]
            : null;
    }

    public function verifyDatabase(string $path): array
    {
        if (!is_file($path)) {
            throw new RuntimeException('Backup file is missing: ' . $path);
        }
        $handle = @gzopen($path, 'rb');
        if ($handle === false) {
            throw new RuntimeException('Unable to open gzip backup: ' . $path);
        }

        $tables = 0;
        $hasDatabase = false;
        $hasUserTable = false;
        $foreignKeys = 0;
        $hasInsert = false;
        $logFile = null;
        $logPosition = null;
        try {
            while (!gzeof($handle)) {
                $chunk = gzread($handle, 1048576);
                if ($chunk === false) {
                    throw new RuntimeException('Unable to read gzip backup: ' . $path);
                }
                $tables += preg_match_all('/CREATE\s+TABLE\s+`/i', $chunk);
                $hasDatabase = $hasDatabase || (bool) preg_match('/CREATE\s+DATABASE/i', $chunk);
                $hasUserTable = $hasUserTable || (bool) preg_match(self::REQUIRED_TABLE_PATTERN, $chunk);
                $foreignKeys += preg_match_all(self::FOREIGN_KEY_PATTERN, $chunk);
                $hasInsert = $hasInsert || (bool) preg_match('/INSERT\s+INTO\s+`/i', $chunk);
                if ($logFile === null) {
                    [$logFile, $logPosition] = self::snapshotPosition($chunk) ?? [null, null];
                }
            }
        } finally {
            gzclose($handle);
        }

        $checks = [
            'database_statement' => $hasDatabase,
            'user_table' => $hasUserTable,
            'table_count' => $tables >= 41,
            'no_physical_foreign_keys' => $foreignKeys === 0,
            'contains_initial_data' => $hasInsert,
            'binlog_position' => $logFile !== null && $logPosition !== null && $logPosition > 0,
        ];

        return [
            'path' => $path,
            'tables' => $tables,
            'foreign_keys' => $foreignKeys,
            'binlog_file' => $logFile,
            'binlog_position' => $logPosition,
            'checks' => $checks,
            'ok' => !in_array(false, $checks, true),
        ];
    }
}
