-- 2026-11-27 M01/M02 完整接口契约与菜单权限
SET NAMES utf8mb4;
USE `qms`;

SET @m01 = (SELECT id FROM qms_permission WHERE perm_code='system:menu:view' LIMIT 1);
SET @m02 = (SELECT id FROM qms_permission WHERE perm_code='base:menu:view' LIMIT 1);

-- M01 页面菜单
UPDATE qms_permission SET perm_name='用户管理',perm_type=1,parent_id=@m01,path='/system/users',component='pages/system/users/index',sort=10,status=1 WHERE perm_code='system:user:list';
UPDATE qms_permission SET perm_name='角色权限',perm_type=1,parent_id=@m01,path='/system/roles',component='pages/system/roles/index',sort=20,status=1 WHERE perm_code='system:role:list';
UPDATE qms_permission SET perm_name='部门管理',perm_type=1,parent_id=@m01,path='/system/depts',component='pages/system/depts/index',sort=30,status=1 WHERE perm_code='system:dept:list';
UPDATE qms_permission SET perm_name='操作日志',perm_type=1,parent_id=@m01,path='/system/logs',component='pages/system/logs/index',sort=60,status=1 WHERE perm_code='system:log:list';

INSERT INTO qms_permission (parent_id,perm_type,perm_name,perm_code,path,component,icon,sort,status,created_by,updated_by)
VALUES
(@m01,1,'数据字典','system:dictType:list','/system/dicts','pages/system/dicts/index','book',40,1,NULL,NULL),
(@m01,1,'编码规则','system:codeRule:list','/system/code-rules','pages/system/code-rules/index','key',50,1,NULL,NULL),
(@m01,1,'附件管理','system:file:list','/system/files','pages/system/files/index','file',70,1,NULL,NULL)
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),perm_type=VALUES(perm_type),perm_name=VALUES(perm_name),path=VALUES(path),component=VALUES(component),icon=VALUES(icon),sort=VALUES(sort),status=VALUES(status);

SET @menu_user=(SELECT id FROM qms_permission WHERE perm_code='system:user:list' LIMIT 1);
SET @menu_role=(SELECT id FROM qms_permission WHERE perm_code='system:role:list' LIMIT 1);
SET @menu_dept=(SELECT id FROM qms_permission WHERE perm_code='system:dept:list' LIMIT 1);
SET @menu_dict=(SELECT id FROM qms_permission WHERE perm_code='system:dictType:list' LIMIT 1);
SET @menu_code=(SELECT id FROM qms_permission WHERE perm_code='system:codeRule:list' LIMIT 1);
SET @menu_log=(SELECT id FROM qms_permission WHERE perm_code='system:log:list' LIMIT 1);
SET @menu_file=(SELECT id FROM qms_permission WHERE perm_code='system:file:list' LIMIT 1);

UPDATE qms_permission SET parent_id=@menu_user WHERE perm_code IN ('system:user:save','system:user:delete','system:user:reset');
UPDATE qms_permission SET parent_id=@menu_role WHERE perm_code IN ('system:role:grant','system:perm:list');
UPDATE qms_permission SET parent_id=@menu_dict WHERE perm_code='dict:item:manage';

INSERT INTO qms_permission (parent_id,perm_type,perm_name,perm_code,path,component,icon,sort,status,created_by,updated_by)
VALUES
(@menu_user,2,'用户详情','system:user:detail',NULL,NULL,NULL,11,1,NULL,NULL),
(@menu_user,2,'用户启停','system:user:status',NULL,NULL,NULL,15,1,NULL,NULL),
(@menu_role,2,'角色详情','system:role:detail',NULL,NULL,NULL,21,1,NULL,NULL),
(@menu_role,2,'角色保存','system:role:save',NULL,NULL,NULL,22,1,NULL,NULL),
(@menu_role,2,'角色删除','system:role:delete',NULL,NULL,NULL,23,1,NULL,NULL),
(@menu_role,2,'权限保存','system:perm:save',NULL,NULL,NULL,24,1,NULL,NULL),
(@menu_role,2,'权限删除','system:perm:delete',NULL,NULL,NULL,25,1,NULL,NULL),
(@menu_dept,2,'部门保存','system:dept:save',NULL,NULL,NULL,31,1,NULL,NULL),
(@menu_dept,2,'部门删除','system:dept:delete',NULL,NULL,NULL,32,1,NULL,NULL),
(@menu_dict,2,'字典类型保存','system:dictType:save',NULL,NULL,NULL,41,1,NULL,NULL),
(@menu_dict,2,'字典类型删除','system:dictType:delete',NULL,NULL,NULL,42,1,NULL,NULL),
(@menu_dict,2,'字典项保存','system:dictItem:save',NULL,NULL,NULL,43,1,NULL,NULL),
(@menu_dict,2,'字典项删除','system:dictItem:delete',NULL,NULL,NULL,44,1,NULL,NULL),
(@menu_code,2,'编码规则保存','system:codeRule:save',NULL,NULL,NULL,51,1,NULL,NULL),
(@menu_code,2,'编码规则删除','system:codeRule:delete',NULL,NULL,NULL,52,1,NULL,NULL)
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),perm_type=VALUES(perm_type),perm_name=VALUES(perm_name),status=VALUES(status);

