-- 品质管理系统（QMS）初始化数据
-- 依据文档 7.6：角色、字典、编码规则和 KPI 初始化要求

SET NAMES utf8mb4;
USE `qms`;

INSERT INTO `qms_dept`
  (`parent_id`, `dept_code`, `dept_name`, `leader`, `sort`, `status`)
VALUES
  (0, 'QUALITY', '品质部', NULL, 10, 1)
ON DUPLICATE KEY UPDATE
  `dept_name` = VALUES(`dept_name`),
  `status` = VALUES(`status`);

INSERT INTO `qms_role`
  (`role_code`, `role_name`, `data_scope`, `sort`, `status`, `remark`)
VALUES
  ('admin', '系统管理员', 1, 10, 1, '系统全部权限'),
  ('quality_manager', '品质主管', 3, 20, 1, '品质审批与管理'),
  ('iqc', 'IQC 检验员', 4, 30, 1, '来料检验'),
  ('ipqc', 'IPQC 巡检员', 4, 40, 1, '制程巡检'),
  ('fqc_oqc', 'FQC/OQC 检验员', 4, 50, 1, '成品与出货检验'),
  ('qe', '品质工程师 QE', 2, 60, 1, '异常分析、SIP 与专案改善'),
  ('lab', '实验室', 4, 70, 1, '样品、测试与设备'),
  ('supplier_quality', '供应商品质', 2, 80, 1, '供应商质量与整改'),
  ('supplier_portal', '供应商（门户）', 4, 90, 1, '供应商受限访问'),
  ('customer_readonly', '客户（只读）', 4, 100, 1, '客户受限访问')
ON DUPLICATE KEY UPDATE
  `role_name` = VALUES(`role_name`),
  `data_scope` = VALUES(`data_scope`),
  `status` = VALUES(`status`),
  `remark` = VALUES(`remark`);

INSERT INTO `qms_dict_type`
  (`dict_code`, `dict_name`, `status`)
VALUES
  ('inspection_type', '检验类型', 1),
  ('defect_category', '不良类别', 1),
  ('defect_severity', '不良严重度', 1),
  ('disposition_type', '不合格处置方式', 1),
  ('complaint_level', '客诉级别', 1),
  ('eight_d_status', '8D 状态', 1),
  ('supplier_grade', '供应商等级', 1),
  ('judge_method', '判定方式', 1),
  ('inspection_result', '检验结论', 1)
ON DUPLICATE KEY UPDATE
  `dict_name` = VALUES(`dict_name`),
  `status` = VALUES(`status`);

INSERT INTO `qms_dict_item`
  (`dict_code`, `item_value`, `item_label`, `sort`, `status`)
VALUES
  ('inspection_type', 'IQC', '来料检验', 10, 1),
  ('inspection_type', 'IPQC', '制程巡检', 20, 1),
  ('inspection_type', 'FQC', '成品检验', 30, 1),
  ('inspection_type', 'OQC', '出货检验', 40, 1),
  ('inspection_type', 'FAI', '首件确认', 50, 1),
  ('inspection_type', 'PATROL', '过程巡检', 60, 1),
  ('defect_category', 'appearance', '外观', 10, 1),
  ('defect_category', 'function', '功能', 20, 1),
  ('defect_category', 'dimension', '尺寸', 30, 1),
  ('defect_category', 'material', '材料', 40, 1),
  ('defect_category', 'process', '制程', 50, 1),
  ('defect_category', 'other', '其他', 99, 1),
  ('defect_severity', '1', '致命', 10, 1),
  ('defect_severity', '2', '严重', 20, 1),
  ('defect_severity', '3', '一般', 30, 1),
  ('defect_severity', '4', '轻微', 40, 1),
  ('disposition_type', 'return', '退货', 10, 1),
  ('disposition_type', 'concession', '让步接收', 20, 1),
  ('disposition_type', 'rework', '返工', 30, 1),
  ('disposition_type', 'sorting', '挑选', 40, 1),
  ('disposition_type', 'scrap', '报废', 50, 1),
  ('complaint_level', '1', '一级', 10, 1),
  ('complaint_level', '2', '二级', 20, 1),
  ('complaint_level', '3', '三级', 30, 1),
  ('eight_d_status', 'ongoing', '进行中', 10, 1),
  ('eight_d_status', 'pending_review', '待审核', 20, 1),
  ('eight_d_status', 'closed', '已关闭', 30, 1),
  ('supplier_grade', 'A', 'A 级', 10, 1),
  ('supplier_grade', 'B', 'B 级', 20, 1),
  ('supplier_grade', 'C', 'C 级', 30, 1),
  ('supplier_grade', 'D', 'D 级', 40, 1),
  ('judge_method', 'measure', '计量', 10, 1),
  ('judge_method', 'count', '计数', 20, 1),
  ('judge_method', 'visual', '目视', 30, 1),
  ('inspection_result', '1', '合格', 10, 1),
  ('inspection_result', '2', '不合格', 20, 1),
  ('inspection_result', '3', '让步', 30, 1)
