-- M08 complaint, 8D and CAPA page permissions and role grants.
-- This script is idempotent and does not alter frozen business tables.
SET NAMES utf8mb4;
USE `qms`;

SET @m08 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='cmp:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=0,`perm_type`=1,`perm_name`='客诉与 8D/CAPA',
    `path`='/complaint',`component`='pages/complaint/index',`icon`='message',
    `sort`=80,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='cmp:menu:view';

UPDATE `qms_permission`
SET `parent_id`=@m08,`perm_type`=1,`perm_name`='客诉与 8D/CAPA',
    `path`='/complaint',`component`='pages/complaint/index',
    `sort`=10,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='cmp:list';

SET @m08_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='cmp:list' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@m08_page,`perm_type`=2,`perm_name`='客诉登记',
    `path`='/api/complaint/save',`component`=NULL,`sort`=11,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='cmp:save';

UPDATE `qms_permission`
SET `parent_id`=@m08_page,`perm_type`=2,`perm_name`='客诉回复',
    `path`='/api/complaint/reply',`component`=NULL,`sort`=12,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='cmp:reply';

UPDATE `qms_permission`
SET `parent_id`=@m08_page,`perm_type`=2,`perm_name`='8D 报告列表',
    `path`='/api/8d/list',`component`=NULL,`sort`=13,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='d8:list';

UPDATE `qms_permission`
SET `parent_id`=@m08_page,`perm_type`=2,`perm_name`='8D 报告保存(D1-D8)',
    `path`='/api/8d/save',`component`=NULL,`sort`=14,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='d8:save';

UPDATE `qms_permission`
SET `parent_id`=@m08_page,`perm_type`=2,`perm_name`='8D 提交审核/关闭',
    `path`='/api/8d/submit',`component`=NULL,`sort`=15,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='d8:submit';

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('quality_manager','qe')
  AND p.`perm_code` IN (
    'cmp:list','cmp:save','cmp:reply','d8:list','d8:save','d8:submit',
    'capa:list','capa:save','capa:verify'
  )
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
