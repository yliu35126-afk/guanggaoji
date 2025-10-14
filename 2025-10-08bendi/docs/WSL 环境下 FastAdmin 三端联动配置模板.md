《WSL 环境下 FastAdmin 三端联动配置模板.md》
# ===== FastAdmin 环境配置头 =====
ENV_MODE: local
# 可选值：
#   local = 本地WSL环境（localhost）
#   test  = 测试服务器环境（https://test.yiqilishi.com.cn）
#   prod  = 线上正式环境（https://yiqilishi.com.cn）
# =================================

一、系统架构概述
服务	容器名	端口	功能
Nginx	fastadmin_nginx	80	网站入口、API反向代理
PHP-FPM	fastadmin_php	9000	运行 FastAdmin 框架
MySQL	fastadmin_mysql	3306	数据库服务
Redis	fastadmin_redis	6379	缓存与Session
Node.js	fastadmin_websocket	3001	WebSocket 实时通信
PhpMyAdmin	fastadmin_phpmyadmin	8080	数据库可视化管理

系统支持：

后台管理系统

小程序 / H5 前端

WebSocket 实时通信

Docker + WSL 联动开发

二、默认访问路径
目标	URL
后台登录入口	http://localhost/gWRGDVqZTd.php
后台订单页	http://localhost/gWRGDVqZTd.php/order?ref=addtabs
API 接口	http://localhost/index.php/api/...
WebSocket 通信	ws://localhost:3001/socket.io/
三、Nginx 配置模板（/docker/nginx/conf.d/default.conf）
server {
    listen 80;
    server_name localhost;
    root /var/www/html/public;
    index index.php index.html;

    location /gWRGDVqZTd.php {
        try_files $uri $uri/ /gWRGDVqZTd.php?$query_string;
        fastcgi_pass fastadmin_php:9000;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location /index.php/api {
        try_files $uri $uri/ /index.php?$query_string;
        fastcgi_pass fastadmin_php:9000;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    }

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location /socket.io/ {
        proxy_pass http://fastadmin_websocket:3001/socket.io/;
        proxy_http_version 1.1;
        proxy_set_header Upgrade $http_upgrade;
        proxy_set_header Connection "upgrade";
        proxy_set_header Host $host;
    }
}

四、Docker Compose 模板
version: "3.8"

services:
  fastadmin_nginx:
    image: nginx:latest
    container_name: fastadmin_nginx
    ports:
      - "80:80"
    volumes:
      - ./docker/nginx/conf.d:/etc/nginx/conf.d
      - .:/var/www/html
    depends_on:
      - fastadmin_php

  fastadmin_php:
    build: ./docker/php
    container_name: fastadmin_php
    volumes:
      - .:/var/www/html
    environment:
      - TZ=Asia/Shanghai
    depends_on:
      - fastadmin_mysql
      - fastadmin_redis

  fastadmin_mysql:
    image: mysql:5.7
    container_name: fastadmin_mysql
    ports:
      - "3306:3306"
    environment:
      MYSQL_DATABASE: 202510042239
      MYSQL_USER: 202510042239
      MYSQL_PASSWORD: 202510042239
      MYSQL_ROOT_PASSWORD: root
    volumes:
      - ./docker/mysql/data:/var/lib/mysql
    command: ["--character-set-server=utf8", "--collation-server=utf8_general_ci"]

  fastadmin_redis:
    image: redis:latest
    container_name: fastadmin_redis
    ports:
      - "6379:6379"

  fastadmin_websocket:
    build: ./backend/websocket
    container_name: fastadmin_websocket
    ports:
      - "3001:3001"
    command: ["node", "server.js"]

  phpmyadmin:
    image: phpmyadmin/phpmyadmin
    container_name: fastadmin_phpmyadmin
    ports:
      - "8080:80"
    environment:
      - PMA_HOST=fastadmin_mysql

五、环境变量模板（.env）
[app]
debug = 0
trace = 0
domain = http://localhost

[database]
hostname = fastadmin_mysql
database = 202510042239
username = 202510042239
password = 202510042239
hostport = 3306
prefix = fa_
charset = utf8
debug = 0

[cache]
type = redis
host = fastadmin_redis
port = 6379
password =
select = 0
prefix = fastadmin
expire = 0

六、Socket 联动规则（统一通信协议）
模式	协议	地址	路径
local	ws	ws://localhost:3001	/socket.io/
test	wss	wss://test.yiqilishi.com.cn	/socket.io/
prod	wss	wss://yiqilishi.com.cn	/socket.io/
七、前端统一环境配置（frontend/config/environment.js）
const CURRENT_ENV = 'local'; // local / test / prod

const config = {
  local: {
    websocketUrl: 'ws://localhost:3001/socket.io/',
    apiBaseUrl: 'http://localhost/index.php/api'
  },
  test: {
    websocketUrl: 'wss://test.yiqilishi.com.cn/socket.io/',
    apiBaseUrl: 'https://test.yiqilishi.com.cn/index.php/api'
  },
  prod: {
    websocketUrl: 'wss://yiqilishi.com.cn/socket.io/',
    apiBaseUrl: 'https://yiqilishi.com.cn/index.php/api'
  }
};

export default config[CURRENT_ENV];

八、自动切换机制说明

项目中有 switch_env.sh 脚本，
脚本会自动读取本文件头部的：

ENV_MODE: local


根据此字段修改：

.env

frontend/config/environment.js

Docker 环境变量（如 domain）

示例执行命令：

bash switch_env.sh

九、验证流程（切换后执行）
验证项目	指令 / 地址	结果
后台访问	http://localhost/gWRGDVqZTd.php	登录页加载正常
API 测试	http://localhost/index.php/api/test/ping	返回 JSON
Socket 连接	ws://localhost:3001/socket.io/	连接成功
数据库连接	docker exec -it fastadmin_mysql mysql -u202510042239 -p202510042239	连接正常
缓存测试	docker exec -it fastadmin_redis redis-cli	响应正常
十、系统说明

本模板文件为三端统一环境描述文件

任何部署操作（AI自动化脚本、DevOps、CI/CD）都应以此文件为准

文件内容被脚本自动解析执行

切换环境只需修改 ENV_MODE 值

严禁直接改 .env 与 environment.js，所有修改应通过此模板触发

文件用途：环境切换总控
维护人：控局者（大哥）
版本号：v2.0
最后更新：2025-10-11