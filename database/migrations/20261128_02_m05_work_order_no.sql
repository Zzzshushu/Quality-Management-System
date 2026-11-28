-- M05 inspection work order number.
-- Adds an optional work order number to the frozen inspection order table.
SET NAMES utf8mb4;
USE `qms`;

SET @column_exists = (
  SELECT COUNT(*)
  FROM information_schema.columns
  WHERE table_schema = DATABASE()
    AND table_name = 'qms_inspection_order'
    AND column_name = 'work_order_no'
);
SET @ddl = IF(
  @column_exists = 0,
  'ALTER TABLE `qms_inspection_order` ADD COLUMN `work_order_no` VARCHAR(64) NULL DEFAULT NULL COMMENT ''工单号'' AFTER `inspection_type`',
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @index_exists = (
  SELECT COUNT(*)
  FROM information_schema.statistics
  WHERE table_schema = DATABASE()
    AND table_name = 'qms_inspection_order'
    AND index_name = 'idx_work_order_no'
);
SET @ddl = IF(
  @index_exists = 0,
  'ALTER TABLE `qms_inspection_order` ADD INDEX `idx_work_order_no` (`work_order_no`)',
  'SELECT 1'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
