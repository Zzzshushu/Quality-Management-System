-- 2026-11-27 M03 SIP 菜单、按钮权限与可重复初始化
SET NAMES utf8mb4;
USE `qms`;

SET @m03 = (SELECT id FROM qms_permission WHERE perm_code='std:menu:view' LIMIT 1);

INSERT INTO qms_permission (parent_id,perm_type,perm_name,perm_code,path,component,icon,sort,status,created_by,updated_by)
VALUES
(@m03,1,'检验项目','std:item:list','/std/inspection-items','pages/std/inspection-items/index','list',10,1,NULL,NULL),
(@m03,1,'抽样方案','std:plan:list','/std/sampling-plans','pages/std/sampling-plans/index','sliders',20,1,NULL,NULL),
(@m03,1,'SIP 标准','std:sip:list','/std/sip','pages/std/sip/index','document',30,1,NULL,NULL)
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),perm_type=VALUES(perm_type),perm_name=VALUES(perm_name),path=VALUES(path),component=VALUES(component),icon=VALUES(icon),sort=VALUES(sort),status=VALUES(status);

SET @menu_item = (SELECT id FROM qms_permission WHERE perm_code='std:item:list' LIMIT 1);
SET @menu_plan = (SELECT id FROM qms_permission WHERE perm_code='std:plan:list' LIMIT 1);
SET @menu_sip = (SELECT id FROM qms_permission WHERE perm_code='std:sip:list' LIMIT 1);

INSERT INTO qms_permission (parent_id,perm_type,perm_name,perm_code,path,component,icon,sort,status,created_by,updated_by)
VALUES
(@menu_sip,2,'SIP 新增/编辑(含明细)','std:sip:save','/api/standard/save',NULL,NULL,31,1,NULL,NULL),
(@menu_sip,2,'发布/作废 SIP','std:sip:publish','/api/standard/publish',NULL,NULL,32,1,NULL,NULL)
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),perm_type=VALUES(perm_type),perm_name=VALUES(perm_name),path=VALUES(path),component=VALUES(component),icon=VALUES(icon),sort=VALUES(sort),status=VALUES(status);

INSERT INTO qms_role_permission (role_id,permission_id)
SELECT r.id,p.id FROM qms_role r CROSS JOIN qms_permission p
WHERE r.role_code='admin' AND r.deleted_at IS NULL AND p.deleted_at IS NULL
ON DUPLICATE KEY UPDATE role_id=VALUES(role_id);