ON DUPLICATE KEY UPDATE
  `item_label` = VALUES(`item_label`),
  `sort` = VALUES(`sort`),
  `status` = VALUES(`status`);

INSERT INTO `qms_code_rule`
  (`rule_code`, `prefix`, `date_pattern`, `seq_len`, `current_seq`, `reset_type`, `remark`)
VALUES
  ('IQC', 'IQC', 'Ymd', 3, 0, 1, 'IQC 检验单号'),
  ('IPQC', 'IPQC', 'Ymd', 3, 0, 1, 'IPQC 检验单号'),
  ('FQC', 'FQC', 'Ymd', 3, 0, 1, 'FQC 检验单号'),
  ('OQC', 'OQC', 'Ymd', 3, 0, 1, 'OQC 检验单号'),
  ('NCR', 'NCR', 'Ymd', 3, 0, 1, '不合格单号'),
  ('COMPLAINT', 'CMP', 'Ymd', 3, 0, 1, '客诉单号'),
  ('8D', '8D', 'Ymd', 3, 0, 1, '8D 报告编号'),
  ('CAPA', 'CAPA', 'Ymd', 3, 0, 1, 'CAPA 单号'),
  ('SAMPLE', 'SAMPLE', 'Ymd', 3, 0, 1, '实验室样品编号'),
  ('TEST', 'TEST', 'Ymd', 3, 0, 1, '实验室测试任务号'),
  ('DOC', 'DOC', 'Ymd', 3, 0, 1, '体系文件编号'),
  ('AUDIT', 'AUDIT', 'Ymd', 3, 0, 1, '稽核单号'),
  ('NPI', 'NPI', 'Ymd', 3, 0, 1, 'NPI 项目编号'),
  ('IMPROVE', 'SI', 'Ymd', 3, 0, 1, '供应商整改单号'),
  ('ASSESS', 'SA', 'Ym', 3, 0, 2, '供应商考核单号')
ON DUPLICATE KEY UPDATE
  `prefix` = VALUES(`prefix`),
  `date_pattern` = VALUES(`date_pattern`),
  `seq_len` = VALUES(`seq_len`),
  `reset_type` = VALUES(`reset_type`),
  `remark` = VALUES(`remark`);

INSERT INTO `qms_kpi_target`
  (`kpi_code`, `kpi_name`, `dim_type`, `target_value`, `warn_value`, `period`, `owner_id`, `status`)
VALUES
  ('YIELD_RATE', '良率', 1, 98.000, 95.000, 'month', NULL, 1),
  ('DEFECT_RATE', '不良率', 1, 2.000, 5.000, 'month', NULL, 1),
  ('COMPLAINT_TIMELY', '客诉及时率', 1, 95.000, 90.000, 'month', NULL, 1),
  ('EIGHT_D_CLOSE', '8D 按期关闭率', 1, 90.000, 80.000, 'month', NULL, 1),
  ('SUPPLIER_PASS', '供应商合格率', 4, 95.000, 90.000, 'month', NULL, 1)
ON DUPLICATE KEY UPDATE
  `kpi_name` = VALUES(`kpi_name`),
  `dim_type` = VALUES(`dim_type`),
  `target_value` = VALUES(`target_value`),
  `warn_value` = VALUES(`warn_value`),
  `period` = VALUES(`period`),
  `status` = VALUES(`status`);

