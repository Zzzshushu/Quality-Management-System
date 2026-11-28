-- Store the full XLSX MIME type used by M14 report exports.
SET NAMES utf8mb4;
USE `qms`;

SET @mime_type_length = (
  SELECT CHARACTER_MAXIMUM_LENGTH
  FROM information_schema.columns
  WHERE table_schema = DATABASE()
    AND table_name = 'qms_file'
    AND column_name = 'mime_type'
);
SET @ddl = IF(
  @mime_type_length >= 128,
  'SELECT 1',
  'ALTER TABLE `qms_file` MODIFY COLUMN `mime_type` VARCHAR(128) NULL DEFAULT NULL COMMENT ''MIME'''
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
