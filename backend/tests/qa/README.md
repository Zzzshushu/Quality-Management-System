# QMS 自动化测试套件

本套件用于执行需求文档第 11 章规定的自动化回归，并将测试用例、轮次和执行日志保存到独立数据库 `qms_qa`。正式 `qms` 数据库继续保持 41 张业务表，不新增测试管理表。

## 覆盖范围

- PHP 语法、PHPUnit 单元测试和数据库冻结契约。
- 公共接口、登录/Token、401/403、字典、编码和员工权限闭环。
- M01–M14 全部业务模块与 IQC → NCR → CAPA、客诉 → 8D → CAPA 等跨模块流程。
- 数据范围、CORS、请求限流、发布门禁、性能和备份/告警检查。
- 前端 ESLint、Prettier、H5 和微信小程序构建。
- UAT 人工验收不包含在本套件内，继续使用 `docs/uat-checklist.md`。

## 执行

完整回归需用本机独立业务测试库（库名 `qms_test` 或 `qms_test_自定义后缀`，后缀使用小写字母和数字）。先导入业务建表、迁移和初始化数据，并准备测试账号。业务 SQL 中面向共享环境的建库及 `USE qms` 语句，须在测试副本中改为测试库名。

使用同一份隔离环境配置运行后端和测试编排器。后端监听 `127.0.0.1`，默认端口为 8000，也可通过环境变量 `API_BASE_URL` 指定其他本机端口。`.env` 中设置本机 `DB_HOST`、测试 `DB_NAME` 和至少 32 字符的独立 `QMS_QA_KEY`。运行用例前会校验当前 API 和脚本数据库指向同一个测试库。前端依赖需已安装，M08 用例需要通过环境变量提供 `QMS_TEST_USERNAME` 与 `QMS_TEST_PASSWORD`。

```powershell
php tests/qa/run-qa-suite.php --dry-run
php tests/qa/run-qa-suite.php
php tests/qa/run-qa-suite.php --case=QA-M04-001
```

`--dry-run` 只列出用例，无需连接数据库。实际执行默认把用例与日志写入 `qms_qa`。可用 `--db=qms_qa_dev` 指定其他结果库：

```powershell
php tests/qa/run-qa-suite.php --db=qms_qa_dev
```

## 数据表

- `qms_qa_test_case`：测试用例主档。
- `qms_qa_test_run`：测试轮次与汇总。
- `qms_qa_test_run_item`：每条用例的命令、退出码、耗时、标准输出和错误输出。

查看最近一轮结果：

```sql
SELECT run_no, status, total_count, passed_count, failed_count, skipped_count,
       started_at, finished_at
FROM qms_qa_test_run
ORDER BY id DESC
LIMIT 1;

SELECT case_no, status, duration_ms, failure_reason
FROM qms_qa_test_run_item
WHERE run_id = (
  SELECT id FROM qms_qa_test_run ORDER BY id DESC LIMIT 1
)
ORDER BY id;
```
