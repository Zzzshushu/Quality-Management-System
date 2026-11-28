<?php

namespace tests\Unit;

use app\service\DatabaseBackupService;
use PHPUnit\Framework\TestCase;

class DatabaseBackupServiceTest extends TestCase
{
    public function testExpiredBackupsArePrunedAndRecentBackupsAreKept(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qms-backup-test-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($directory, 0700, true));
        $old = $directory . DIRECTORY_SEPARATOR . 'qms-20260101_010101.sql.gz';
        $recent = $directory . DIRECTORY_SEPARATOR . 'qms-20261101_010101.sql.gz';
        $unrelated = $directory . DIRECTORY_SEPARATOR . 'manual.sql.gz';
        file_put_contents($old, 'old');
        file_put_contents($recent, 'recent');
        file_put_contents($unrelated, 'manual');
        touch($old, strtotime('2026-09-01 00:00:00'));
        touch($recent, strtotime('2026-11-20 00:00:00'));

        try {
            $pruned = (new DatabaseBackupService())->cleanupExpired(
                $directory,
                30,
                strtotime('2026-11-28 00:00:00')
            );

            self::assertSame(1, $pruned);
            self::assertFileDoesNotExist($old);
            self::assertFileExists($recent);
            self::assertFileExists($unrelated);
        } finally {
            foreach ([$old, $recent, $unrelated] as $file) {
                @unlink($file);
            }
            @rmdir($directory);
        }
    }

    public function testRetentionCannotDropBelowRequirement(): void
    {
        $directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'qms-backup-test-' . bin2hex(random_bytes(6));
        self::assertTrue(mkdir($directory, 0700, true));
        $recent = $directory . DIRECTORY_SEPARATOR . 'qms-20261120_010101.sql.gz';
        file_put_contents($recent, 'recent');
        touch($recent, strtotime('2026-11-20 00:00:00'));

        try {
            $pruned = (new DatabaseBackupService())->cleanupExpired(
                $directory,
                1,
                strtotime('2026-11-28 00:00:00')
            );
            self::assertSame(0, $pruned);
            self::assertFileExists($recent);
        } finally {
            @unlink($recent);
            @rmdir($directory);
        }
    }
}
