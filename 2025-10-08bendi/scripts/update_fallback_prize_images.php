<?php
// 更新兜底设备相关奖品的图片路径与金额字段（仅用于测试环境）
// 用法：php scripts/update_fallback_prize_images.php --config-id=26

function println($msg){ echo $msg . PHP_EOL; }

// 读取参数
$configId = 26; // 默认：0.01 元的测试分润配置
foreach ($argv as $arg) {
    if (strpos($arg, '--config-id=') === 0) {
        $configId = intval(substr($arg, strlen('--config-id=')));
    }
}

// 数据库连接（与现有脚本一致的直连配置）
$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

try {
    $db = new mysqli($host, $username, $password, $database, $port);
    if ($db->connect_error) {
        die('数据库连接失败: ' . $db->connect_error);
    }
    $db->set_charset('utf8mb4');

    // 1) 读取目标分润配置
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

    $configData = [];
    if (!empty($configDataStr)) {
        $decoded = json_decode($configDataStr, true);
        if (is_array($decoded)) { $configData = $decoded; }
    }

    if (!isset($configData['prizes'])) {
        $configData['prizes'] = [
            'supplier' => ['type' => 'supplier', 'data' => []],
            'merchant' => ['type' => 'merchant', 'data' => []],
        ];
    } else {
        foreach (['supplier','merchant'] as $key) {
            if (!isset($configData['prizes'][$key])) {
                $configData['prizes'][$key] = ['type' => $key, 'data' => []];
            } elseif (!isset($configData['prizes'][$key]['data']) || !is_array($configData['prizes'][$key]['data'])) {
                $configData['prizes'][$key]['data'] = [];
            }
        }
    }

    // 2) 收集奖品ID，并准备图片路径映射
    $prizeIds = [];
    foreach (['supplier','merchant'] as $key) {
        foreach ($configData['prizes'][$key]['data'] as $p) {
            if (isset($p['id'])) { $prizeIds[] = (int)$p['id']; }
        }
    }
    if (empty($prizeIds)) {
        println('⚠️ 分润配置下暂无奖品，不做更新。');
        $db->close();
        exit(0);
    }

    // 准备16张图片的路径（循环分配）
    $imagePaths = [];
    for ($i=1; $i<=16; $i++) {
        $idx = str_pad((string)$i, 2, '0', STR_PAD_LEFT);
        $imagePaths[] = "/assets/fallback_prizes/fallback_prize_{$idx}.png";
    }

    // 3) 更新 fa_prize.prize_image 为本地占位图
    $updatedPrize = 0; $missedPrize = 0;
    foreach ($prizeIds as $i => $pid) {
        $path = $imagePaths[$i % 16];
        $stmt = $db->prepare("UPDATE fa_prize SET prize_image=?, updatetime=? WHERE id=?");
        $now = time();
        $stmt->bind_param('sii', $path, $now, $pid);
        if ($stmt->execute()) {
            $updatedPrize++;
        } else {
            $missedPrize++;
            println("⚠️ 更新失败：prize_id={$pid} => {$stmt->error}");
        }
        $stmt->close();
    }
    println("✅ 奖品图片更新完成：成功 {$updatedPrize}，失败 {$missedPrize}");

    // 4) 同步在 config_data 内为每个奖品写入 image 与 price 字段（避免前端取不到）
    $total = 0;
    foreach (['supplier','merchant'] as $key) {
        foreach ($configData['prizes'][$key]['data'] as $i => &$p) {
            $path = $imagePaths[$i % 16];
            $p['image'] = $path;                 // 显式图片路径
            $p['price'] = (float)$lotteryAmount;  // 金额字段补齐，保持与配置金额一致
            $total++;
        }
        unset($p);
    }

    $newConfigDataStr = json_encode($configData, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
    $stmt = $db->prepare("UPDATE fa_profit_config SET config_data=?, updatetime=? WHERE id=?");
    $now = time();
    $stmt->bind_param('sii', $newConfigDataStr, $now, $configId);
    if ($stmt->execute()) {
        println("✅ 已更新分润配置 config_data（写入 {$total} 个奖品的 image/price）");
    } else {
        println("❌ 更新分润配置失败：" . $stmt->error);
    }
    $stmt->close();

    $db->close();
    println('全部完成。请在前端与后台进行验证。');
} catch (Throwable $e) {
    println('执行异常：' . $e->getMessage());
}

?>