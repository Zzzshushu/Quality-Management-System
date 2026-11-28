-- M10 document and audit menus, code rules and role grants.
-- Reuses qms_document/qms_audit_record and adds no physical foreign keys.
SET NAMES utf8mb4;
USE `qms`;

INSERT INTO `qms_code_rule`
  (`rule_code`, `prefix`, `date_pattern`, `seq_len`, `current_seq`, `reset_type`, `remark`)
VALUES
  ('DOC', 'DOC', 'Ymd', 3, 0, 1, '体系文件编号'),
  ('AUDIT', 'AUDIT', 'Ymd', 3, 0, 1, '稽核单号')
ON DUPLICATE KEY UPDATE
  `prefix`=VALUES(`prefix`),`date_pattern`=VALUES(`date_pattern`),
  `seq_len`=VALUES(`seq_len`),`reset_type`=VALUES(`reset_type`),
  `remark`=VALUES(`remark`),`deleted_at`=NULL;

SET @m10 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='doc:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=0,`perm_type`=1,`perm_name`='体系与文件',
    `path`='/document',`component`='pages/document/index',`icon`='folder',
    `sort`=100,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='doc:menu:view';

UPDATE `qms_permission`
SET `parent_id`=@m10,`perm_type`=1,`perm_name`='体系文件与稽核',
    `path`='/document',`component`='pages/document/index',`sort`=10,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='doc:list';

SET @m10_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='doc:list' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@m10_page,`perm_type`=2,`perm_name`='文件新增/发布',
    `path`='/api/document/save',`component`=NULL,`sort`=11,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='doc:save';

UPDATE `qms_permission`
SET `parent_id`=@m10_page,`perm_type`=2,`perm_name`='稽核记录列表',
    `path`='/api/audit/list',`component`=NULL,`sort`=12,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='audit:list';

UPDATE `qms_permission`
SET `parent_id`=@m10_page,`perm_type`=2,`perm_name`='稽核记录保存',
    `path`='/api/audit/save',`component`=NULL,`sort`=13,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='audit:save';

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND (
    (r.`role_code` IN ('quality_manager','qe') AND p.`perm_code` IN ('doc:list','doc:save','audit:list','audit:save'))
    OR
    (r.`role_code` IN ('iqc','ipqc','fqc','lab','supplier_quality') AND p.`perm_code`='doc:list')
  )
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
