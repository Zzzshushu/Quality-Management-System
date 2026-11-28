-- M14 report export permission and menu contract.
-- Reuses qms_file for export task and result registration; no new table or physical FK.
SET NAMES utf8mb4;
USE `qms`;

SET @quality_menu = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='stat:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@quality_menu,`perm_type`=1,`perm_name`='报表导出',
    `path`='/report',`component`='pages/report/index',`icon`='file-excel',
    `sort`=20,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='report:menu:view';

SET @m14_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='report:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@m14_page,`perm_type`=2,`perm_name`='报表导出(异步)',
    `path`='/api/report/export',`component`=NULL,`sort`=10,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='report:export';

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('admin','quality_manager','qe')
  AND p.`perm_code` IN ('report:menu:view','report:export')
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
