param(
  [string]$Base = 'http://127.0.0.1:3001/socket.io/?EIO=4&transport=polling',
  [string]$DeviceId = 'DEV-TEST-LOCAL-001',
  [int]$SleepMs = 600,
  [string]$OrderId = $null
)

$ErrorActionPreference = 'Stop'

function Open-Client {
  param([string]$Base)
  $resp = Invoke-WebRequest -UseBasicParsing -Headers @{ 'Accept'='*/*'; 'User-Agent'='Mozilla/5.0 (Windows NT 10.0; Win64; x64) PowerShell'; 'Origin'='http://127.0.0.1:3001'; 'Referer'='http://127.0.0.1:3001/' } -Uri $Base
  $content = $resp.Content
  # 兼容 Engine.IO 长度前缀与纯包格式
  $json = $null
  if ($content.Length -ge 2 -and $content[0] -eq '0') {
    $json = $content.Substring(1)
  } else {
    $firstBrace = $content.IndexOf('{')
    if ($firstBrace -ge 0) { $json = $content.Substring($firstBrace) }
  }
  if (-not $json) { throw "握手解析失败: $content" }
  return (ConvertFrom-Json $json).sid
}
function Send-Post {
  param([string]$Url,[string]$Body)
  try {
    Invoke-WebRequest -UseBasicParsing -Method Post -ContentType 'text/plain;charset=UTF-8' -Headers @{ 'Accept'='*/*'; 'Origin'='http://127.0.0.1:3001'; 'Referer'='http://127.0.0.1:3001/' } -Uri $Url -Body $Body -ErrorAction Stop
  } catch {
    Write-Output ("POST_ERR=" + $_.Exception.Message)
    return $null
  }
}
function Get-Next {
  param([string]$Url)
  $ts = [int](Get-Random)
  Invoke-WebRequest -UseBasicParsing -Headers @{ 'Accept'='*/*'; 'Origin'='http://127.0.0.1:3001'; 'Referer'='http://127.0.0.1:3001/' } -Uri ($Url + "&t=$ts")
}

$devSid = Open-Client $Base
$userSid = Open-Client $Base
$devUrl = "$Base&sid=$devSid"; $userUrl = "$Base&sid=$userSid"
try { Send-Post $devUrl '40' | Out-Null } catch { Write-Output ("POST_DEV_OPEN_ERR=" + $_.Exception.Message) }
try { Send-Post $userUrl '40' | Out-Null } catch { Write-Output ("POST_USER_OPEN_ERR=" + $_.Exception.Message) }

# 设备注册（开发模式允许临时设备）
$devReg = '42' + (ConvertTo-Json @('device_register', @{ device_id=$DeviceId; device_type='android'; force_test=$true }))
Send-Post $devUrl $devReg | Out-Null
Start-Sleep -Milliseconds $SleepMs
try { $devResp = Get-Next $devUrl } catch { Write-Output ("GET_DEV_ERR=" + $_.Exception.Message); $devResp = $null }

# 用户发起抽奖（force_test 跳过支付校验）
Write-Output ("RAW_ORDER_PARAM=" + $OrderId)
$oid = $OrderId
if (-not $oid -or $oid -eq '') { $oid = 98765 }
$startPayload = @{ device_id=$DeviceId; user_id=$userSid; openid='sim_openid'; lottery_type=1; order_id=$oid; order_amount=2.0; force_test=$true }
Send-Post $userUrl ('42' + (ConvertTo-Json @('start_lottery', $startPayload))) | Out-Null
Start-Sleep -Milliseconds $SleepMs

