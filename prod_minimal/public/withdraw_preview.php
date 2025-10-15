<?php
// 简易提现记录预览页（用于本地验证UI与数据）
// 访问示例：/withdraw_preview.php?user_id=1

header('Content-Type: text/html; charset=utf-8');
header('Access-Control-Allow-Origin: *');

$userId = isset($_GET['user_id']) ? trim($_GET['user_id']) : '';
$apiBase = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/');
$apiUrl = $apiBase . '/index.php/api/withdraw/records?user_id=' . urlencode($userId ?: '1');

function fetchJson($url) {
    $ctx = stream_context_create([
        'http' => [
            'method' => 'GET',
            'timeout' => 5,
            'header' => "Accept: application/json\r\n"
        ]
    ]);
    $data = @file_get_contents($url, false, $ctx);
    if (!$data) return null;
    $json = json_decode($data, true);
    return $json;
}

$resp = fetchJson($apiUrl);
$records = [];
if (is_array($resp)) {
    if (isset($resp['data']['records']) && is_array($resp['data']['records'])) {
        $records = $resp['data']['records'];
    } elseif (isset($resp['code']['records']) && is_array($resp['code']['records'])) {
        $records = $resp['code']['records'];
    }
}

?><!doctype html>
<html lang="zh-CN">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>提现记录预览</title>
  <style>
    body { font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, 'Helvetica Neue', Arial, 'Noto Sans', 'PingFang SC', 'Microsoft YaHei', sans-serif; background:#f6f7fb; margin:0; padding:24px; }
    .container { max-width: 680px; margin: 0 auto; }
    .header { display:flex; align-items:center; justify-content:space-between; margin-bottom:16px; }
    .title { font-size:20px; font-weight:600; }
    .sub { color:#666; font-size:13px; }
    .card { background:#fff; border-radius:12px; box-shadow:0 6px 16px rgba(0,0,0,0.06); padding:16px; margin-bottom:12px; }
    .row { display:flex; align-items:center; justify-content:space-between; }
    .amount { font-size:18px; font-weight:600; }
    .badge { padding:4px 10px; border-radius:20px; font-size:12px; font-weight:600; }
    .badge.success { background:#e6ffed; color:#27ae60; }
    .badge.failed { background:#ffecec; color:#e74c3c; }
    .badge.pending { background:#fff6e6; color:#e67e22; }
    .badge.cancelled { background:#eef2f6; color:#95a5a6; }
    .meta { margin-top:8px; color:#666; font-size:13px; }
    .reason { margin-top:8px; color:#e74c3c; font-size:13px; }
    .empty { text-align:center; color:#999; padding:24px; }
    .toolbar { margin-bottom:16px; }
    .toolbar input { width: 260px; padding:8px 10px; border-radius:8px; border:1px solid #ddd; }
  </style>
</head>
<body>
  <div class="container">
    <div class="header">
      <div class="title">提现记录预览</div>
      <div class="sub">user_id：<?php echo htmlspecialchars($userId ?: '1'); ?></div>
    </div>
    <div class="toolbar">
      <form method="get">
        <input type="text" name="user_id" placeholder="输入用户ID或OpenID" value="<?php echo htmlspecialchars($userId); ?>" />
        <button type="submit">查询</button>
      </form>
    </div>
    <?php if (!$records || count($records) === 0): ?>
      <div class="card empty">暂无提现记录</div>
    <?php else: foreach ($records as $it): ?>
      <?php
        $status = $it['status'] ?? '';
        $badgeClass = 'failed';
        $badgeText = $it['status_text'] ?? $status;
        if ($status === 'SUCCESS') { $badgeClass = 'success'; }
        elseif ($status === 'WAIT_USER_CONFIRM' || $status === 'PENDING') { $badgeClass = 'pending'; }
        elseif ($status === 'CANCELLED') { $badgeClass = 'cancelled'; }
      ?>
      <div class="card">
        <div class="row">
          <div class="amount">¥<?php echo htmlspecialchars($it['amount'] ?? '0.00'); ?></div>
          <div class="badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($badgeText); ?></div>
        </div>
        <div class="meta">
          <div>时间：<?php echo htmlspecialchars($it['create_time'] ?? ''); ?></div>
          <div>提现单号：<?php echo htmlspecialchars($it['withdraw_id'] ?? ''); ?></div>
          <?php if (!empty($it['trade_no'])): ?>
            <div>交易号：<?php echo htmlspecialchars($it['trade_no']); ?></div>
          <?php endif; ?>
        </div>
        <?php if (!empty($it['fail_reason']) || (!empty($it['remark']) && ($status === 'FAILED'))): ?>
          <div class="reason">未完成原因：<?php echo htmlspecialchars($it['fail_reason'] ?: $it['remark']); ?></div>
        <?php endif; ?>
        <?php if ($status === 'WAIT_USER_CONFIRM'): ?>
          <div class="meta">请在微信弹窗中确认收款，24小时内未确认将自动关闭</div>
        <?php endif; ?>
      </div>
    <?php endforeach; endif; ?>
  </div>
</body>
</html>