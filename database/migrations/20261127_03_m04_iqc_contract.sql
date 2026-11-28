-- 2026-11-27 M04 IQC 页面菜单、按钮权限与可重复初始化
-- 五张 M04 业务表沿用 qms_schema.sql 冻结结构，本次不新增字段或物理外键。
SET NAMES utf8mb4;
USE `qms`;

INSERT INTO qms_permission (parent_id,perm_type,perm_name,perm_code,path,component,icon,sort,status,created_by,updated_by)
VALUES
(0,1,'IQC 来料检验','iqc:menu:view','/iqc','pages/iqc/index','inbox',40,1,NULL,NULL)
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),perm_type=VALUES(perm_type),perm_name=VALUES(perm_name),path=VALUES(path),component=VALUES(component),icon=VALUES(icon),sort=VALUES(sort),status=VALUES(status);

SET @iqc_menu = (SELECT id FROM qms_permission WHERE perm_code='iqc:menu:view' LIMIT 1);

INSERT INTO qms_permission (parent_id,perm_type,perm_name,perm_code,path,component,icon,sort,status,created_by,updated_by)
VALUES
(@iqc_menu,1,'来料批次','iqc:lot:list','/iqc/lots','pages/iqc/lots/index','archive',10,1,NULL,NULL),
(@iqc_menu,1,'IQC 检验单','iqc:order:list','/iqc/orders','pages/iqc/orders/index','clipboard',20,1,NULL,NULL)
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),perm_type=VALUES(perm_type),perm_name=VALUES(perm_name),path=VALUES(path),component=VALUES(component),icon=VALUES(icon),sort=VALUES(sort),status=VALUES(status);

SET @lot_menu = (SELECT id FROM qms_permission WHERE perm_code='iqc:lot:list' LIMIT 1);
SET @order_menu = (SELECT id FROM qms_permission WHERE perm_code='iqc:order:list' LIMIT 1);

INSERT INTO qms_permission (parent_id,perm_type,perm_name,perm_code,path,component,icon,sort,status,created_by,updated_by)
VALUES
(@lot_menu,2,'来料批次登记','iqc:lot:save','/api/iqc/lot/save',NULL,NULL,11,1,NULL,NULL),
(@order_menu,2,'IQC 开单/保存','iqc:order:save','/api/iqc/order/save',NULL,NULL,21,1,NULL,NULL),
(@order_menu,2,'IQC 判定提交/转 NCR','iqc:order:judge','/api/iqc/order/judge',NULL,NULL,22,1,NULL,NULL)
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),perm_type=VALUES(perm_type),perm_name=VALUES(perm_name),path=VALUES(path),component=VALUES(component),icon=VALUES(icon),sort=VALUES(sort),status=VALUES(status);

INSERT INTO qms_role_permission (role_id,permission_id)
SELECT r.id,p.id FROM qms_role r CROSS JOIN qms_permission p
WHERE r.role_code='admin' AND r.deleted_at IS NULL AND p.deleted_at IS NULL
ON DUPLICATE KEY UPDATE role_id=VALUES(role_id);
