# 启动 WebSocket 服务脚本
param(
    [string]$Port = "3001"
)

Write-Host "Starting WebSocket server on port $Port..."
$env:PORT=$Port
$env:WS_PORT=$Port

# 执行字段巡检脚本，确保 fa_device.config_id 存在
Write-Host "Checking DB schema: fa_device.config_id"
& 'D:\phpstudy_pro\Extensions\nodejs\node-v22.11.0-win-x64\node.exe' ./tools/check_and_add_config_id_column.js

# 启动新版 server_new.js（含预热逻辑）
& 'D:\phpstudy_pro\Extensions\nodejs\node-v22.11.0-win-x64\node.exe' server_new.js