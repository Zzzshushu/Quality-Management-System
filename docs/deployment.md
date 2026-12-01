# QMS 生产部署与运维手册

本文档对应需求文档第 11、12 章。生产环境固定采用 PHP 8.0、ThinkPHP 8、MySQL 8.0、Nginx + PHP-FPM、uni-app H5；数据库使用 `qms`、表前缀 `qms_`，不允许增加物理外键。

## 1. 发布前检查

服务器必须安装以下 PHP 扩展：

```text
pdo_mysql mbstring gd bcmath zip
```

发布流水线至少执行：

```bash
cd backend
composer install --prefer-dist --optimize-autoloader
php tools/lint.php
php vendor/bin/phpunit --configuration phpunit.xml

cd ../frontend
npm ci
npm run build:h5
```

构建产物验证完成后，生产目录再执行 `composer install --no-dev --classmap-authoritative` 并运行 `php think qms:release:check`。仓库当前以 `package-lock.json` 锁定前端依赖，因此部署命令使用 npm；如组织统一改用 pnpm，必须先提交 `pnpm-lock.yaml` 并同步更新 CI，不能在发布时临时切换包管理器。

`qms:release:check` 会检查 PHP 版本/扩展、数据库连通性、41 张基线表、物理外键、存储目录写权限、JWT 密钥、`APP_DEBUG`、CORS 白名单和限流开关。任意一项失败时命令返回非 0，禁止继续发布。

## 2. 目录与权限

推荐的部署目录：

```text
/var/www/qms/
  backend/
  frontend/dist/build/h5/
  database/
```

PHP-FPM 用户需要对以下目录具有读写权限：

```bash
chown -R www-data:www-data /var/www/qms/backend/runtime
chown -R www-data:www-data /var/www/qms/backend/storage
chown -R www-data:www-data /var/www/qms/backend/public/storage
chmod -R 750 /var/www/qms/backend/runtime /var/www/qms/backend/storage
```

`proc_open` 不得被禁用，M14 报表导出依赖它启动后台命令。运行时导出的任务文件位于 `backend/storage/report-exports/`，结果文件位于 `backend/public/storage/export/`，两者均不得提交到 Git。

## 3. 环境配置

以 `backend/.env.example` 为模板创建 `backend/.env`，生产至少确认：

```dotenv
APP_DEBUG=false
APP_TRACE=false
APP_TIMEZONE=Asia/Shanghai
JWT_SECRET=<至少32位随机字符串>
DB_HOST=<数据库地址>
DB_PORT=3306
DB_NAME=qms
DB_USER=<数据库账号>
DB_PASSWORD=<数据库密码>
DB_CHARSET=utf8mb4
DB_PREFIX=qms_
CACHE_DRIVER=file
UPLOAD_MAX_SIZE=20971520
CORS_ALLOWED_ORIGINS=https://qms.example.com
RATE_LIMIT_ENABLED=true
RATE_LIMIT_DEFAULT=1000
RATE_LIMIT_LOGIN=30
RATE_LIMIT_WINDOW=60
```

生产环境禁止使用 `*` 作为 CORS 来源，禁止开启 `APP_DEBUG` 和 `APP_TRACE`。多台应用服务器部署时建议将缓存切换为 Redis，以保证全局限流计数一致。

## 4. 数据库初始化

新环境按以下顺序执行；所有 SQL 均固定 `qms` 库和 `qms_` 表前缀：

```bash
mysql -u root -p < database/qms_schema.sql
mysql -u root -p qms < database/seed.sql
mysql -u root -p qms < database/seed_m03.sql
for file in $(find database/migrations -maxdepth 1 -name '*.sql' | sort); do
  mysql -u root -p qms < "$file"
done
```

随后创建管理员：

```bash
cd backend
php think qms:create-admin admin 系统管理员 --password '<至少十位强密码>'
```

已有环境只能按文件名顺序执行尚未执行的增量迁移。迁移脚本必须可重复执行，不允许新增物理外键，也不允许直接修改已上线的冻结建表脚本。

## 5. Nginx 示例

```nginx
server {
    listen 443 ssl http2;
    server_name qms.example.com;

    root /var/www/qms/frontend/dist/build/h5;
    index index.html;
    client_max_body_size 25m;

    ssl_certificate     /etc/nginx/ssl/qms.crt;
    ssl_certificate_key /etc/nginx/ssl/qms.key;

    location / {
        try_files $uri $uri/ /index.html;
    }

    location ^~ /storage/ {
        return 404;
    }

    location /api/ {
        root /var/www/qms/backend/public;
        try_files $uri $uri/ /index.php?s=$uri&$args;

        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /var/www/qms/backend/public/index.php;
        fastcgi_param REQUEST_URI $request_uri;
        fastcgi_pass unix:/run/php/php8.0-fpm.sock;
        fastcgi_read_timeout 180s;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}

server {
    listen 80;
    server_name qms.example.com;
    return 301 https://$host$request_uri;
}
```

上传和普通导出请求超时建议为 180 秒；大于 5 分钟的后台任务由 ThinkPHP 命令执行，不占用 Web 请求。静态附件目录禁止执行 PHP。

## 6. 启动与探活

```bash
systemctl enable --now php8.0-fpm nginx
nginx -t
curl -fsS https://qms.example.com/api/health
```

