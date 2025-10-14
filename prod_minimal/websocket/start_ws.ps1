# 启动 WebSocket 服务脚本
param(
    [string]$Port = "2025"
)

Write-Host "Starting WebSocket server on port $Port..."
$env:PORT=$Port
$env:WS_PORT=$Port
node server.js