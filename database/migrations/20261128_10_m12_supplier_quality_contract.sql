-- M12 supplier quality page permissions, code rules and role grants.
-- Reuses qms_supplier_assess/qms_supplier_improve and adds no physical foreign keys.
SET NAMES utf8mb4;
USE `qms`;

INSERT INTO `qms_code_rule`
  (`rule_code`, `prefix`, `date_pattern`, `seq_len`, `current_seq`, `reset_type`, `remark`)
VALUES
  ('ASSESS', 'SA', 'Ym', 3, 0, 2, '供应商考核单号'),
  ('IMPROVE', 'SI', 'Ymd', 3, 0, 1, '供应商整改单号')
ON DUPLICATE KEY UPDATE
  `prefix`=VALUES(`prefix`),`date_pattern`=VALUES(`date_pattern`),
  `seq_len`=VALUES(`seq_len`),`reset_type`=VALUES(`reset_type`),
  `remark`=VALUES(`remark`),`deleted_at`=NULL;

SET @m12 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='sup:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=0,`perm_type`=1,`perm_name`='供应商质量',
    `path`='/supplier',`component`='pages/supplier-quality/index',`icon`='factory',
    `sort`=120,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='sup:menu:view';

UPDATE `qms_permission`
SET `parent_id`=@m12,`perm_type`=1,`perm_name`='供应商质量管理',
    `path`='/supplier',`component`='pages/supplier-quality/index',`sort`=10,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='sup:assess:list';

SET @m12_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='sup:assess:list' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@m12_page,`perm_type`=2,`perm_name`='考核评分保存',
    `path`='/api/supplierAssess/save',`component`=NULL,`sort`=11,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='sup:assess:save';

UPDATE `qms_permission`
SET `parent_id`=@m12_page,`perm_type`=2,`perm_name`='供应商整改列表',
    `path`='/api/supplierImprove/list',`component`=NULL,`sort`=12,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='sup:improve:list';

UPDATE `qms_permission`
SET `parent_id`=@m12_page,`perm_type`=2,`perm_name`='整改新增/回复/验证',
    `path`='/api/supplierImprove/verify',`component`=NULL,`sort`=13,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='sup:improve:verify';

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('quality_manager','qe','supplier_quality')
  AND p.`perm_code` IN ('sup:assess:list','sup:assess:save','sup:improve:list','sup:improve:verify')
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
