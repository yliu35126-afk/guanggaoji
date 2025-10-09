# API 批量测试脚本（PowerShell）
# 运行：pwsh -NoProfile -File scripts/api_batch_test.ps1

# 统一控制台输出为 UTF-8，避免中文乱码
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
$OutputEncoding = [System.Text.Encoding]::UTF8
$PSDefaultParameterValues['Out-File:Encoding'] = 'utf8'

$Base = "http://127.0.0.1:8000/index.php/api"

# 允许通过环境变量覆盖 Base（例如线上联调）
if ($env:API_BASE -and $env:API_BASE.Trim() -ne '') { $Base = $env:API_BASE }

$Results = @()

function Test-Endpoint($Method, $Path, $Body) {
    $entry = @{ method = $Method; path = $Path; status = $null; body = $null; parsed = $null; error = $null; ms = $null }
    Write-Host "=== $Method $Path ==="
    try {
        $sw = [System.Diagnostics.Stopwatch]::StartNew()
        if ($Method -eq 'GET') {
            $r = Invoke-WebRequest -UseBasicParsing -Method Get -Uri ($Base + $Path)
        } elseif ($Method -eq 'POST') {
            $r = Invoke-WebRequest -UseBasicParsing -Method Post -Uri ($Base + $Path) -Body $Body -ContentType 'application/x-www-form-urlencoded'
        } else {
            throw "Unsupported method: $Method"
        }
        $sw.Stop()
        $entry.status = $r.StatusCode
        $entry.body = $r.Content
        $entry.ms = $sw.ElapsedMilliseconds
        try { $entry.parsed = ($r.Content | ConvertFrom-Json) } catch { $entry.parsed = $null }
        Write-Host ("Status: " + $r.StatusCode)
        Write-Host ("Body: " + $r.Content)
    } catch {
        $entry.error = $_.Exception.Message
        Write-Host ("Error: " + $_.Exception.Message)
    }
    $global:Results += $entry
}

# 模块：设备
Test-Endpoint 'GET' '/device/info' $null
Test-Endpoint 'POST' '/device/info' 'device_id=DEV_TEST_001'
Test-Endpoint 'POST' '/device/init' 'device_id=DEV_TEST_001'
Test-Endpoint 'GET' '/device/currentConfig?device_id=DEV_TEST_001' $null
Test-Endpoint 'GET' '/device/devicelist?page=1&limit=5' $null
Test-Endpoint 'GET' '/device/profitprizes?amount=20&device_id=DEV_TEST_001' $null
Test-Endpoint 'GET' '/device/shareContent?device_id=DEV_TEST_001' $null
Test-Endpoint 'POST' '/device/updateLocation' 'device_id=DEV_TEST_001&lat=31.2304&lng=121.4737'

# 模块：奖品
Test-Endpoint 'GET' '/prizeapi/list?device_id=DEV_TEST_001' $null
Test-Endpoint 'GET' '/prizeapi/list?config_id=5&device_id=DEV_TEST_001' $null

# 模块：抽奖（尽量使用最小参数）
Test-Endpoint 'POST' '/device/smartLottery' 'device_id=DEV_TEST_001&amount=20'
Test-Endpoint 'POST' '/device/roundLottery' 'device_id=DEV_TEST_001&amount=20&round=1'
Test-Endpoint 'POST' '/device/randomLottery' 'device_id=DEV_TEST_001&amount=20'
Test-Endpoint 'POST' '/device/startgame' 'device_id=DEV_TEST_001&ip_address=1.2.3.4'

# 输出机器可读 JSON 汇总
$ReportPath = "scripts/api_batch_report.json"
# 防御：若变量被覆盖为空，使用脚本目录默认路径
if (-not $ReportPath -or $ReportPath -eq '') {
    $ReportPath = Join-Path $PSScriptRoot 'api_batch_report.json'
}
$Json = $Results | ConvertTo-Json -Depth 6
Set-Content -Path $ReportPath -Value $Json -Encoding UTF8
Write-Host "=== 测试完成，报告已生成：$ReportPath ==="