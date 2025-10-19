Param(
  [Parameter(Mandatory=$true)][string]$Host,
  [Parameter()][int]$Port = 3306,
  [Parameter(Mandatory=$true)][string]$User,
  [Parameter(Mandatory=$true)][string]$Password,
  [Parameter(Mandatory=$true)][string]$Database,
  [Parameter()][string]$SqlFile = "F:\fuwuqi09-26\extracted\backend\prod_minimal\docs\beifenxianshang-after-fix-20251018-220748.sql",
  [switch]$Force
)

function Find-MySqlExe {
  $cmd = (Get-Command mysql.exe -ErrorAction SilentlyContinue)
  if ($cmd) { return $cmd.Source }
  $candidates = @(
    'C:\Program Files\MySQL',
    'C:\Program Files (x86)\MySQL',
    'D:\phpstudy_pro\Extensions',
    'C:\xampp\mysql\bin',
    'D:\',
    'C:\Users\Administrator'
  )
  foreach ($base in $candidates) {
    if (Test-Path $base) {
      $found = Get-ChildItem -Path $base -Filter mysql.exe -Recurse -ErrorAction SilentlyContinue | Select-Object -First 1 -ExpandProperty FullName
      if ($found) { return $found }
    }
  }
  return $null
}

if (-not (Test-Path $SqlFile)) {
  Write-Error "找不到 SQL 文件: $SqlFile"
  exit 1
}

$mysqlExe = Find-MySqlExe
if (-not $mysqlExe) {
  Write-Error "未找到 mysql.exe，请在 PATH 中添加或安装 MySQL 客户端。"
  exit 1
}

Write-Host "将把本地 SQL 导入线上：$Host:$Port/$Database" -ForegroundColor Cyan
Write-Host "SQL 文件：$SqlFile" -ForegroundColor Cyan

if (-not $Force) {
  Write-Host "警告：此操作会覆盖线上数据。若确认执行请添加 -Force 跳过此提示。" -ForegroundColor Yellow
}

# Use cmd redirection for reliability
$cmdLine = '"' + $mysqlExe + '" --host=' + $Host + ' --port=' + $Port + ' -u' + $User + ' -p' + $Password + ' --default-character-set=utf8mb4 ' + $Database + ' < "' + $SqlFile + '"'
$proc = Start-Process -FilePath cmd.exe -ArgumentList @('/c', $cmdLine) -NoNewWindow -Wait -PassThru

if ($proc.ExitCode -ne 0) {
  Write-Error "mysql 导入失败，退出码: $($proc.ExitCode)"
  exit $proc.ExitCode
}

Write-Host "导入成功。建议：清理线上缓存（ThinkPHP runtime）、重启 PHP-FPM/Nginx。" -ForegroundColor Green