-- M02 页面菜单
UPDATE qms_permission SET perm_name='供应商管理',perm_type=1,parent_id=@m02,path='/base/master-data?type=supplier',component='pages/base/master-data/index',sort=10,status=1 WHERE perm_code='base:supplier:list';
UPDATE qms_permission SET perm_name='物料管理',perm_type=1,parent_id=@m02,path='/base/master-data?type=material',component='pages/base/master-data/index',sort=20,status=1 WHERE perm_code='base:material:list';
UPDATE qms_permission SET perm_name='产品管理',perm_type=1,parent_id=@m02,path='/base/master-data?type=product',component='pages/base/master-data/index',sort=30,status=1 WHERE perm_code='base:product:list';
UPDATE qms_permission SET perm_name='客户管理',perm_type=1,parent_id=@m02,path='/base/master-data?type=customer',component='pages/base/master-data/index',sort=40,status=1 WHERE perm_code='base:customer:list';
UPDATE qms_permission SET perm_name='工序管理',perm_type=1,parent_id=@m02,path='/base/master-data?type=process',component='pages/base/master-data/index',sort=50,status=1 WHERE perm_code='base:process:list';
UPDATE qms_permission SET perm_name='不良代码',perm_type=1,parent_id=@m02,path='/base/master-data?type=defect',component='pages/base/master-data/index',sort=60,status=1 WHERE perm_code='base:defect:list';

SET @menu_supplier=(SELECT id FROM qms_permission WHERE perm_code='base:supplier:list' LIMIT 1);
SET @menu_material=(SELECT id FROM qms_permission WHERE perm_code='base:material:list' LIMIT 1);
SET @menu_product=(SELECT id FROM qms_permission WHERE perm_code='base:product:list' LIMIT 1);
SET @menu_customer=(SELECT id FROM qms_permission WHERE perm_code='base:customer:list' LIMIT 1);
SET @menu_process=(SELECT id FROM qms_permission WHERE perm_code='base:process:list' LIMIT 1);
SET @menu_defect=(SELECT id FROM qms_permission WHERE perm_code='base:defect:list' LIMIT 1);

UPDATE qms_permission SET parent_id=@menu_supplier WHERE perm_code='base:supplier:save';
UPDATE qms_permission SET parent_id=@menu_material WHERE perm_code='base:material:save';

INSERT INTO qms_permission (parent_id,perm_type,perm_name,perm_code,path,component,icon,sort,status,created_by,updated_by)
VALUES
(@menu_supplier,2,'供应商详情','base:supplier:detail',NULL,NULL,NULL,11,1,NULL,NULL),
(@menu_supplier,2,'供应商删除','base:supplier:delete',NULL,NULL,NULL,13,1,NULL,NULL),
(@menu_material,2,'物料详情','base:material:detail',NULL,NULL,NULL,21,1,NULL,NULL),
(@menu_material,2,'物料删除','base:material:delete',NULL,NULL,NULL,23,1,NULL,NULL),
(@menu_product,2,'产品保存','base:product:save',NULL,NULL,NULL,31,1,NULL,NULL),
(@menu_product,2,'产品详情','base:product:detail',NULL,NULL,NULL,32,1,NULL,NULL),
(@menu_product,2,'产品删除','base:product:delete',NULL,NULL,NULL,33,1,NULL,NULL),
(@menu_customer,2,'客户保存','base:customer:save',NULL,NULL,NULL,41,1,NULL,NULL),
(@menu_customer,2,'客户详情','base:customer:detail',NULL,NULL,NULL,42,1,NULL,NULL),
(@menu_customer,2,'客户删除','base:customer:delete',NULL,NULL,NULL,43,1,NULL,NULL),
(@menu_process,2,'工序保存','base:process:save',NULL,NULL,NULL,51,1,NULL,NULL),
(@menu_process,2,'工序详情','base:process:detail',NULL,NULL,NULL,52,1,NULL,NULL),
(@menu_process,2,'工序删除','base:process:delete',NULL,NULL,NULL,53,1,NULL,NULL),
(@menu_defect,2,'不良代码详情','base:defect:detail',NULL,NULL,NULL,61,1,NULL,NULL),
(@menu_defect,2,'不良代码保存','base:defect:save',NULL,NULL,NULL,62,1,NULL,NULL),
(@menu_defect,2,'不良代码删除','base:defect:delete',NULL,NULL,NULL,63,1,NULL,NULL)
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),perm_type=VALUES(perm_type),perm_name=VALUES(perm_name),status=VALUES(status);

INSERT INTO qms_role_permission (role_id,permission_id)
SELECT r.id,p.id FROM qms_role r CROSS JOIN qms_permission p
WHERE r.role_code='admin' AND r.deleted_at IS NULL AND p.deleted_at IS NULL
ON DUPLICATE KEY UPDATE role_id=VALUES(role_id);