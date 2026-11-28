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
- CAPA 数据按 `source_type='NCR'`、`source_id` 只读展示，写入接口和表单归开发 B。

完整接口见 `docs/api/openapi.yaml`。

## 启动

```powershell
composer install
php think qms:create-admin admin 系统管理员 --password "至少十位强密码"
php think run -H 127.0.0.1 -p 8000
```

## 检查

```powershell
php tools/lint.php
php vendor\bin\phpunit
```
