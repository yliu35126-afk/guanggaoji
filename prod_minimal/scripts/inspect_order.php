<?php
// 用于按订单号查询订单与奖品信息，并输出关键字段
require __DIR__ . '/../thinkphp/base.php';
$cfgFile = __DIR__ . '/../application/database.php';
if (!file_exists($cfgFile)) { fwrite(STDERR, "database.php not found\n"); exit(1); }
$cfg = include $cfgFile;
\think\Db::setConfig($cfg);
require_once __DIR__ . '/../application/common.php';

function normalize_prize_name($name) {
  if (!$name) return '';
  // 去掉类似 " ~ ¥0.01" 这样的附加信息
  $pos = mb_strpos($name, ' ~');
  if ($pos !== false) {
    return mb_substr($name, 0, $pos);
  }
  return $name;
}

$orderId = $argv[1] ?? getenv('ORDER_ID') ?? '';
if (!$orderId) { fwrite(STDERR, "Usage: php scripts/inspect_order.php <ORDER_ID>\n"); exit(1); }

try {
  $o = \think\Db::name('order')->where('order_id', $orderId)->find();
  if (!$o) { echo json_encode(['found'=>false,'order_id'=>$orderId], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n"; exit(0); }

  $prize = null;
  $prizeImageRaw = '';
  if (!empty($o['prize_id'])) {
    $prize = \think\Db::name('prize')->where('id', $o['prize_id'])->find();
  }
  if (!$prize) {
    $pn = normalize_prize_name($o['prize_name'] ?? '');
    if ($pn) {
      $prize = \think\Db::name('prize')->where('prize_name', $pn)->find();
    }
  }
  if ($prize) {
    $prizeImageRaw = $prize['image'] ?? ($prize['pic_url'] ?? ($prize['prize_image'] ?? ''));
  }
  // 后端 Orders 接口的取图逻辑：优先奖品表，其次订单自身图片
  $finalImage = $prizeImageRaw ?: ($o['image'] ?? ($o['prize_image'] ?? ''));
  if ($finalImage) {
    // 统一转为完整URL（支持 CDN 域名拼接）
    $finalImage = cdnurl($finalImage, true);
  }

  $data = [
    'found' => true,
    'order' => [
      'order_id' => $o['order_id'],
      'internal_id' => $o['id'],
      'openid' => $o['openid'] ?? '',
      'device_id' => $o['device_id'] ?? '',
      'order_amount' => (float)($o['order_amount'] ?? 0),
      'pay_status' => $o['pay_status'] ?? '',
      'order_status' => (int)($o['order_status'] ?? 0),
      'lottery_result' => $o['lottery_result'] ?? '',
      'prize_id' => (int)($o['prize_id'] ?? 0),
      'prize_name' => $o['prize_name'] ?? '',
      'image_fields' => [
        'order.image' => $o['image'] ?? null,
        'order.prize_image' => $o['prize_image'] ?? null,
        'prize.image' => $prize['image'] ?? null,
        'prize.pic_url' => $prize['pic_url'] ?? null,
        'prize.prize_image' => $prize['prize_image'] ?? null,
      ],
      'resolved_image_url' => $finalImage ?: null,
    ],
    'prize' => $prize ? [
      'id' => $prize['id'],
      'prize_name' => $prize['prize_name'] ?? '',
    ] : null,
  ];

  echo json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_PRETTY_PRINT) . "\n";
} catch (\Throwable $e) {
  fwrite(STDERR, 'Query error: ' . $e->getMessage() . "\n");
  exit(1);
}