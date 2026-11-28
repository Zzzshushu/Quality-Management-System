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
php tests/m04-iqc.php
php tests/m05-ipqc.php
php tests/m06-fqc-oqc.php
php tests/m07-ncr-mrb.php
php tests/m08-complaint-8d-capa.php
php tests/m09-lab-testing.php
php tests/m10-document-audit.php
php tests/m11-npi-project.php
php tests/m12-supplier-quality.php
php tests/m13-quality-dashboard.php
php tests/m14-report-export.php
php tests/data-scope.php
php tests/release-readiness.php
php think qms:release:check
php tests/performance.php
php think qms:database:backup --binary /usr/bin/mysqldump
php think qms:backup:attachments
php think qms:backup:verify storage/backups/database/qms-YYYYMMDD_HHMMSS.sql.gz
php think qms:alert:check --error-rate=0 --disk-usage=0 --slow-queries=0
```

M03 集成测试要求本地后端运行在 `127.0.0.1:8000`，并使用远端 `qms` 数据库。脚本结束时会软删除自己创建的 SIP、明细和物料。

M04 集成测试覆盖来料批次登记、生效 SIP 开单、抽样方案数量、合格放行、不合格自动 NCR、批次隔离和 NCR 幂等转办；结束时软删除自身产生的业务数据。

M05 集成测试覆盖按工单/产线生成首件和巡检任务、SIP 明细自动带出、服务端判定、停线发起、审批、提前恢复拦截、审批后恢复、驳回自动恢复和停线时长计算；结束时软删除自身产生的业务数据。

M06 集成测试覆盖 FQC 全检/抽检判定、失败自动 NCR、合格自动生成 OQC、OQC 来源追踪、OQC 合格放行、不合格拦截与 OQC NCR、重复判定拦截；结束时软删除自身产生的检验单、结果、缺陷和 NCR。

M07 集成测试覆盖 NCR 列表与筛选、CAPA 只读关联、非法处置与责任人拦截、MRB 提交、处置执行、关闭、重复流转拦截和关闭日期；结束时软删除自身产生的 NCR 与 CAPA 测试记录。

M08 集成测试覆盖客诉登记、需要 8D 时自动生成草稿、8D 关闭前禁止关闭客诉、D1-D7 提交审核校验、D8 关闭校验、CAPA 提交验证字段校验、无效验证退回和有效验证关闭；结束时软删除自身产生的客诉、8D、CAPA 和客户测试记录。

M09 集成测试覆盖样品列表与产品解析、未完成测试禁止承认、任务完成至少一条结果、任务结果汇总、全部任务完成后样品自动完成、承认类样品放行、设备校准逾期提醒、校准日期与周期重算、状态恢复；结束时软删除自身产生的样品、测试任务、结果、设备和产品。

M10 集成测试覆盖 DOC/AUDIT 编码规则、文件草稿编辑、评审锁定、附件发布校验、生效和作废终态、稽核逾期提醒、计划/进行中/完成流转、实际日期和不符合项发现校验；结束时软删除自身产生的文件、稽核和测试附件。

M11 集成测试覆盖 NPI 编码规则、EV 起始、逐级推进、跳级与回退拦截、完成字段校验、SIP 生效校验、完成终态锁定、产品/客户/SIP 解析及阶段进度；结束时软删除自身产生的 NPI、SIP、产品和客户。

M12 集成测试覆盖加权总分与 A/B/C/D 边界、供应商/周期唯一性、D 级自动整改、ASSESS/IMPROVE 编码规则、整改回复、无效退回、有效关闭、逾期预警、手工来料整改和筛选校验；结束时软删除自身产生的供应商、考核和整改数据。

M13 集成测试覆盖登录鉴权、良率汇总、不良明细聚合、趋势、看板组合、KPI 当前值与目标/阈值判定、状态筛选及非法周期/日期范围拦截；结束时软删除自身产生的统计快照、检验单和不良记录。

M14 集成测试覆盖登录鉴权、检验汇总与不良台账异步任务、状态轮询、XLSX 包结构、`qms_file` 登记、非法报表类型、反向日期和不存在任务；结束时软删除自身产生的检验单、不良记录和附件，并删除临时导出文件。

