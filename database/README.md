# 数据库基线

本目录依据《品质管理系统QMS软件开发文档》生成并已在 MySQL 8.0.46 验证。

## 文件

- `qms_schema.sql`：41 张表、索引及审计字段。
- `seed.sql`：角色、部门、字典、编码规则、KPI、菜单和 API 权限点。
- `permissions_seed.sql`：文档 6.3 节接口权限的可单独执行副本。

## 初始化

```powershell
mysql -u root -p < database/qms_schema.sql
mysql -u root -p qms < database/seed.sql
```

种子全部使用唯一键和 `ON DUPLICATE KEY UPDATE`，可以重复执行。

## 管理员

数据库脚本不保存已知明文密码。执行种子后，通过 ThinkPHP 命令创建管理员：

```powershell
php backend/think qms:create-admin admin 系统管理员 --password "至少十位强密码"
```

管理员会自动获得全部菜单和 API 权限。

## 验证结果

- MySQL 8.0.46
- 41 张表
- InnoDB / utf8mb4_general_ci
- 0 个物理外键
- 0 个 FLOAT/DOUBLE 字段
- 41 个页面菜单、78 个按钮/API 权限点

`qms_schema.sql` 冻结后不得直接修改已部署数据库；结构变更使用增量迁移脚本。

## M01/M02 契约迁移

- migrations/20261127_01_m01_m02_contract.sql：补充用户/角色/部门/字典/编码规则与六类主数据的完整菜单、按钮和 API 权限点。
- 该迁移已合并进 seed.sql，新环境直接执行 seed.sql 即可。

## M03 SIP 契约迁移

- `migrations/20261127_02_m03_sip_contract.sql`：将检验项目、抽样方案、SIP 标准设为页面菜单，并补齐 SIP 保存与发布权限。
- `seed_m03.sql`：初始化四类常用检验项目和四档 GB/T 2828.1 AQL 1.0 抽样方案，可重复执行。
- 已有环境依次执行上述两个脚本；新环境可继续直接执行 `seed.sql` 后执行 `seed_m03.sql`。

## M04 IQC 契约迁移

- `migrations/20261127_03_m04_iqc_contract.sql`：将 M04 主菜单下的来料批次和 IQC 检验单转换为页面菜单，并补齐登记、开单、判定按钮权限。
- M04 使用 `qms_incoming_lot`、`qms_inspection_order`、`qms_inspection_result`、`qms_defect_record`、`qms_nonconformance` 五张冻结表，不新增字段、不增加物理外键。
- 已有环境执行该迁移；新环境先执行 `qms_schema.sql`、`seed.sql`、`seed_m03.sql`，再执行该迁移。

## 员工角色基础权限迁移

- `migrations/20261128_01_employee_role_baseline_permissions.sql`：为品质主管、IQC、IPQC、FQC/OQC、QE、实验室和供应商品质补齐当前已交付 M02～M04 功能的基础权限。
- 必须在 M04 IQC 迁移之后执行；脚本可重复执行，并会恢复被软删除的角色权限关联。

## M05 工单号扩展

- `migrations/20261128_02_m05_work_order_no.sql`：为 `qms_inspection_order` 增加可空字段 `work_order_no VARCHAR(64)` 和索引 `idx_work_order_no`，支持 IPQC 按工单或产线生成巡检任务。
- 该迁移必须在 M04 基础表之后执行，脚本可重复执行，不增加物理外键。

## M05 IPQC 契约迁移

- `migrations/20261128_03_m05_ipqc_contract.sql`：将 IPQC 主权限调整为页面菜单，补齐首件、巡检和停线按钮权限，新增 `STOP` 停线单编码规则，并为 IPQC、品质主管和 QE 授予对应职责权限。
- 已有环境在 M05 工单号扩展之后执行该迁移；脚本已在 MySQL 8.0.46 连续执行两次验证，可重复执行。

## M06 FQC/OQC 契约迁移

- `migrations/20261128_04_m06_fqc_oqc_contract.sql`：将 FQC/OQC 列表权限调整为页面菜单，补齐 FQC 判定和 OQC 放行按钮权限，并为 FQC/OQC 检验员、品质主管和 QE 授予对应权限。
- M06 复用 `qms_inspection_order`、`qms_inspection_result`、`qms_defect_record` 和 `qms_nonconformance`，不新增出货主表或物理外键；OQC 通过 `inspection_type='OQC'` 区分，NCR 来源允许 `OQC`。
- 已有环境在 M05 迁移之后执行该迁移；脚本已在 MySQL 8.0.46 连续执行并核对中文权限名称，可重复执行。

## M07 NCR/MRB 契约迁移

- `migrations/20261128_05_m07_ncr_mrb_contract.sql`：将 NCR 列表权限调整为页面菜单，补齐 MRB 评审和处置执行按钮权限，品质主管与 QE 获得完整操作权限，IQC、IPQC、FQC/OQC 获得只读列表权限。
- M07 复用 `qms_nonconformance`、`qms_inspection_order`、`qms_defect_record` 和 `qms_capa`，不新增字段或物理外键；NCR 页面按 `source_type='NCR'`、`source_id` 只读展示关联 CAPA，完整 CAPA 写入由 M08 提供。
- 已有环境在 M06 迁移之后执行该迁移；脚本已在 MySQL 8.0.46 执行并核对中文权限名称，可重复执行。

## M08 客诉/8D/CAPA 契约迁移

