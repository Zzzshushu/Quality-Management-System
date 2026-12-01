# QMS Backend

技术栈严格遵循需求文档：PHP 8.0、ThinkPHP 8、MySQL 8.0、PDO MySQL。

## 分层目录

```text
app/
  controller/  Controller：参数、响应和接口入口
  service/     Service：业务规则
  model/       Model：数据模型
  middleware/  Auth、Permission、AuditLog、CORS
  validate/    参数验证器
  common/      响应与请求上下文
  command/     管理命令
  exception/   统一异常
```

## 当前接口

M01 系统管理：

- 登录、退出、当前用户、修改密码。
- 用户 CRUD、启停、重置密码和数据范围。
- 角色 CRUD、权限分配。
- 部门、字典、编码规则、操作日志、附件管理。

M02 基础数据：

- 供应商、物料、产品、客户、工序、不良代码的列表、详情、保存和删除。

M03 检验标准 SIP：

- 检验项目与抽样方案列表。
- SIP 草稿新增/编辑、明细事务保存、详情。
- 发布自动作废旧生效版本，以及有效版本作废。

M04 IQC 来料检验：

- 来料批次登记与待检状态管理。
- 按物料当前生效 SIP 和抽样方案自动开单。
- 分项录入实测值/不良数量，服务端自动判定并更新批次状态。
- 不合格自动生成 NCR、缺陷记录和批次隔离，支持幂等转 NCR。

M05 IPQC 制程巡检与停线：

- 按工单、产品、工序和产线生成首件/巡检任务，自动匹配产品优先或工序优先的生效 SIP。
- 服务端检验判定、缺陷记录，以及首件/巡检任务列表和详情。
- 停线单生成、审批、驳回自动恢复、通过后恢复生产与停线分钟数计算。

M06 FQC/OQC 成品检验与出货放行：

- FQC 按工单、产品/工序和生效 SIP 创建检验并执行全检/抽检录入，服务端自动判定。
- FQC 不合格自动生成缺陷记录和 NCR；FQC 合格自动生成待执行的 OQC 出货检验任务。
- OQC 必须关联已通过的 FQC，合格才表示允许放行；不合格自动生成 OQC 来源 NCR 并禁止放行。
- OQC 复用统一检验单和结果表，`inspection_type='OQC'`，不新增出货主表。

M07 NCR/MRB 不合格与处置：

- NCR 分页列表支持来源、状态、处置方式、责任人、检验单、日期及关键字筛选，并附带检验单、工单、产品、批次、缺陷、责任人和 CAPA 关联信息。
- MRB 评审支持退货、让步、返工、挑选、报废五类处置方式，状态按待处理、评审中、已处置、已关闭流转。
- 处置执行与关闭均为服务端状态机校验，重复执行和关闭后重新评审会被拦截。
- NCR 详情按 `source_type='NCR'`、`source_id` 只读展示关联 CAPA；完整 CAPA 写入与验证由 M08 提供。

M08 客诉、8D 与 CAPA 改进闭环：

- 客诉按待处理、处理中、已回复、已关闭流转；需要 8D 的客诉保存后自动生成 8D 草稿并进入处理中。
- 8D 按进行中、待审核、已关闭流转；提交审核要求 D1-D7 完整，关闭要求 D1-D8 完整。
- 需要 8D 的客诉必须在 8D 关闭后才能关闭，服务端在回复关闭时再次校验。
- CAPA 按进行中、待验证、已关闭流转；提交验证前强制根因、措施和实际完成日期，验证无效回到进行中，验证有效关闭。
- 列表统一解析客户、产品、客诉、8D、责任人和来源单号，并返回下一步可执行动作，供前端按权限渲染。

M09 实验室测试与样品承认：

- 样品按待检、测试中、已完成、已承认流转；仅测试已完成且类型为承认的样品可执行承认。
- 测试任务按待测、测试中、已完成流转；完成任务至少写入一条测试结果，并汇总合格/不合格数量。
- 同一样品的所有测试任务完成后自动将样品置为已完成；设备量与样品状态均由 Service 状态机校验。
- 设备量具按正常、待校准、停用管理；校准后写入上次/下次校准日期并恢复为正常状态。
- 设备列表返回 `days_remaining` 和 `due_status`（OVERDUE/DUE_SOON/NORMAL/UNSCHEDULED/DISABLED），供前端显示校准预警。
- M09 复用冻结表 `qms_lab_sample`、`qms_test_task`、`qms_test_result`、`qms_equipment`，不新增表或物理外键。

