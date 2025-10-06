param(
  [string]$Port = "3001"
)

$ErrorActionPreference = 'SilentlyContinue'

$workdir = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $workdir

$logDir = Join-Path $workdir 'logs'
New-Item -ItemType Directory -Force -Path $logDir | Out-Null
$logFile = Join-Path $logDir 'ws.log'

# 选择 Node 可执行路径：优先本地便携版，其次 phpstudy_pro 指定路径
$portableNode = Join-Path $workdir '.node/node.exe'
$phpstudyNode = 'D:\phpstudy_pro\Extensions\nodejs\node-v22.11.0-win-x64\node.exe'
$nodeExe = $null
if (Test-Path $portableNode) { $nodeExe = $portableNode }
elseif (Test-Path $phpstudyNode) { $nodeExe = $phpstudyNode }
else { $nodeExe = $null }

if (-not $nodeExe) {
  Write-Output 'NODE_NOT_FOUND => 请安装 Node 或配置路径到 .node/node.exe 或 D:\phpstudy_pro\Extensions\nodejs\node-v22.11.0-win-x64\node.exe'
  return
}

$env:NODE_ENV = 'development'
$env:ENABLE_DEBUG_ROUTES = 'true'

# 后台启动 Node，并将输出写入日志文件
Start-Process -FilePath 'cmd.exe' -ArgumentList '/c', '"' + $nodeExe + '" "' + (Join-Path $workdir 'server.js') + '" >> "' + $logFile + '" 2>&1' -WorkingDirectory $workdir -WindowStyle Hidden

Start-Sleep -Milliseconds 800

# 简单状态与握手检查
$net = netstat -ano | findstr (":" + $Port)
Write-Output ("LISTEN_" + $Port + " => " + $net)

try {
  $ts = Get-Random
  # 使用与服务器版本一致的 Engine.IO v4 轮询握手，返回 200
  $uri = "http://127.0.0.1:" + $Port + "/socket.io/?EIO=4&transport=polling&t=" + $ts
  $resp = Invoke-WebRequest -Uri $uri -UseBasicParsing -Method Get -TimeoutSec 5
  Write-Output ("HTTP => " + $resp.StatusCode + " | LEN => " + $resp.Content.Length)
} catch {
  Write-Output ("HANDSHAKE_FAIL => " + $_.Exception.Message)
}