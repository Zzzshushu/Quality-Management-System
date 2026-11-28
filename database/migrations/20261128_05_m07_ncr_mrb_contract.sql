-- M07 NCR/MRB page permissions and role grants.
-- CAPA remains owned by development B and is not modified by this migration.
SET NAMES utf8mb4;
USE `qms`;

SET @m07 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='ncr:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=0,`perm_type`=1,`perm_name`='不合格与处置',
    `path`='/ncr',`component`='pages/ncr/index',`icon`='warning',
    `sort`=70,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='ncr:menu:view';

UPDATE `qms_permission`
SET `parent_id`=@m07,`perm_type`=1,`perm_name`='NCR 与 MRB 处置',
    `path`='/ncr',`component`='pages/ncr/index',`sort`=10,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='ncr:list';

SET @m07_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='ncr:list' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@m07_page,`perm_type`=2,`perm_name`='MRB 评审提交',
    `path`='/api/ncr/mrb',`component`=NULL,`sort`=11,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='ncr:mrb';

UPDATE `qms_permission`
SET `parent_id`=@m07_page,`perm_type`=2,`perm_name`='处置执行',
    `path`='/api/ncr/dispose',`component`=NULL,`sort`=12,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='ncr:dispose';

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('quality_manager','qe')
  AND p.`perm_code` IN ('ncr:list','ncr:mrb','ncr:dispose')
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('iqc','ipqc','fqc_oqc')
  AND p.`perm_code`='ncr:list'
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
