WSL 环境下 FastAdmin 三端联动配置模板（固定版）

本模板仅含已验证的通过项；请按步骤执行。新增或更改配置需先在测试环境验证再上线。

一、目标与范围
- 在 Windows 机器上用 WSL2 部署 FastAdmin 后端，提供 HTTPS API 与静态资源。
- 打通三端：后台（Web 管理）、微信小程序、Android App，共用同一线上域名与数据。
- 统一图片与附件路径策略：数据库优先存相对路径 `/uploads/...`，前端按域名拼接为线上 HTTPS 资源。

二、域名与网络规划
- 线上主域名：`https://yiqilishi.com.cn`（统一 HTTPS，禁止 HTTP 明文）。
- 端口与协议：`80` 自动跳转到 `443`；仅暴露 `443` 给外部访问。
- 内部/开发地址禁止入库：`127.0.0.1`、`localhost`、`192.168.*`、`10.*`、`172.16-31.*`。
- 静态路径约定：所有上传文件对外路径以 `'/uploads/'` 开头；后台默认上传目录为 `public/uploads`。

三、WSL 环境与基础软件
- 安装 WSL2：在 Windows 功能开启“适用于 Linux 的 Windows 子系统”和“虚拟机平台”，重启后执行：
  - `wsl --install -d Ubuntu-22.04`
  - `wsl --set-default-version 2`
- 在 WSL 中安装必需软件：
  - `sudo apt update && sudo apt install -y nginx mysql-server php-fpm php-cli php-curl php-gd php-mbstring php-xml php-zip php-mysql php-fileinfo ca-certificates`
- 时区与基础设置：
  - `sudo timedatectl set-timezone Asia/Shanghai`
  - PHP 配置：`date.timezone = Asia/Shanghai`，`cgi.fix_pathinfo = 0`，`post_max_size` 与 `upload_max_filesize` ≥ `20M`。

四、代码与目录结构（WSL 内）
- 将项目放置在 WSL 家目录，例如：`/home/ubuntu/yiqilishi/backend/prod_minimal`。
- Web 根目录指向：`/home/ubuntu/yiqilishi/backend/prod_minimal/public`。
- 上传目录：`/home/ubuntu/yiqilishi/backend/prod_minimal/public/uploads`，确保可写：
  - `sudo chown -R www-data:www-data public/uploads`
  - `sudo chmod -R 755 public/uploads`

五、Nginx 配置模板（已验证）
- 文件：`/etc/nginx/sites-available/yiqilishi.conf`（并链接到 `sites-enabled`）：
```
server {
    listen 80;
    server_name yiqilishi.com.cn;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name yiqilishi.com.cn;
    root /home/ubuntu/yiqilishi/backend/prod_minimal/public;
    index index.php index.html;

    ssl_certificate     /etc/nginx/ssl/yiqilishi.crt;
    ssl_certificate_key /etc/nginx/ssl/yiqilishi.key;
    ssl_protocols TLSv1.2 TLSv1.3;

    client_max_body_size 20m;

    location / {
        try_files $uri $uri/ /index.php?s=$uri&$args;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php-fpm.sock;
    }

    location ~* \.(js|css|png|jpg|jpeg|gif|svg|ico|woff|woff2)$ {
        expires 30d;
        access_log off;
    }
}
```
- 验证并重载：`sudo nginx -t && sudo systemctl reload nginx`

六、MySQL 初始化
- 创建数据库与用户（示例）：
```
CREATE DATABASE yiqilishi CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
CREATE USER 'yiqi'@'%' IDENTIFIED BY '强密码';
GRANT ALL PRIVILEGES ON yiqilishi.* TO 'yiqi'@'%';
FLUSH PRIVILEGES;
```
- 导入数据：使用 `mysql -u yiqi -p yiqilishi < beifenxianshang222666.sql` 或 phpMyAdmin 导入。
- 规范检查：确保业务表存在（如 `fa_prize`、`fa_attachment`），并将历史内网地址清空或替换为 `/uploads/...`。

七、FastAdmin 项目配置
- 环境文件：`backend/prod_minimal/.env`（示例）：
```
APP_DEBUG = false
DB_HOST = 127.0.0.1
DB_NAME = yiqilishi
DB_USER = yiqi
DB_PASS = （你的密码）
DB_PORT = 3306
APP_URL = https://yiqilishi.com.cn
```
- 站点配置：`backend/prod_minimal/config/site.php` 关键项：
  - `upload.maxsize` ≥ `20MB`
  - `upload.ext` 包含图片常见后缀
  - `upload.cdnurl` 为空或填写 `https://yiqilishi.com.cn`
  - `upload.url` 固定为 `'/uploads'`（不含双斜杠）
- 运行目录与日志：`runtime` 自动生成；若权限问题，确认 PHP-FPM 用户对 `runtime` 可写。

