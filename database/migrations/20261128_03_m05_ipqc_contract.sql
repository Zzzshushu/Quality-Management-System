-- M05 IPQC page permissions, line-stop code rule and role grants.
SET NAMES utf8mb4;
USE `qms`;

INSERT INTO `qms_permission`
  (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`)
VALUES
  (0,1,'IPQC 巡检','ipqc:menu:view','/ipqc','pages/ipqc/index','route',50,1)
ON DUPLICATE KEY UPDATE
  `perm_type`=VALUES(`perm_type`),`perm_name`=VALUES(`perm_name`),
  `path`=VALUES(`path`),`component`=VALUES(`component`),
  `icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);

SET @m05 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='ipqc:menu:view' LIMIT 1);

UPDATE `qms_permission`
SET `parent_id`=@m05,`perm_type`=1,`perm_name`='巡检任务',
    `path`='/ipqc',`component`='pages/ipqc/index',`sort`=10,`status`=1
WHERE `perm_code`='ipqc:order:list';

SET @ipqc_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='ipqc:order:list' LIMIT 1);

INSERT INTO `qms_permission`
  (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`)
VALUES
  (@ipqc_page,2,'首件确认保存','ipqc:fai:save','/api/ipqc/firstArticle/save',NULL,NULL,11,1),
  (@ipqc_page,2,'过程巡检保存','ipqc:patrol:save','/api/ipqc/patrol/save',NULL,NULL,12,1),
  (@ipqc_page,2,'发起停线','ipqc:stop:save','/api/ipqc/lineStop/save',NULL,NULL,13,1),
  (@ipqc_page,2,'停线审批','ipqc:stop:approve','/api/ipqc/lineStop/approve',NULL,NULL,14,1),
  (@ipqc_page,2,'恢复生产','ipqc:stop:resume','/api/ipqc/lineStop/resume',NULL,NULL,15,1)
ON DUPLICATE KEY UPDATE
  `parent_id`=VALUES(`parent_id`),`perm_type`=VALUES(`perm_type`),
  `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),
  `sort`=VALUES(`sort`),`status`=VALUES(`status`),`deleted_at`=NULL;

INSERT INTO `qms_code_rule`
  (`rule_code`,`prefix`,`date_pattern`,`seq_len`,`current_seq`,`reset_type`,`remark`)
VALUES
  ('STOP','STOP','Ymd',3,0,1,'停线单号')
ON DUPLICATE KEY UPDATE
  `prefix`=VALUES(`prefix`),`date_pattern`=VALUES(`date_pattern`),
  `seq_len`=VALUES(`seq_len`),`reset_type`=VALUES(`reset_type`),
  `remark`=VALUES(`remark`),`deleted_at`=NULL;

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code`='ipqc'
  AND p.`perm_code` IN (
    'ipqc:order:list','ipqc:fai:save','ipqc:patrol:save','ipqc:stop:save'
  )
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1
  AND r.`role_code` IN ('quality_manager','qe')
  AND p.`perm_code` IN (
    'ipqc:order:list','ipqc:fai:save','ipqc:patrol:save',
    'ipqc:stop:save','ipqc:stop:approve','ipqc:stop:resume'
  )
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;