-- ============================================================
-- 权限与菜单
-- ============================================================

-- QMS 权限与菜单初始化数据
-- 依据文档 6.3 接口清单生成；public/login 仅要求登录态，不生成 RBAC 权限点

SET NAMES utf8mb4;
USE `qms`;

INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'系统与权限','system:menu:view','/system','pages/system/index','setting',10,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'基础数据','base:menu:view','/base','pages/base/index','database',20,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'检验标准','std:menu:view','/std','pages/std/index','document',30,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'IQC 来料检验','iqc:menu:view','/iqc','pages/iqc/index','inbox',40,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'IPQC 巡检','ipqc:menu:view','/ipqc','pages/ipqc/index','route',50,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'FQC/OQC','fqc:menu:view','/fqc','pages/fqc/index','check',60,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'不合格与处置','ncr:menu:view','/ncr','pages/ncr/index','warning',70,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'客诉与 8D','cmp:menu:view','/complaint','pages/complaint/index','message',80,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'实验室','lab:menu:view','/lab','pages/lab/index','experiment',90,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'体系与文件','doc:menu:view','/document','pages/document/index','folder',100,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'NPI','npi:menu:view','/npi','pages/npi/index','project',110,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'供应商质量','sup:menu:view','/supplier','pages/supplier/index','factory',120,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'品质数据','stat:menu:view','/stat','pages/stat/index','chart',130,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (0,1,'报表导出','report:menu:view','/report','pages/report/index','download',140,1) ON DUPLICATE KEY UPDATE `perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`component`=VALUES(`component`),`icon`=VALUES(`icon`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);

SET @parent_M01 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='system:menu:view' LIMIT 1);
SET @parent_M02 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='base:menu:view' LIMIT 1);
SET @parent_M03 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='std:menu:view' LIMIT 1);
SET @parent_M04 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='iqc:menu:view' LIMIT 1);
SET @parent_M05 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='ipqc:menu:view' LIMIT 1);
SET @parent_M06 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='fqc:menu:view' LIMIT 1);
SET @parent_M07 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='ncr:menu:view' LIMIT 1);
SET @parent_M08 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='cmp:menu:view' LIMIT 1);
SET @parent_M09 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='lab:menu:view' LIMIT 1);
SET @parent_M10 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='doc:menu:view' LIMIT 1);
SET @parent_M11 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='npi:menu:view' LIMIT 1);
SET @parent_M12 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='sup:menu:view' LIMIT 1);
SET @parent_M13 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='stat:menu:view' LIMIT 1);
SET @parent_M14 = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='report:menu:view' LIMIT 1);

INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M01,2,'用户分页列表','system:user:list','/api/user/list',NULL,NULL,10,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M01,2,'新增/编辑用户','system:user:save','/api/user/save',NULL,NULL,20,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M01,2,'删除用户（软删）','system:user:delete','/api/user/delete',NULL,NULL,30,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M01,2,'重置密码','system:user:reset','/api/user/resetPassword',NULL,NULL,40,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M01,2,'角色列表','system:role:list','/api/role/list',NULL,NULL,50,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M01,2,'权限/菜单树','system:perm:list','/api/permission/tree',NULL,NULL,60,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M01,2,'分配角色权限','system:role:grant','/api/role/permission',NULL,NULL,70,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M01,2,'部门树','system:dept:list','/api/dept/tree',NULL,NULL,80,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M01,2,'操作日志列表','system:log:list','/api/log/list',NULL,NULL,90,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M02,2,'供应商列表','base:supplier:list','/api/supplier/list',NULL,NULL,100,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M02,2,'供应商新增/编辑','base:supplier:save','/api/supplier/save',NULL,NULL,110,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M02,2,'物料列表','base:material:list','/api/material/list',NULL,NULL,120,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M02,2,'物料新增/编辑','base:material:save','/api/material/save',NULL,NULL,130,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M02,2,'产品列表','base:product:list','/api/product/list',NULL,NULL,140,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M02,2,'客户列表','base:customer:list','/api/customer/list',NULL,NULL,150,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M02,2,'工序列表','base:process:list','/api/process/list',NULL,NULL,160,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M02,2,'不良代码列表(树)','base:defect:list','/api/defectCode/list',NULL,NULL,170,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M03,2,'检验项目列表','std:item:list','/api/inspectionItem/list',NULL,NULL,180,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M03,2,'抽样方案列表','std:plan:list','/api/samplingPlan/list',NULL,NULL,190,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M03,2,'SIP 标准列表','std:sip:list','/api/standard/list',NULL,NULL,200,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M03,2,'SIP 新增/编辑(含明细)','std:sip:save','/api/standard/save',NULL,NULL,210,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M03,2,'发布/作废 SIP','std:sip:publish','/api/standard/publish',NULL,NULL,220,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M04,2,'来料批次列表','iqc:lot:list','/api/iqc/lot/list',NULL,NULL,230,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M04,2,'来料批次登记','iqc:lot:save','/api/iqc/lot/save',NULL,NULL,240,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M04,2,'IQC 检验单列表','iqc:order:list','/api/iqc/order/list',NULL,NULL,250,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M04,2,'IQC 开单/保存','iqc:order:save','/api/iqc/order/save',NULL,NULL,260,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M04,2,'装单判定提交','iqc:order:judge','/api/iqc/order/judge',NULL,NULL,270,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M05,2,'IPQC 检验单列表','ipqc:order:list','/api/ipqc/order/list',NULL,NULL,280,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M05,2,'首件确认保存','ipqc:fai:save','/api/ipqc/firstArticle/save',NULL,NULL,290,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M05,2,'巡检记录保存','ipqc:patrol:save','/api/ipqc/patrol/save',NULL,NULL,300,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M05,2,'发起停线','ipqc:stop:save','/api/ipqc/lineStop/save',NULL,NULL,310,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M05,2,'停线审批','ipqc:stop:approve','/api/ipqc/lineStop/approve',NULL,NULL,320,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M05,2,'恢复生产','ipqc:stop:resume','/api/ipqc/lineStop/resume',NULL,NULL,330,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M06,2,'FQC 检验单列表','fqc:order:list','/api/fqc/order/list',NULL,NULL,340,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M06,2,'FQC 判定','fqc:order:judge','/api/fqc/order/judge',NULL,NULL,350,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M06,2,'出货检验列表','oqc:ship:list','/api/oqc/shipment/list',NULL,NULL,360,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M06,2,'出货放行判定','oqc:ship:judge','/api/oqc/shipment/judge',NULL,NULL,370,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M07,2,'不合格单列表','ncr:list','/api/ncr/list',NULL,NULL,380,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M07,2,'MRB 评审提交','ncr:mrb','/api/ncr/mrb',NULL,NULL,390,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M07,2,'处置执行','ncr:dispose','/api/ncr/dispose',NULL,NULL,400,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M07,2,'CAPA 列表','capa:list','/api/capa/list',NULL,NULL,410,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M07,2,'CAPA 新增/编辑','capa:save','/api/capa/save',NULL,NULL,420,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M07,2,'CAPA 效果验证','capa:verify','/api/capa/verify',NULL,NULL,430,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M08,2,'客诉列表','cmp:list','/api/complaint/list',NULL,NULL,440,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M08,2,'客诉登记','cmp:save','/api/complaint/save',NULL,NULL,450,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M08,2,'客诉回复','cmp:reply','/api/complaint/reply',NULL,NULL,460,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M08,2,'8D 报告列表','d8:list','/api/8d/list',NULL,NULL,470,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M08,2,'8D 报告保存(D1-D8)','d8:save','/api/8d/save',NULL,NULL,480,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M08,2,'8D 提交审核/关闭','d8:submit','/api/8d/submit',NULL,NULL,490,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M09,2,'样品列表','lab:sample:list','/api/lab/sample/list',NULL,NULL,500,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M09,2,'样品承认','lab:sample:admit','/api/lab/sample/admit',NULL,NULL,510,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M09,2,'测试任务列表','lab:task:list','/api/lab/task/list',NULL,NULL,520,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M09,2,'测试完成/出报告','lab:task:finish','/api/lab/task/finish',NULL,NULL,530,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M09,2,'设备/量具列表','lab:equip:list','/api/equipment/list',NULL,NULL,540,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M09,2,'校准登记','lab:equip:calibrate','/api/equipment/calibrate',NULL,NULL,550,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M10,2,'体系文件列表','doc:list','/api/document/list',NULL,NULL,560,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M10,2,'文件新增/发布','doc:save','/api/document/save',NULL,NULL,570,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M10,2,'稽核记录列表','audit:list','/api/audit/list',NULL,NULL,580,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M10,2,'稽核记录保存','audit:save','/api/audit/save',NULL,NULL,590,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M11,2,'NPI 项目列表','npi:list','/api/npi/list',NULL,NULL,600,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M11,2,'NPI 项目/阶段保存','npi:save','/api/npi/save',NULL,NULL,610,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M12,2,'供应商考核列表','sup:assess:list','/api/supplierAssess/list',NULL,NULL,620,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M12,2,'考核评分保存','sup:assess:save','/api/supplierAssess/save',NULL,NULL,630,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M12,2,'供应商整改列表','sup:improve:list','/api/supplierImprove/list',NULL,NULL,640,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M12,2,'整改验证','sup:improve:verify','/api/supplierImprove/verify',NULL,NULL,650,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M13,2,'良率统计','stat:yield','/api/stat/yield',NULL,NULL,660,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M13,2,'不良统计','stat:defect','/api/stat/defect',NULL,NULL,670,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M13,2,'趋势数据','stat:trend','/api/stat/trend',NULL,NULL,680,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M13,2,'看板汇总','stat:dashboard','/api/stat/dashboard',NULL,NULL,690,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M13,2,'KPI 目标列表','stat:kpi:list','/api/kpi/list',NULL,NULL,700,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);
INSERT INTO `qms_permission` (`parent_id`,`perm_type`,`perm_name`,`perm_code`,`path`,`component`,`icon`,`sort`,`status`) VALUES (@parent_M14,2,'报表导出(异步, 返回 file_path)','report:export','/api/report/export',NULL,NULL,710,1) ON DUPLICATE KEY UPDATE `parent_id`=VALUES(`parent_id`),`perm_name`=VALUES(`perm_name`),`path`=VALUES(`path`),`sort`=VALUES(`sort`),`status`=VALUES(`status`);

-- M12 supplier quality page menu normalization
UPDATE `qms_permission` SET `parent_id`=0,`perm_type`=1,`perm_name`='供应商质量',`path`='/supplier',`component`='pages/supplier-quality/index',`icon`='factory',`sort`=120,`status`=1 WHERE `perm_code`='sup:menu:view';
UPDATE `qms_permission` SET `parent_id`=@parent_M12,`perm_type`=1,`perm_name`='供应商质量管理',`path`='/supplier',`component`='pages/supplier-quality/index',`sort`=10,`status`=1 WHERE `perm_code`='sup:assess:list';
SET @m12_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='sup:assess:list' LIMIT 1);
UPDATE `qms_permission` SET `parent_id`=@m12_page,`perm_type`=2,`perm_name`='考核评分保存',`path`='/api/supplierAssess/save',`component`=NULL,`sort`=11,`status`=1 WHERE `perm_code`='sup:assess:save';
UPDATE `qms_permission` SET `parent_id`=@m12_page,`perm_type`=2,`perm_name`='供应商整改列表',`path`='/api/supplierImprove/list',`component`=NULL,`sort`=12,`status`=1 WHERE `perm_code`='sup:improve:list';
UPDATE `qms_permission` SET `parent_id`=@m12_page,`perm_type`=2,`perm_name`='整改新增/回复/验证',`path`='/api/supplierImprove/verify',`component`=NULL,`sort`=13,`status`=1 WHERE `perm_code`='sup:improve:verify';

-- M13 quality dashboard menu normalization
UPDATE `qms_permission` SET `parent_id`=0,`perm_type`=1,`perm_name`='品质数据',`path`='/stat',`component`='pages/quality-dashboard/index',`icon`='chart',`sort`=130,`status`=1 WHERE `perm_code`='stat:menu:view';
UPDATE `qms_permission` SET `parent_id`=@parent_M13,`perm_type`=1,`perm_name`='品质数据看板',`path`='/stat',`component`='pages/quality-dashboard/index',`sort`=10,`status`=1 WHERE `perm_code`='stat:yield';
SET @m13_page = (SELECT `id` FROM `qms_permission` WHERE `perm_code`='stat:yield' LIMIT 1);
UPDATE `qms_permission` SET `parent_id`=@m13_page,`perm_type`=2,`perm_name`='不良统计',`path`='/api/stat/defect',`component`=NULL,`sort`=11,`status`=1 WHERE `perm_code`='stat:defect';
UPDATE `qms_permission` SET `parent_id`=@m13_page,`perm_type`=2,`perm_name`='趋势数据',`path`='/api/stat/trend',`component`=NULL,`sort`=12,`status`=1 WHERE `perm_code`='stat:trend';
UPDATE `qms_permission` SET `parent_id`=@m13_page,`perm_type`=2,`perm_name`='看板汇总',`path`='/api/stat/dashboard',`component`=NULL,`sort`=13,`status`=1 WHERE `perm_code`='stat:dashboard';
UPDATE `qms_permission` SET `parent_id`=@m13_page,`perm_type`=2,`perm_name`='KPI 目标列表',`path`='/api/kpi/list',`component`=NULL,`sort`=14,`status`=1 WHERE `perm_code`='stat:kpi:list';
INSERT INTO `qms_role_permission` (`role_id`,`permission_id`) SELECT r.`id`,p.`id` FROM `qms_role` r JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1 WHERE r.`deleted_at` IS NULL AND r.`status`=1 AND r.`role_code` IN ('admin','quality_manager','qe') AND p.`perm_code` IN ('stat:yield','stat:defect','stat:trend','stat:dashboard','stat:kpi:list') ON DUPLICATE KEY UPDATE `deleted_at`=NULL;
INSERT INTO `qms_role_permission` (`role_id`,`permission_id`)
SELECT r.`id`,p.`id` FROM `qms_role` r JOIN `qms_permission` p ON p.`deleted_at` IS NULL AND p.`status`=1
WHERE r.`deleted_at` IS NULL AND r.`status`=1 AND r.`role_code` IN ('quality_manager','qe','supplier_quality')
  AND p.`perm_code` IN ('sup:assess:list','sup:assess:save','sup:improve:list','sup:improve:verify')
ON DUPLICATE KEY UPDATE `deleted_at`=NULL,`updated_by`=NULL;

INSERT INTO `qms_role_permission` (`role_id`,`permission_id`) SELECT r.`id`,p.`id` FROM `qms_role` r CROSS JOIN `qms_permission` p WHERE r.`role_code`='admin' AND r.`deleted_at` IS NULL AND p.`deleted_at` IS NULL ON DUPLICATE KEY UPDATE `role_id`=VALUES(`role_id`);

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

-- M03 SIP 页面菜单与按钮权限
SET @m03 = (SELECT id FROM qms_permission WHERE perm_code='std:menu:view' LIMIT 1);
INSERT INTO qms_permission (parent_id,perm_type,perm_name,perm_code,path,component,icon,sort,status,created_by,updated_by)
VALUES
(@m03,1,'检验项目','std:item:list','/std/inspection-items','pages/std/inspection-items/index','list',10,1,NULL,NULL),
(@m03,1,'抽样方案','std:plan:list','/std/sampling-plans','pages/std/sampling-plans/index','sliders',20,1,NULL,NULL),
(@m03,1,'SIP 标准','std:sip:list','/std/sip','pages/std/sip/index','document',30,1,NULL,NULL)
ON DUPLICATE KEY UPDATE parent_id=VALUES(parent_id),perm_type=VALUES(perm_type),perm_name=VALUES(perm_name),path=VALUES(path),component=VALUES(component),icon=VALUES(icon),sort=VALUES(sort),status=VALUES(status);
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