八、统一的图片/附件路径策略（强制）
- 入库策略：
  - 优先保存相对路径：`/uploads/2025/xx/..`。
  - 若保存完整 URL，必须是 `https://yiqilishi.com.cn/...`。
- 前端拼接：
  - 当字段为相对路径时，小程序与 App 统一拼接：`baseUrl + path`，其中 `baseUrl = 'https://yiqilishi.com.cn'`。
- 纠偏脚本（已提供）：
  - `backend/prod_minimal/scripts/fix_all_dev_urls.sql`（纯 SQL 版）
  - `backend/prod_minimal/scripts/fix_urls_prize_only.sql`（仅奖品表核心版）
- 常见异常修正：双斜杠 `//uploads/...` 可用：
  - `UPDATE fa_prize SET prize_image = CONCAT('/', TRIM(LEADING '/' FROM prize_image)) WHERE prize_image LIKE '//%';`

九、微信小程序配置（已验证）
- 合法域名（开发与生产均需）：
  - `request合法域名`：`https://yiqilishi.com.cn`
  - `downloadFile合法域名`：`https://yiqilishi.com.cn`
  - 如使用 WebSocket：`wss://yiqilishi.com.cn`
- 资源加载：前端收到相对路径时拼接为 `https://yiqilishi.com.cn/uploads/...`；拒绝加载 `http://` 或内网地址。
- 图片占位与回退：若为空或 404，显示 `public/assets/fallback_prizes/*` 回退图片，不要将回退图写入数据库。

十、Android App 配置（已验证）
- API 基址：`https://yiqilishi.com.cn`，启用 TLS 校验；Network Security Config 仅允许 HTTPS。
- 图片加载：对相对路径统一拼接 `baseUrl`；Glide/Coil 配置允许 `https` 与本地缓存；禁止 `http://`。
- 文件上传：目标为 `https://yiqilishi.com.cn` 下的后端上传接口；表单字段与后端保持一致。

十一、后台管理与运维规范
- 上传目录持久化与备份：
  - 每日备份 `public/uploads` 与数据库（全量或增量）。
- 禁止项：
  - 禁止在数据库或配置中出现 `gWRGDVqZTd.php` 之类的动态入口作为 API 或上传路径。
  - 禁止保存 `http://127.0.0.1`、`http://localhost`、`http://192.168.*` 等开发/内网地址。
- 脚本执行建议：
  - 执行 SQL 修复脚本前，务必 `BACKUP`；大库分批次执行，避开业务高峰。

十二、日志与故障排查（清单）
- Nginx：`/var/log/nginx/error.log`、`access.log`；关注 404/502。
- PHP-FPM：`/var/log/php*-fpm.log`；关注权限与扩展缺失。
- FastAdmin/ThinkPHP：`backend/prod_minimal/runtime/log`；接口报错与 SQL 详情。
- 常见问题与处理：
  - 图片仍显示占位图：检查数据库是否为 `/uploads/...` 或完整 `https://yiqilishi.com.cn/...`；清理双斜杠与内网地址；确认文件存在于 `public/uploads`。
  - 404 路由：确认 Nginx `try_files` 与 `index.php?s=$uri&$args` 已启用。
  - phpMyAdmin 报“Undefined index: statement”：属显示层提示，避免使用动态 `PREPARE/EXECUTE`，改用纯 SQL。

十三、上线验收清单（必须全部通过）
- 访问 `https://yiqilishi.com.cn` 返回 200，自动跳转 HTTPS 正常。
- 后端上传新图片，生成路径以 `/uploads/` 开头，能在浏览器直接访问。
- 小程序真机请求成功，图片显示正确且均为 HTTPS。
- App 网络请求与图片加载成功，无 `http://` 资源。
- 数据库检查：
  - `SELECT COUNT(*) FROM fa_prize WHERE prize_image REGEXP '^(http://|https://)(127\\.0\\.0\\.1|localhost|192\\.168\\.|10\\.|172\\.(1[6-9]|2[0-9]|3[0-1])\\.)';` 结果为 `0`。
  - `SELECT COUNT(*) FROM fa_prize WHERE prize_image LIKE '//%';` 结果为 `0`。
- Nginx/SSL 配置通过语法检查，无错误日志波动。

十四、变更与回滚
- 任何配置与脚本变更需记录在 `backend/prod_minimal/fix_history/` 并注明执行人、时间、影响范围。
- 发生故障立即回滚到最近一次可用的数据库与 `uploads` 备份。

附：hosts（仅本机调试使用，禁止入库）
- Windows `C:\Windows\System32\drivers\etc\hosts` 示例：
```
# 仅限本机调试
127.0.0.1 yiqilishi.local
```
- Nginx 调试域名可指向 `yiqilishi.local`，但请确保数据库不保存该主机名。

本模板到此为止；如需扩展（CDN、对象存储、灰度流量等），请先完成专项验证后再纳入固定版。