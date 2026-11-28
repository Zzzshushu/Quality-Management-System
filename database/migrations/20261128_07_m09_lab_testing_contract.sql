-- M09 laboratory testing page permissions, code rules and role grants.
-- Reuses the frozen lab/test/equipment tables and adds no physical foreign keys.
SET NAMES utf8mb4;
USE `qms`;

INSERT INTO `qms_code_rule`
  (`rule_code`, `prefix`, `date_pattern`, `seq_len`, `current_seq`, `reset_type`, `remark`)
VALUES
  ('SAMPLE', 'SAMPLE', 'Ymd', 3, 0, 1, '实验室样品编号'),
  ('TEST', 'TEST', 'Ymd', 3, 0, 1, '实验室测试任务号')
ON DUPLICATE KEY UPDATE
  `prefix`=VALUES(`prefix`),`date_pattern`=VALUES(`date_pattern`),
  `seq_len`=VALUES(`seq_len`),`reset_type`=VALUES(`reset_type`),
  `remark`=VALUES(`remark`),`deleted_at`=NULL;

SET @m09 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='lab:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=0,`perm_type`=1,`perm_name`='实验室',
    `path`='/lab',`component`='pages/lab/index',`icon`='experiment',
    `sort`=90,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='lab:menu:view';

UPDATE `qms_permission`
SET `parent_id`=@m09,`perm_type`=1,`perm_name`='实验室与测试',
    `path`='/lab',`component`='pages/lab/index',`sort`=10,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='lab:sample:list';

SET @m09_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='lab:sample:list' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@m09_page,`perm_type`=2,`perm_name`='样品承认',
    `path`='/api/lab/sample/admit',`component`=NULL,`sort`=11,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='lab:sample:admit';

UPDATE `qms_permission`
SET `parent_id`=@m09_page,`perm_type`=2,`perm_name`='测试任务列表',
    `path`='/api/lab/task/list',`component`=NULL,`sort`=12,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='lab:task:list';

UPDATE `qms_permission`
SET `parent_id`=@m09_page,`perm_type`=2,`perm_name`='测试完成/出报告',
    `path`='/api/lab/task/finish',`component`=NULL,`sort`=13,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='lab:task:finish';

UPDATE `qms_permission`
SET `parent_id`=@m09_page,`perm_type`=2,`perm_name`='设备/量具列表',
    `path`='/api/equipment/list',`component`=NULL,`sort`=14,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='lab:equip:list';

UPDATE `qms_permission`
SET `parent_id`=@m09_page,`perm_type`=2,`perm_name`='校准登记',
    `path`='/api/equipment/calibrate',`component`=NULL,`sort`=15,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='lab:equip:calibrate';

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('quality_manager','qe','lab')
  AND p.`perm_code` IN (
    'lab:sample:list','lab:sample:admit','lab:task:list',
    'lab:task:finish','lab:equip:list','lab:equip:calibrate'
  )
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
