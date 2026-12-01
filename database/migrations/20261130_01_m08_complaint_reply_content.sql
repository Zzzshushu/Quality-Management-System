-- Keep customer replies separate from internal complaint notes.
USE `qms`;

SET @ddl = IF(
  EXISTS (
    SELECT 1 FROM information_schema.columns
    WHERE table_schema = DATABASE() AND table_name = 'qms_complaint'
      AND column_name = 'reply_content'
  ),
  'SELECT 1',
  'ALTER TABLE `qms_complaint` ADD COLUMN `reply_content` VARCHAR(255) NULL DEFAULT NULL COMMENT ''客户回复内容'' AFTER `remark`'
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;
