-- M11 NPI page permissions, code rule and role grants.
-- Reuses qms_npi_project and adds no physical foreign keys.
SET NAMES utf8mb4;
USE `qms`;

INSERT INTO `qms_code_rule`
  (`rule_code`, `prefix`, `date_pattern`, `seq_len`, `current_seq`, `reset_type`, `remark`)
VALUES
  ('NPI', 'NPI', 'Ymd', 3, 0, 1, 'NPI 项目编号')
ON DUPLICATE KEY UPDATE
  `prefix`=VALUES(`prefix`),`date_pattern`=VALUES(`date_pattern`),
  `seq_len`=VALUES(`seq_len`),`reset_type`=VALUES(`reset_type`),
  `remark`=VALUES(`remark`),`deleted_at`=NULL;

SET @m11 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='npi:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=0,`perm_type`=1,`perm_name`='NPI',
    `path`='/npi',`component`='pages/npi/index',`icon`='project',
    `sort`=110,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='npi:menu:view';

UPDATE `qms_permission`
SET `parent_id`=@m11,`perm_type`=1,`perm_name`='NPI 项目管理',
    `path`='/npi',`component`='pages/npi/index',`sort`=10,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='npi:list';

SET @m11_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='npi:list' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@m11_page,`perm_type`=2,`perm_name`='NPI 项目/阶段保存',
    `path`='/api/npi/save',`component`=NULL,`sort`=11,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='npi:save';

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('quality_manager','qe')
  AND p.`perm_code` IN ('npi:list','npi:save')
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
