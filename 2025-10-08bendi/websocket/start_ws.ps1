param(
  [string]$Port = "3001"
)

$ErrorActionPreference = "SilentlyContinue"

# 统一控制台输出为 UTF-8，避免中文日志乱码
try {
  [Console]::OutputEncoding = [System.Text.Encoding]::UTF8
  $OutputEncoding = [System.Text.Encoding]::UTF8
  $PSDefaultParameterValues['Out-File:Encoding'] = 'utf8'
} catch {}

$workdir = Split-Path -Parent $MyInvocation.MyCommand.Path
Set-Location $workdir

$logDir = Join-Path $workdir "logs"
New-Item -ItemType Directory -Force -Path $logDir | Out-Null
$logFile = Join-Path $logDir "ws.log"

function Resolve-NodePath {
  param([string]$wd)
  $portableNode = Join-Path $wd ".node/node.exe"
  $phpstudyNode = "D:\\phpstudy_pro\\Extensions\\nodejs\\node-v22.11.0-win-x64\\node.exe"
  $programFilesNode = "C:\\Program Files\\nodejs\\node.exe"
  $programFilesX86Node = "C:\\Program Files (x86)\\nodejs\\node.exe"

  if (Test-Path $portableNode) { return $portableNode }
  if (Test-Path $phpstudyNode) { return $phpstudyNode }

  try {
    $cmd = (Get-Command node -ErrorAction SilentlyContinue)
    if ($cmd -and (Test-Path $cmd.Path)) { return $cmd.Path }
  } catch {}

  try {
    $whereList = (& where.exe node 2>$null)
    if ($whereList) {
      foreach ($p in $whereList) { if (Test-Path $p) { return $p } }
    }
  } catch {}

  if (Test-Path $programFilesNode) { return $programFilesNode }
  if (Test-Path $programFilesX86Node) { return $programFilesX86Node }
  return $null
}

$nodeExe = Resolve-NodePath -wd $workdir
if (-not $nodeExe) {
  Write-Output "NODE_NOT_FOUND: node.exe not found. Install Node or place .node/node.exe or configure PATH."
  return
}

Write-Output ("NODE_PATH => " + $nodeExe)

$env:NODE_ENV = "development"
$env:ENABLE_DEBUG_ROUTES = "true"
$env:FORCE_DEVICE_REGISTER = "true"
# 允许通过参数控制监听端口
$env:PORT = $Port
# 稳定性参数（可按需覆盖）
if (-not $env:PING_INTERVAL_MS) { $env:PING_INTERVAL_MS = "25000" }
if (-not $env:PING_TIMEOUT_MS) { $env:PING_TIMEOUT_MS = "120000" }
if (-not $env:RECOVERY_MAX_MS) { $env:RECOVERY_MAX_MS = "180000" }
if (-not $env:HEARTBEAT_ENFORCE_DISCONNECT) { $env:HEARTBEAT_ENFORCE_DISCONNECT = "false" }

$nodeScript = Join-Path $workdir "server.js"
Start-Process -FilePath $nodeExe -ArgumentList $nodeScript -WorkingDirectory $workdir -NoNewWindow -RedirectStandardOutput $logFile -RedirectStandardError $logFile -WindowStyle Hidden

Start-Sleep -Milliseconds 800

$net = netstat -ano | findstr (":" + $Port)
Write-Output ("LISTEN_{0} => {1}" -f $Port, $net)

try {
  $ts = Get-Random
  $uri = 'http://127.0.0.1:' + $Port + '/socket.io/?EIO=4&transport=polling&t=' + $ts
  $resp = Invoke-WebRequest -Uri $uri -UseBasicParsing -Method Get -TimeoutSec 5
  Write-Output ("HTTP => {0} | LEN => {1}" -f $resp.StatusCode, $resp.Content.Length)
} catch {
  Write-Output ("HANDSHAKE_FAIL => {0}" -f $_.Exception.Message)
}