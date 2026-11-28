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
        } finally {
            @unlink($path);
        }
    }

    public function testRejectsBackupWithForeignKey(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'qms-backup-verify-') . '.sql.gz';
        $sql = "CREATE DATABASE `qms`;\nCREATE TABLE `qms_user` (`id` BIGINT PRIMARY KEY);\n";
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
