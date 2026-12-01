<?php

namespace tests\Unit;

use app\service\BackupVerificationService;
use PHPUnit\Framework\TestCase;

class BackupVerificationServiceTest extends TestCase
{
    public function testVerifiesCompressedDatabaseBackup(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'qms-backup-verify-') . '.sql.gz';
        $sql = "CREATE DATABASE `qms`;\nUSE `qms`;\n"
            . "-- CHANGE REPLICATION SOURCE TO SOURCE_LOG_FILE='mysql-bin.000001', SOURCE_LOG_POS=4;\n"
            . "CREATE TABLE `qms_user` (`id` BIGINT UNSIGNED NOT NULL PRIMARY KEY);\n"
            . "CREATE TABLE `qms_role` (`id` BIGINT UNSIGNED NOT NULL PRIMARY KEY);\n"
            . "INSERT INTO `qms_user` (`id`) VALUES (1);\n";
        for ($index = 3; $index <= 41; $index++) {
            $sql .= 'CREATE TABLE `qms_table_' . $index . '` (`id` BIGINT UNSIGNED NOT NULL PRIMARY KEY);' . "\n";
        }

        $handle = gzopen($path, 'wb9');
        self::assertNotFalse($handle);
        gzwrite($handle, $sql);
        gzclose($handle);

        try {
            $result = (new BackupVerificationService())->verifyDatabase($path);
            self::assertTrue($result['ok']);
            self::assertSame(41, $result['tables']);
            self::assertSame(0, $result['foreign_keys']);
            self::assertTrue($result['checks']['contains_initial_data']);
            self::assertTrue($result['checks']['binlog_position']);
            self::assertSame('mysql-bin.000001', $result['binlog_file']);
            self::assertSame(4, $result['binlog_position']);
        } finally {
            @unlink($path);
        }
    }

    public function testBackupCompletionMarkerIsNotASnapshotPosition(): void
    {
        self::assertNull(BackupVerificationService::snapshotPosition(
            "-- Binlog position at backup completion: mysql-bin.000001:900\n"
        ));
    }

    public function testRejectsBackupWithForeignKey(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'qms-backup-verify-') . '.sql.gz';
        $sql = "CREATE DATABASE `qms`;\nCHANGE MASTER TO MASTER_LOG_FILE='mysql-bin.000001', MASTER_LOG_POS=4;\nCREATE TABLE `qms_user` (`id` BIGINT PRIMARY KEY);\n";
        $sql .= "ALTER TABLE `qms_user` ADD CONSTRAINT `fk_test` FOREIGN KEY (`id`) REFERENCES `qms_role` (`id`);\n";
        for ($index = 2; $index <= 41; $index++) {
            $sql .= 'CREATE TABLE `qms_table_' . $index . '` (`id` BIGINT PRIMARY KEY);' . "\n";
        }
        $handle = gzopen($path, 'wb9');
        self::assertNotFalse($handle);
        gzwrite($handle, $sql);
        gzclose($handle);

        try {
            $result = (new BackupVerificationService())->verifyDatabase($path);
            self::assertFalse($result['ok']);
            self::assertFalse($result['checks']['no_physical_foreign_keys']);
        } finally {
            @unlink($path);
        }
    }
}
