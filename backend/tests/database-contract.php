<?php

require __DIR__ . '/bootstrap.php';

use think\facade\Db;

$assertions = 0;
$assert = static function (bool $condition, string $message, mixed $actual = null) use (&$assertions): void {
    $assertions++;
    if (!$condition) {
        $detail = $actual === null ? '' : ' Actual: ' . json_encode($actual, JSON_UNESCAPED_UNICODE);
        throw new RuntimeException($message . $detail);
    }
    fwrite(STDOUT, 'PASS ' . $message . PHP_EOL);
};

$connection = Db::connect();
$tables = $connection->query(
    "SELECT TABLE_NAME AS table_name, ENGINE AS engine, TABLE_COLLATION AS table_collation
     FROM information_schema.TABLES
     WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME LIKE 'qms\\_%'
     ORDER BY TABLE_NAME"
);
$tableNames = array_column($tables, 'table_name');

$assert(count($tableNames) === 41, 'database contains exactly 41 qms_ business tables', count($tableNames));
$assert(
    array_values(array_diff(array_column($tables, 'engine'), ['InnoDB'])) === [],
    'all qms_ tables use InnoDB',
    array_values(array_diff(array_column($tables, 'engine'), ['InnoDB']))
);
$assert(
    array_values(array_filter(
        array_column($tables, 'table_collation'),
        static fn (?string $collation): bool => $collation === null || !str_starts_with($collation, 'utf8mb4_')
    )) === [],
    'all qms_ tables use utf8mb4 collation'
);

$foreignKeys = $connection->query(
    "SELECT CONSTRAINT_NAME AS constraint_name
     FROM information_schema.REFERENTIAL_CONSTRAINTS
     WHERE CONSTRAINT_SCHEMA = DATABASE()"
);
$assert(count($foreignKeys) === 0, 'database has zero physical foreign keys', count($foreignKeys));

$floatingColumns = $connection->query(
    "SELECT TABLE_NAME AS table_name, COLUMN_NAME AS column_name, DATA_TYPE AS data_type
     FROM information_schema.COLUMNS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME LIKE 'qms\\_%'
       AND DATA_TYPE IN ('float', 'double')"
);
$assert(count($floatingColumns) === 0, 'database has zero FLOAT/DOUBLE columns', $floatingColumns);

$auditMissing = $connection->query(
    "SELECT t.TABLE_NAME AS table_name
     FROM information_schema.TABLES t
     WHERE t.TABLE_SCHEMA = DATABASE()
       AND t.TABLE_NAME LIKE 'qms\\_%'
       AND (
         SELECT COUNT(*)
         FROM information_schema.COLUMNS c
         WHERE c.TABLE_SCHEMA = t.TABLE_SCHEMA
           AND c.TABLE_NAME = t.TABLE_NAME
           AND c.COLUMN_NAME IN ('created_at', 'updated_at', 'deleted_at')
       ) < 3"
);
$assert(count($auditMissing) === 0, 'all qms_ tables contain standard audit timestamps', $auditMissing);

$userCount = (int) $connection->table('qms_user')->whereNull('deleted_at')->count();
$assert($userCount > 0, 'initialized users are present', $userCount);

echo "Database contract test passed: {$assertions} assertions, " . count($tableNames) . " tables.\n";
