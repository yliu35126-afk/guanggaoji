<?php
// 种子数据：为兜底设备的0.01元模板（默认ID=26）创建16个独立测试奖品，并写入配置
// 运行：php scripts/seed_fallback_prizes.php --config-id=26

function println($msg){ echo $msg . PHP_EOL; }

$configId = 26;
foreach ($argv as $arg) {
    if (strpos($arg, '--config-id=') === 0) {
        $configId = intval(substr($arg, strlen('--config-id=')));
    }
}

$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

try {
    $db = new mysqli($host, $username, $password, $database, $port);
    if ($db->connect_error) { die('数据库连接失败: ' . $db->connect_error); }
    $db->set_charset('utf8mb4');

    // 获取分润配置
    $stmt = $db->prepare("SELECT id, config_name, lottery_amount, config_data FROM fa_profit_config WHERE id=? LIMIT 1");
    $stmt->bind_param('i', $configId);
    $stmt->execute();
    $stmt->bind_result($cfgId, $cfgName, $lotteryAmount, $configDataStr);
    if (!$stmt->fetch()) {
        $stmt->close();
        $db->close();
        die("❌ 分润配置不存在: ID={$configId}\n");
    }
    $stmt->close();
    println("目标分润配置：ID={$cfgId} 名称={$cfgName} 金额={$lotteryAmount}");

    // 已有奖品则直接退出，避免混入真实数据
    $existingPrizeCount = 0;
    if (!empty($configDataStr)) {
        $decoded = json_decode($configDataStr, true);
        if (is_array($decoded) && isset($decoded['prizes'])) {
            foreach (['supplier','merchant'] as $key) {
                if (isset($decoded['prizes'][$key]['data']) && is_array($decoded['prizes'][$key]['data'])) {
                    $existingPrizeCount += count($decoded['prizes'][$key]['data']);
                }
            }
        }
    }
    if ($existingPrizeCount > 0) {
        println("ℹ️ 分润配置已包含 {$existingPrizeCount} 个奖品，跳过种子创建以避免混淆。");
        $db->close();
        exit(0);
    }

    // 创建16个测试奖品，图片引用占位文件
    $now = time();
    $createdIds = [];
    for ($i=1; $i<=16; $i++) {
        $idx = str_pad((string)$i, 2, '0', STR_PAD_LEFT);
        $name = "测试奖品{$idx}";
        $image = "/assets/fallback_prizes/fallback_prize_{$idx}.png";
        $activityPrice = floatval($lotteryAmount);
        $status = 'normal';

        $stmt = $db->prepare("INSERT INTO fa_prize (prize_name, prize_image, activity_price, status, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->bind_param('ssdiii', $name, $image, $activityPrice, $status, $now, $now);
        if ($stmt->execute()) {
            $createdIds[] = $stmt->insert_id;
            println("✅ 新增测试奖品: {$name} (#{$stmt->insert_id})");
        } else {
            println("❌ 新增失败: {$name} => " . $stmt->error);
        }
        $stmt->close();
    }

    if (count($createdIds) === 0) {
        println('❌ 未创建任何测试奖品，退出。');
        $db->close();
        exit(1);
    }

    // 写入到分润配置 config_data（作为 merchant 奖品）
    $config = [
        'version' => '2.0',
        'prizes' => [
            'merchant' => [
                'type' => 'merchant',
                'data' => []
            ],
            'supplier' => [
                'type' => 'supplier',
                'data' => []
            ]
        ]
    ];
    foreach ($createdIds as $i => $pid) {
        $idx = str_pad((string)($i+1), 2, '0', STR_PAD_LEFT);
        $config['prizes']['merchant']['data'][] = [
            'id' => (int)$pid,
            'position' => $i+1,
            'probability' => 0, // 默认概率留空或0
            'image' => "/assets/fallback_prizes/fallback_prize_{$idx}.png",
            'price' => (float)$lotteryAmount
        ];
    }

    $newConfigDataStr = json_encode($config, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $stmt = $db->prepare("UPDATE fa_profit_config SET config_data=?, updatetime=? WHERE id=?");
    $stmt->bind_param('sii', $newConfigDataStr, $now, $configId);
    if ($stmt->execute()) {
        println("✅ 已写入分润配置奖品列表，共计16个（merchant）");
    } else {
        println("❌ 更新分润配置失败：" . $stmt->error);
    }
    $stmt->close();

    $db->close();
    println('全部完成。');
} catch (Throwable $e) {
    println('执行异常：' . $e->getMessage());
}

?>