M10 体系文件与稽核管理：

- 体系文件按草稿、评审、生效、作废流转；草稿可编辑，评审后锁定内容，发布生效前必须关联有效附件。
- 文件编号支持 DOC 编码规则自动生成，列表解析编制人、附件、状态和下一步动作。
- 稽核记录按计划、进行中、已完成流转；完成时强制填写实际日期，存在不符合项时必须记录稽核发现。
- 稽核单号支持 AUDIT 编码规则自动生成，列表返回逾期状态、不符合项数量、报告附件和下一步动作。
- M10 复用冻结表 `qms_document`、`qms_audit_record`，不新增表、字段或物理外键。

M11 NPI 新产品导入：

- NPI 项目从 EV 开始，按 EV → DV → PV → MP 严格逐级推进，禁止跳级与阶段回退。
- 项目支持样品评估、风险识别、试产跟进状态、负责人、产品和客户关联；NPI 编号支持 NPI 编码规则自动生成。
- 完成项目前必须进入 MP、填写样品评估/风险识别/试产跟进，并关联生效 SIP；完成后项目锁定。
- 列表返回阶段进度、完成缺项与下一步动作，服务端统一提供 `can_edit`、`can_advance`、`can_complete` 供前端按权限决策。
- M11 复用冻结表 `qms_npi_project`，不新增表或物理外键。

M12 供应商质量管理：

- 供应商考核按质量 50%、交付 30%、服务 20% 计算总分，评级为 A（≥90）、B（≥80）、C（≥70）、D（<70）。
- 同一供应商同一考核周期只允许一条有效考核记录；ASSESS 编码规则自动生成考核单号。
- D 级考核自动生成供应商整改单，同时支持从来料不良、客诉或考核来源手工发起整改，使用 IMPROVE 编码规则。
- 整改严格按待回复 → 待验证 → 已关闭流转；验证有效关闭，验证无效退回待回复并重新提交。
- 整改列表返回来源单号、供应商、截止预警、可回复/可验证动作和下一步动作；复用冻结表 `qms_supplier_assess`、`qms_supplier_improve`，不新增表或物理外键。

M13 品质数据统计与看板：

- 检验单完成/关闭后，统计任务按日、周、月生成整体、产品、工序、供应商四类 `qms_quality_stat` 快照，非整体维度通过逻辑 ID 关联主数据。
- 良率与不良率统一按 `pass_qty / inspect_qty`、`defect_qty / inspect_qty` 计算并保留三位小数；不良明细从 `qms_defect_record` 按不良代码与描述聚合。
- KPI 支持目标值与预警阈值比对；良率、客诉及时率、8D 关闭率、供应商合格率为越高越好，不良率为越低越好，返回 `OK/WARNING/ALERT/NO_DATA`。
- 看板汇总接口组合质量指标、趋势、KPI、预警与不良 Top 排名；所有统计查询只读预计算快照，避免大范围实时聚合。
- 定时任务：`php think qms:quality-stat:build [YYYY-MM-DD]`，默认生成昨天并同步刷新所在周、月快照。
- M13 复用冻结表 `qms_quality_stat`、`qms_kpi_target`，不新增表、字段或物理外键。

M14 报表与异步导出：

- `POST /api/report/export` 同时承载 `action=create` 创建任务和 `action=status` 查询进度，不增加第二条冻结路由。
- 支持检验汇总报表与不良台账，按日期、检验类型、产品、工序和供应商筛选，单次范围最长 366 天、最多 100000 行。
- 导出任务先登记到 `qms_file`，后台命令 `php think qms:report:export <task_id>` 生成原生 XLSX，申请人通过 `GET /api/file/download?id=<task_id>` 凭登录令牌下载。
- 原生 `XlsxExporter` 使用 PHP `zip` 扩展生成标准 XLSX，不新增第三方 Excel 依赖；任务超时上限 900 秒。
- M14 复用冻结表 `qms_file`，数据库仍为 41 张表，不增加字段、物理表或物理外键。

完整接口见 `docs/api/openapi.yaml`。

## 启动

```powershell
composer install
php think qms:create-admin admin 系统管理员 --password "至少十位强密码"
php think run -H 127.0.0.1 -p 8000
php think qms:quality-stat:build 2026-11-28
php think qms:report:export 123
```

## 检查

```powershell
php tools/lint.php
php vendor\bin\phpunit
php tests\performance.php
php think qms:release:check
php think qms:database:backup --binary C:\path\to\mysqldump.exe
```
