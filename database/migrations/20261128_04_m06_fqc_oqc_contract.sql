-- M06 FQC/OQC page permissions, role grants and NCR source support.
-- This script is idempotent. FQC/OQC reuse qms_inspection_order.
SET NAMES utf8mb4;
USE `qms`;

-- Make the documented list permission a real page menu under the M06 root.
SET @m06 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='fqc:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=0,`perm_type`=1,`perm_name`='FQC/OQC',
    `path`='/fqc',`component`='pages/fqc/index',`icon`='check',
    `sort`=60,`status`=1,`deleted_at`=NULL
WHERE `perm_code`='fqc:menu:view';

UPDATE `qms_permission`
SET `parent_id`=@m06,`perm_type`=1,`perm_name`='FQC/OQC 检验',
    `path`='/fqc',`component`='pages/fqc/index',`sort`=10,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='fqc:order:list';

SET @m06_page = (
  SELECT `id` FROM `qms_permission` WHERE `perm_code`='fqc:order:list' LIMIT 1
);

UPDATE `qms_permission`
SET `parent_id`=@m06_page,`perm_type`=2,`perm_name`='FQC 判定',
    `path`='/api/fqc/order/judge',`component`=NULL,`sort`=11,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='fqc:order:judge';

UPDATE `qms_permission`
SET `parent_id`=@m06_page,`perm_type`=2,`perm_name`='出货检验列表',
    `path`='/api/oqc/shipment/list',`component`=NULL,`sort`=12,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='oqc:ship:list';

UPDATE `qms_permission`
SET `parent_id`=@m06_page,`perm_type`=2,`perm_name`='出货放行判定',
    `path`='/api/oqc/shipment/judge',`component`=NULL,`sort`=13,
    `status`=1,`deleted_at`=NULL
WHERE `perm_code`='oqc:ship:judge';

-- OQC nonconformance is required by the M06 flow and shares the NCR table.
ALTER TABLE `qms_nonconformance`
  MODIFY COLUMN `source_type` VARCHAR(16) NOT NULL COMMENT '来源 IQC/IPQC/FQC/OQC/客诉/其他';

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('fqc_oqc','quality_manager','qe')
  AND p.`perm_code` IN (
    'fqc:order:list','fqc:order:judge','oqc:ship:list','oqc:ship:judge'
  )
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
