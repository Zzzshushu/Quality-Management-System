# 测试说明

公共接口和业务接口按《QMS 开发文档》第 11 章分层验证：

- PHPUnit：Service 业务规则。
- Apifox/Postman：接口正向、异常和权限用例。
- 场景测试：IQC → NCR → CAPA 等跨模块流程。
- 前端：浏览器与真机手工测试。

当前公共底座优先覆盖登录、401/403、字典、文件上传、单号幂等和软删除。

## 已落地脚本

```powershell
php vendor/phpunit/phpunit/phpunit --configuration phpunit.xml
php tests/m01-m02-workflow.php
php tests/m03-sip.php
php tests/data-scope.php
```

M03 集成测试要求本地后端运行在 `127.0.0.1:8000`，并使用远端 `qms` 数据库。脚本结束时会软删除自己创建的 SIP、明细和物料。

