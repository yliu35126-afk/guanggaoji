@echo off
echo 正在启动Docker环境...

REM 检查Docker是否运行
docker info >nul 2>&1
if %errorlevel% neq 0 (
    echo 错误: Docker未运行，请先启动Docker Desktop
    pause
    exit /b 1
)

echo Docker已运行，开始构建和启动服务...

REM 停止现有容器
docker-compose down

REM 清理旧镜像（可选）
echo 清理旧镜像...
docker system prune -f

REM 构建并启动服务
echo 构建并启动服务...
docker-compose up -d --build --force-recreate

REM 等待服务启动
echo 等待服务启动...
timeout /t 10 /nobreak >nul

REM 显示服务状态
echo.
echo 服务状态:
docker-compose ps

echo.
echo ========================================
echo 服务访问地址:
echo ========================================
echo 前台网站: http://localhost:8080
echo 后台管理: http://localhost:8080/gWRGDVqZTd.php
echo phpMyAdmin: http://localhost:8081
echo WebSocket: ws://localhost:2346
echo ========================================
echo 数据库连接信息:
echo 主机: localhost:3307
echo 用户名: 202510042239
echo 密码: 202510042239
echo 数据库: 202510042239
echo ========================================

pause