# 直接回传中奖结果（不依赖轮询解析lottery_command）
# 使用内联构造，避免变量为 $null 导致数组第二项为 null
$lotteryObjJson = (ConvertTo-Json @{ user_id=$userSid; device_id=$DeviceId; order_id=$oid; result='win'; prize_info=@{ id=3; name='本地脚本奖品'; image='https://example.com/local.png' } } -Depth 6 -Compress)
$lotteryRes = '42' + '["lottery_result",' + $lotteryObjJson + ']'
Write-Output ("LOTTERY_RES_PAYLOAD=" + $lotteryRes)
Send-Post $devUrl $lotteryRes | Out-Null
Start-Sleep -Milliseconds $SleepMs

# 设备端读取抽奖指令（增加轮询次数）
$frames = @(); for ($i=0; $i -lt 8; $i++) { try { $r = Get-Next $devUrl; $m = [System.Text.RegularExpressions.Regex]::Matches($r.Content, '42\[[\s\S]*?\]'); foreach ($x in $m) { $frames += $x.Value } } catch { Write-Output ("GET_DEV_LOOP_ERR=" + $_.Exception.Message) } ; Start-Sleep -Milliseconds $SleepMs }
$lotteryCmd = $null
$cmdData = $null
foreach ($f in $frames) {
  if ($f.StartsWith('42[')) {
    try {
      $arr = ConvertFrom-Json ($f.Substring(2))
      if ($arr.Count -ge 2 -and $arr[0] -eq 'lottery_command') { $lotteryCmd = $f; $cmdData = $arr[1]; break }
    } catch {}
  }
}

# 从抽奖指令中提取用户与订单（用于结果回传定向）
$cmdUserId = $null; $cmdOrderId = $null
if ($cmdData) {
  $cmdUserId = $cmdData.user_id
  $cmdOrderId = $cmdData.order_id
}

# 设备回传中奖结果（定向到抽奖指令中的用户与订单）
$targetUser = if ($cmdUserId) { $cmdUserId } else { $userSid }
$targetOrderId = if ($cmdOrderId) { $cmdOrderId } else { $oid }
$lotteryObjJson2 = (ConvertTo-Json @{ user_id=$targetUser; device_id=$DeviceId; order_id=$targetOrderId; result='win'; prize_info=@{ id=3; name='本地脚本奖品'; image='https://example.com/local.png' } } -Depth 6 -Compress)
$lotteryRes = '42' + '["lottery_result",' + $lotteryObjJson2 + ']'
Send-Post $devUrl $lotteryRes | Out-Null
Start-Sleep -Milliseconds $SleepMs

# 用户端读取事件与结果（增加轮询次数）
$userFrames = @(); for ($i=0; $i -lt 6; $i++) { try { $ur = Get-Next $userUrl; $um = [System.Text.RegularExpressions.Regex]::Matches($ur.Content, '42\[[\s\S]*?\]'); foreach ($x in $um) { $userFrames += $x.Value } } catch { Write-Output ("GET_USER_LOOP_ERR=" + $_.Exception.Message) } ; Start-Sleep -Milliseconds $SleepMs }
$userSent = $userFrames | Where-Object { $_ -match '^42\["lottery_sent",' } | Select-Object -First 1
$userStarted = $userFrames | Where-Object { $_ -match '^42\["game_started",' } | Select-Object -First 1
$userResult = $userFrames | Where-Object { $_ -match '^42\["lottery_result",' } | Select-Object -First 1

Write-Output ("DEV_SID=" + $devSid)
Write-Output ("USER_SID=" + $userSid)
Write-Output ("DEV_REG_RESP=" + $devResp.Content)
Write-Output ("BASE_URL=" + $Base)
Write-Output ("DEV_URL=" + $devUrl)
Write-Output ("USER_URL=" + $userUrl)
Write-Output ("ORDER_ID_SENT=" + $oid)
Write-Output ("LOTTERY_CMD=" + $lotteryCmd)
Write-Output ("USER_SENT=" + $userSent)
Write-Output ("USER_STARTED=" + $userStarted)
Write-Output ("USER_RESULT=" + $userResult)
Write-Output ("USER_FRAMES=" + ([string]::Join(' || ', $userFrames)))