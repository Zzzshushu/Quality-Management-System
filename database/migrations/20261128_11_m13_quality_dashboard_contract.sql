-- M13 quality statistics dashboard permissions and KPI seed.
-- Reuses qms_quality_stat/qms_kpi_target and adds no physical foreign keys.
SET NAMES utf8mb4;
USE `qms`;

INSERT INTO `qms_kpi_target`
  (`kpi_code`, `kpi_name`, `dim_type`, `target_value`, `warn_value`, `period`, `owner_id`, `status`)
VALUES
  ('YIELD_RATE', '良率', 1, 98.000, 95.000, 'month', NULL, 1),
  ('DEFECT_RATE', '不良率', 1, 2.000, 5.000, 'month', NULL, 1),
  ('COMPLAINT_TIMELY', '客诉及时率', 1, 95.000, 90.000, 'month', NULL, 1),
  ('EIGHT_D_CLOSE', '8D 按期关闭率', 1, 90.000, 80.000, 'month', NULL, 1),
  ('SUPPLIER_PASS', '供应商合格率', 4, 95.000, 90.000, 'month', NULL, 1)
ON DUPLICATE KEY UPDATE
  `kpi_name`=VALUES(`kpi_name`),`dim_type`=VALUES(`dim_type`),
  `target_value`=VALUES(`target_value`),`warn_value`=VALUES(`warn_value`),
  `period`=VALUES(`period`),`status`=VALUES(`status`),`deleted_at`=NULL;

SET @m13 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='stat:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=0,`perm_type`=1,`perm_name`='品质数据',
    `path`='/stat',`component`='pages/quality-dashboard/index',`icon`='chart',
    `sort`=130,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='stat:menu:view';

UPDATE `qms_permission`
SET `parent_id`=@m13,`perm_type`=1,`perm_name`='品质数据看板',
    `path`='/stat',`component`='pages/quality-dashboard/index',`sort`=10,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='stat:yield';

SET @m13_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='stat:yield' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@m13_page,`perm_type`=2,`perm_name`='不良统计',
    `path`='/api/stat/defect',`component`=NULL,`sort`=11,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='stat:defect';

UPDATE `qms_permission`
SET `parent_id`=@m13_page,`perm_type`=2,`perm_name`='趋势数据',
    `path`='/api/stat/trend',`component`=NULL,`sort`=12,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='stat:trend';

UPDATE `qms_permission`
SET `parent_id`=@m13_page,`perm_type`=2,`perm_name`='看板汇总',
    `path`='/api/stat/dashboard',`component`=NULL,`sort`=13,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='stat:dashboard';

UPDATE `qms_permission`
SET `parent_id`=@m13_page,`perm_type`=2,`perm_name`='KPI 目标列表',
    `path`='/api/kpi/list',`component`=NULL,`sort`=14,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='stat:kpi:list';

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('admin','quality_manager','qe')
  AND p.`perm_code` IN ('stat:yield','stat:defect','stat:trend','stat:dashboard','stat:kpi:list')
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
