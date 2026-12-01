USE `qms`;

SET @ddl = IF(
  EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'qms_document'
      AND column_name = 'npi_project_id'
  ),
  'SELECT 1',
  'ALTER TABLE `qms_document` ADD COLUMN `npi_project_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT ''关联 NPI 项目 ID'''
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

SET @ddl = IF(
  EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'qms_audit_record'
      AND column_name = 'npi_project_id'
  ),
  'SELECT 1',
  'ALTER TABLE `qms_audit_record` ADD COLUMN `npi_project_id` BIGINT UNSIGNED NULL DEFAULT NULL COMMENT ''关联 NPI 项目 ID'''
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
