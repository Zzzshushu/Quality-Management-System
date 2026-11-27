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