健康检查成功时返回 HTTP 200、`code=0` 和 `data.status=ok`；数据库不可用时仍返回 HTTP 200，但业务 `code=503`、`data.status=degraded`。该接口不返回表名、连接参数或其他敏感信息，并已加入限流豁免。

发布附件权限变更时，同步更新 Nginx 配置并重载，确保 `/storage/` 不直出文件。附件和 Excel 使用 `GET /api/file/download?id=<文件ID>` 凭登录令牌下载。版本升级前已生成的报表需要重新导出。

## 7. 定时任务

每天凌晨生成前一日的日、周、月质量统计：

```cron
0 2 * * * cd /var/www/qms/backend && /usr/bin/php think qms:quality-stat:build >> /var/log/qms-quality-stat.log 2>&1
```

报表导出由在线请求派发，失败日志位于 `backend/runtime/log/report-export.err.log`。禁止将 `qms:quality-stat:build` 安排为分钟级高频任务；补算指定日期时可手工传入 `YYYY-MM-DD`。

## 8. 备份与恢复

数据库全量备份使用内置命令，密码通过 `MYSQL_PWD` 交给 `mysqldump`，不会出现在进程参数中。先配置：

```dotenv
BACKUP_DIR=/backup/qms/database
DB_BACKUP_RETENTION_DAYS=30
MYSQLDUMP_BINARY=/usr/bin/mysqldump
```

执行备份：

```bash
cd /var/www/qms/backend
php think qms:database:backup
```

命令生成 `qms-YYYYMMDD_HHMMSS.sql.gz`，并只清理备份目录内匹配该格式且超过保留期的文件。保留期低于 30 天时自动按 30 天执行。备份目录不得位于 Web 根目录。

同时启用 binlog。备份使用 MySQL 8.0.26 或更新版本的 `mysqldump`，备份账号需要读取复制位点和短暂获取全局读锁所需的权限。增量恢复从 SQL 头部的快照位点开始。旧备份中标为 `Binlog position at backup completion` 的位点需要人工核对，不能作为自动增量恢复的起点。

MySQL 配置建议：

```ini
server-id=1
log_bin=mysql-bin
binlog_expire_logs_seconds=2592000
```

附件每日增量备份：

```bash
rsync -a --delete /var/www/qms/backend/public/storage/ /backup/qms/attachments/current/
rsync -a --delete /var/www/qms/backend/storage/report-exports/ /backup/qms/export-tasks/current/
```

至少每季度演练一次恢复：在隔离库导入全量备份，回放所需 binlog，核对 41 张表、管理员登录、关键单据附件和报表导出。备份文件应复制到异机或对象存储，不能只保存在应用服务器。

定时备份示例：

```cron
10 2 * * * cd /var/www/qms/backend && /usr/bin/php think qms:database:backup >> /var/log/qms-database-backup.log 2>&1
20 2 * * * cd /var/www/qms/backend && /usr/bin/php think qms:backup:attachments >> /var/log/qms-attachment-backup.log 2>&1
```

备份校验与附件备份：

```bash
cd /var/www/qms/backend
php think qms:backup:verify /backup/qms/database/qms-20261128_020000.sql.gz
php think qms:backup:attachments
```

## 9. 日志与监控

- 应用日志按天切割，文件配置保留 90 个日志文件；生产同时接入 Nginx access/error 日志轮转。
- 操作审计写入 `qms_operation_log`，嵌套密码、Token、Authorization、文件内容等字段已脱敏，审计数据长期留存。
- 监控 `/api/health` 状态、接口 5xx 比例、PHP-FPM 进程数、MySQL 慢查询、连接数、磁盘使用率、CPU/内存和报表导出失败日志。
- 建议告警阈值：健康检查连续 2 次失败、接口错误率 5 分钟超过 2%、磁盘使用率超过 80%、慢查询持续增长、PHP-FPM 队列持续积压。
- 告警通道接入企业微信或飞书，并记录告警接收人和升级路径。

告警命令：

```bash
cd /var/www/qms/backend
php think qms:alert:check --error-rate=2.5 --disk-usage=85 --slow-queries=2 --health-failures=2 --fpm-queue=1
php think qms:alert:send "部署完成" "QMS 新版本已发布"
```

`ALERT_WEBHOOK` 必须为企业微信或飞书机器人 HTTPS 地址；未配置时命令只输出告警内容，不会伪装为发送成功。

性能验收入口：

```bash
cd backend
php tests/performance.php
```

默认验证 14 个常用查询的 P95 不超过 1000ms，并发送 50 个并发用户信息请求；可通过 `PERF_P95_MS`、`PERF_CONCURRENT` 和 `PERF_CONCURRENT_MAX_MS` 调整验收阈值。

本地 `php think run` 是单进程开发服务器，不能代表生产并发能力；50 并发验收必须在 PHP-FPM + Nginx 的预发布环境执行并记录结果。

## 10. 发布与回滚

1. 在测试环境完成 PHPUnit、M01-M14 集成回归和 H5 构建。
2. 备份数据库与附件，执行增量迁移。
3. 切换到新版本静态资源和后端代码，清理框架缓存。
4. 执行 `qms:release:check`，完成登录、列表、上传、导出四项冒烟。
5. 监控 15 分钟；失败时回滚代码，数据库只在存在反向迁移且已演练时回滚。

严禁在发布过程中删除 `backend/storage/report-exports/` 或 `backend/public/storage/` 中的用户文件。
