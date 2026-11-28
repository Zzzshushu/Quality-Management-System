-- Baseline permissions for predefined business roles.
-- Apply after the M04 IQC migration. This script is idempotent.
SET NAMES utf8mb4;
USE `qms`;

-- Current read-only pages shared by operational quality roles.
INSERT INTO `qms_role_permission` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status` = 1
WHERE r.`deleted_at` IS NULL
  AND r.`status` = 1
  AND r.`role_code` IN (
    'quality_manager', 'iqc', 'ipqc', 'fqc_oqc', 'qe', 'lab', 'supplier_quality'
  )
  AND p.`perm_code` IN (
    'base:supplier:list', 'base:supplier:detail',
    'base:material:list', 'base:material:detail',
    'base:product:list', 'base:product:detail',
    'base:customer:list', 'base:customer:detail',
    'base:process:list', 'base:process:detail',
    'base:defect:list', 'base:defect:detail',
    'std:item:list', 'std:plan:list', 'std:sip:list'
  )
ON DUPLICATE KEY UPDATE `deleted_at` = NULL, `updated_by` = NULL;

-- Quality managers can maintain SIP and operate the delivered IQC workflow.
INSERT INTO `qms_role_permission` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status` = 1
WHERE r.`deleted_at` IS NULL
  AND r.`status` = 1
  AND r.`role_code` = 'quality_manager'
  AND p.`perm_code` IN (
    'std:sip:save', 'std:sip:publish',
    'iqc:lot:list', 'iqc:lot:save',
    'iqc:order:list', 'iqc:order:save', 'iqc:order:judge'
  )
ON DUPLICATE KEY UPDATE `deleted_at` = NULL, `updated_by` = NULL;

-- IQC inspectors can register lots and create/judge inspection orders.
INSERT INTO `qms_role_permission` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status` = 1
WHERE r.`deleted_at` IS NULL
  AND r.`status` = 1
  AND r.`role_code` = 'iqc'
  AND p.`perm_code` IN (
    'iqc:lot:list', 'iqc:lot:save',
    'iqc:order:list', 'iqc:order:save', 'iqc:order:judge'
  )
ON DUPLICATE KEY UPDATE `deleted_at` = NULL, `updated_by` = NULL;

-- QE can maintain SIP and review/judge IQC results.
INSERT INTO `qms_role_permission` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status` = 1
WHERE r.`deleted_at` IS NULL
  AND r.`status` = 1
  AND r.`role_code` = 'qe'
  AND p.`perm_code` IN (
    'std:sip:save', 'std:sip:publish',
    'iqc:order:list', 'iqc:order:judge'
  )
ON DUPLICATE KEY UPDATE `deleted_at` = NULL, `updated_by` = NULL;

-- Supplier quality can maintain supplier master data in the delivered M02 scope.
INSERT INTO `qms_role_permission` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id`
FROM `qms_role` r
JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status` = 1
WHERE r.`deleted_at` IS NULL
  AND r.`status` = 1
  AND r.`role_code` = 'supplier_quality'
  AND p.`perm_code` IN ('base:supplier:save')
ON DUPLICATE KEY UPDATE `deleted_at` = NULL, `updated_by` = NULL;
