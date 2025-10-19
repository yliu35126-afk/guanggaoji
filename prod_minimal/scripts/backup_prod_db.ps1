Param(
  [Parameter(Mandatory=$true)][string]$Host,
  [Parameter()][int]$Port = 3306,
  [Parameter(Mandatory=$true)][string]$User,
  [Parameter(Mandatory=$true)][string]$Password,
  [Parameter(Mandatory=$true)][string]$Database,
  [Parameter()][string]$OutDir = "F:\fuwuqi09-26\extracted\backend\prod_minimal\docs",
  [switch]$Force
)

function Find-MySqlDumpExe {
  # Prefer PATH
  $cmd = (Get-Command mysqldump.exe -ErrorAction SilentlyContinue)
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
      $found = Get-ChildItem -Path $base -Filter mysqldump.exe -Recurse -ErrorAction SilentlyContinue | Select-Object -First 1 -ExpandProperty FullName
      if ($found) { return $found }
    }
  }
  return $null
}

# Ensure output directory exists
if (-not (Test-Path $OutDir)) { New-Item -ItemType Directory -Path $OutDir | Out-Null }

$mysqldump = Find-MySqlDumpExe
if (-not $mysqldump) {
  Write-Error "未找到 mysqldump.exe，请在 PATH 中添加或安装 MySQL 客户端。"
  exit 1
}

$timestamp = Get-Date -Format 'yyyyMMdd-HHmmss'
$outFile = Join-Path $OutDir "prod-backup-$($Database)-$timestamp.sql"

Write-Host "将备份线上数据库到: $outFile" -ForegroundColor Cyan

if (-not $Force) {
  Write-Host "提示：将执行线上备份导出。若无需交互请添加 -Force 跳过此提示。" -ForegroundColor Yellow
}

# Use cmd redirection for reliability
$cmdLine = '"' + $mysqldump + '" --host=' + $Host + ' --port=' + $Port + ' -u' + $User + ' -p' + $Password + ' --single-transaction --routines --triggers --default-character-set=utf8mb4 ' + $Database + ' > "' + $outFile + '"'
$proc = Start-Process -FilePath cmd.exe -ArgumentList @('/c', $cmdLine) -NoNewWindow -Wait -PassThru

if ($proc.ExitCode -ne 0) {
  Write-Error "mysqldump 执行失败，退出码: $($proc.ExitCode)"
  exit $proc.ExitCode
}

Write-Host "备份成功：$outFile" -ForegroundColor Green