- `migrations/20261128_06_m08_complaint_8d_capa_contract.sql`：将客诉主权限调整为页面菜单，补齐客诉登记、回复、8D 列表、保存、提交审核以及 CAPA 列表、保存、验证权限，品质主管与 QE 获得完整操作权限。
- M08 复用 `qms_complaint`、`qms_8d_report` 和 `qms_capa`，保留软删除和审计字段。
- 部署独立客户回复前执行 `migrations/20261130_01_m08_complaint_reply_content.sql`。历史 `remark` 混有备注和回复，原值保留在原字段，新增回复写入 `reply_content`。
- 表关系通过 `qms_8d_report.complaint_id`、`qms_capa.source_type/source_id` 逻辑关联，服务端负责存在性、状态流转和字段完整性校验。
- 已有环境在 M07 迁移之后执行该迁移；脚本可重复执行，并会恢复品质主管与 QE 的 M08 权限关联。

## M09 实验室测试契约迁移

- `migrations/20261128_07_m09_lab_testing_contract.sql`：新增 SAMPLE、TEST 编码规则，将实验室样品列表设为 `pages/lab/index` 页面菜单，补齐样品承认、测试任务完成、设备校准等 6 个有效权限，并授权品质主管、QE 和实验室角色。
- M09 复用冻结表 `qms_lab_sample`、`qms_test_task`、`qms_test_result` 和 `qms_equipment`，不新增表、字段或物理外键；表统一保留 `qms_` 前缀、软删除和审计字段。
- 执行 `migrations/20261130_02_m09_lab_intake.sql` 后，已具备样品承认或测试完成权限的角色获得对应的样品登记或任务创建权限。
- 样品、测试任务和结果通过 `sample_id`、`task_id` 逻辑关联；设备通过 `owner_id` 关联用户。服务端负责状态机、字段完整性和关联存在性校验。
- 已有环境在 M08 迁移之后执行该迁移；脚本已在 MySQL 8.0.46 连续执行两次验证幂等性。

## M10 体系文件与稽核契约迁移

- `migrations/20261128_08_m10_document_audit_contract.sql`：新增 DOC、AUDIT 编码规则，将体系文件列表设为 `pages/document/index` 页面菜单，补齐文件保存、稽核列表和稽核保存权限。
- 品质主管、QE 获得体系文件与稽核完整操作权限；IQC、IPQC、FQC/OQC、实验室和供应商品质获得体系文件只读权限。
- M10 复用冻结表 `qms_document`、`qms_audit_record`，不新增表、字段或物理外键；文件通过 `file_id`、稽核通过 `report_file_id` 关联附件，服务端负责存在性和状态流转校验。
- 已有环境在 M09 迁移之后执行该迁移；脚本已在 MySQL 8.0.46 连续执行两次验证幂等性。

## M11 NPI 契约迁移

- `migrations/20261128_09_m11_npi_contract.sql`：新增 NPI 编码规则，将 NPI 列表设为 `pages/npi/index` 页面菜单，补齐 `npi:list`、`npi:save` 权限，并授权品质主管和 QE。
- M11 复用冻结表 `qms_npi_project`，不新增表、字段或物理外键；阶段、SIP、负责人、产品和客户均通过逻辑关联与 Service 状态机校验。
- 已有环境在 M10 迁移之后执行该迁移；脚本已在 MySQL 8.0.46 连续执行两次验证幂等性。

## M12 供应商质量契约迁移

- `migrations/20261128_10_m12_supplier_quality_contract.sql`：将供应商质量列表设为 `pages/supplier-quality/index` 页面菜单，补齐 `sup:assess:*`、`sup:improve:*` 操作权限，并授权品质主管、QE 和供应商品质角色。
- M12 复用冻结表 `qms_supplier_assess`、`qms_supplier_improve`，不新增表、字段或物理外键；ASSESS 与 IMPROVE 编码规则分别生成考核单号和整改单号。
- 考核和服务通过供应商、考核人、来源记录进行逻辑关联；服务端负责加权计算、等级映射、低评级自动整改、整改状态机和验证结果校验。
- 已有环境在 M11 迁移之后执行该迁移；脚本已在 MySQL 8.0.46 连续执行两次验证幂等性，并恢复角色权限关联。

## M13 品质数据看板契约迁移

- `migrations/20261128_11_m13_quality_dashboard_contract.sql`：将品质数据看板设为 `pages/quality-dashboard/index` 页面菜单，补齐 `stat:*`、`stat:kpi:list` 权限，并授权管理员、品质主管和 QE。
- 迁移同时幂等补齐五类 KPI 目标：良率、不良率、客诉及时率、8D 按期关闭率、供应商合格率。
- M13 复用冻结表 `qms_quality_stat`、`qms_kpi_target`，不新增表、字段或物理外键；统计快照由 `qms:quality-stat:build` 任务预计算。
- 已有环境在 M12 迁移之后执行该迁移；脚本已在 MySQL 8.0.46 连续执行两次验证幂等性。

## M14 报表导出契约迁移

- `migrations/20261128_12_m14_report_export_contract.sql`：将报表导出设为 `pages/report/index` 页面菜单，补齐 `report:export` 权限，并授权管理员、品质主管和 QE。
- `migrations/20261128_13_m14_expand_file_mime_type.sql`：在启用报表导出前执行，将 `qms_file.mime_type` 扩至 128 字符，以完整保存 XLSX MIME 类型。已有更宽字段时无需调整，脚本可重复执行。
- M14 复用冻结表 `qms_file` 登记导出任务、`file_path`、文件大小和申请人，不新增表、字段或物理外键；数据库保持 41 张表。
- 异步任务元数据保存在 `storage/report-exports/`，生成结果保存在 `public/storage/export/`，后台命令为 `qms:report:export`。
- 已有环境在 M13 迁移之后执行该迁移；脚本可重复执行并恢复角色权限关联。
