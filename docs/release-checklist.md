# QMS 发布检查与验收记录

本文件用于记录需求文档第 11、12 章的最终验收证据。勾选前必须保存命令输出或截图到发布记录。

## 1. 构建与自动化测试

- [x] `php tools/lint.php`：PHP 语法检查通过。
- [x] `php vendor/bin/phpunit --configuration phpunit.xml`：68 tests / 363 assertions。
- [x] `php tests/api-smoke.php`：10 assertions。
- [x] `php tests/release-readiness.php`：10 assertions。
- [x] `php tests/performance.php`：14 个常用查询 P95 小于 1000ms，50 并发无错误。
- [x] M01～M14 集成脚本全部通过，覆盖 28/18/21/19/26/25/38/31/42/38/44/26/29 assertions。
- [x] H5 构建：`npm run build:h5` 成功。

## 2. 数据库与备份

- [x] MySQL 8.0.46，41 张 `qms_` 表，0 个物理外键。
- [x] `php think qms:database:backup --binary <mysqldump>` 生成压缩全量备份。
- [x] `php think qms:backup:verify <backup-file>` 校验数据库、41 张表、无物理外键、初始化数据。
- [x] `qms:backup:verify` 已校验数据库语句、41 张表、初始化数据、无物理外键。
- [x] 在隔离环境实际导入备份并回放 binlog，完成完整恢复演练，记录见 `docs/restore-drill-record.md`。
- [x] `php think qms:backup:attachments` 生成附件与导出文件备份（2 个文件）。

## 3. 发布前检查

- [x] `/api/health` 返回 HTTP 200。
- [x] CORS 白名单、请求限流、审计脱敏测试通过。
- [x] 导出任务不存在改为 `4004`，OpenAPI 错误码枚举已包含 `429`。
- [ ] 生产环境配置 `APP_DEBUG=false`、生产 `JWT_SECRET`、HTTPS、生产 CORS 白名单。
- [ ] `php think qms:release:check` 在生产配置下通过。
- [ ] Linux + Nginx + PHP-FPM 预发布环境完成 200 在线/50 并发复测。

## 4. 告警

- [x] `qms:alert:check` 支持错误率、磁盘、慢查询、健康检查失败、PHP-FPM 队列阈值。
- [ ] 配置 `ALERT_WEBHOOK` 为企业微信或飞书机器人地址。
- [ ] 触发测试告警并确认接收。

## 5. 发布记录

| 项目         | 记录         |
| ------------ | ------------ |
| 构建提交     | 待发布时填写 |
| 发布版本     | 待发布时填写 |
| 发布人       | 待发布时填写 |
| 生产冒烟结果 | 待发布时填写 |
| UAT 签字     | 待需求方填写 |
