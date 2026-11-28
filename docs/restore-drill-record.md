# QMS 数据库真实恢复演练记录

演练日期：2026-11-28

## 演练目标

验证需求文档第 12.3 节要求：数据库全量备份可导入隔离库，binlog 可回放增量数据，备份与恢复链路可用。

## 环境

- 源库：MySQL 8.0.46，`192.168.51.147:3311`，数据库 `qms`
- 隔离库：同一 MySQL 实例上的 `qms_restore_drill`，演练前已删除并重建，不触碰源库 `qms`
- 全量备份：`backend/storage/backups/database/qms-20261128_193724.sql.gz`
- binlog：`mysql-bin.000061`（`log_bin=1`，`binlog_format=ROW`）
- 备份内记录完成位点：`mysql-bin.000061:151483144`

## 执行步骤

1. 修复备份工具：备份完成后记录 `SHOW MASTER STATUS` 到备份文件注释，`qms:backup:verify` 校验该 binlog 位点。
2. 生成带 binlog 位点的全量备份：
   - `php think qms:database:backup --binary <mysqldump>`
   - 结果：`qms-20261128_193724.sql.gz`，146625 字节。
3. 校验备份文件结构：
   - `php think qms:backup:verify <backup-file>`
   - 结果：41 张表、0 个物理外键，包含初始化数据，binlog 位点校验通过。
4. 删除并重建隔离库 `qms_restore_drill`。
5. 将全量备份中的库名替换为 `qms_restore_drill` 后导入。
6. 导入后检查：
   - 表数：41
   - 物理外键：0
   - `qms_user`：30 行
   - `qms_dict_type`：14 行
   - `qms_dict_item`：42 行
   - `qms_permission`：124 行
7. 使用备份内精确位点执行增量回放：
   - `mysqlbinlog --start-position=151483144 --database=qms --rewrite-db='qms->qms_restore_drill' mysql-bin.000061`
   - 结果：回放退出码 0，无错误。
8. 回放后校验：
   - `qms_operation_log`：源库 4405 行，隔离库 4405 行
   - `qms_user`：源库 43 行，隔离库 43 行
   - 隔离库表数：41
   - 隔离库物理外键：0

## 结论

真实恢复演练通过：全量备份可导入隔离库，binlog 可按备份内精确位点回放增量数据；恢复后隔离库 41 张表、0 个外键，关键表行数与源库一致。

## 注意事项

- 旧备份 `qms-20261128_123401.sql.gz` 没有 binlog 位点，不能用于精确 PITR；生产环境应保留新格式备份。
