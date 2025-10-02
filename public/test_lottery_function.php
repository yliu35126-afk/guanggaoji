<?php
// 测试抽奖功能
header('Content-Type: text/html; charset=utf-8');

// 数据库连接配置
$host = '127.0.0.1';
$dbname = 'tv923';
$username = 'tv923';
$password = '123456';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<h2>测试抽奖功能</h2>";
    
    // 查询最新的已支付订单
    $stmt = $pdo->prepare("SELECT * FROM fa_order WHERE pay_status = 'paid' ORDER BY id DESC LIMIT 1");
    $stmt->execute();
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$order) {
        echo "❌ 没有找到已支付的订单<br>";
        exit;
    }
    
    echo "✅ 找到已支付订单: " . $order['order_id'] . "<br>";
    echo "设备ID: " . $order['device_id'] . "<br>";
    echo "配置ID: " . $order['config_id'] . "<br>";
    
    // 查询设备配置
    $stmt = $pdo->prepare("SELECT * FROM fa_profit_config WHERE id = ?");
    $stmt->execute([$order['config_id']]);
    $config = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$config) {
        echo "❌ 没有找到设备配置<br>";
        exit;
    }
    
    echo "✅ 找到设备配置: " . $config['config_name'] . "<br>";
    echo "配置数据: " . $config['config_data'] . "<br>";
    
    // 解析配置数据
    $configData = json_decode($config['config_data'], true);
    if (!$configData || !isset($configData['prizes'])) {
        echo "❌ 配置数据无效<br>";
        exit;
    }
    
    // 获取奖品池（合并商家和供应商奖品）
    $prizePool = [];
    if (isset($configData['prizes']['merchant']['data'])) {
        $prizePool = array_merge($prizePool, $configData['prizes']['merchant']['data']);
    }
    if (isset($configData['prizes']['supplier']['data'])) {
        $prizePool = array_merge($prizePool, $configData['prizes']['supplier']['data']);
    }
    
    if (!$prizePool) {
        echo "❌ 奖品池配置无效<br>";
        exit;
    }
    
    echo "✅ 奖品池解析成功，共 " . count($prizePool) . " 个奖品<br>";
    
    // 从数据库获取奖品详细信息（包括概率）
    $prizeIds = array_column($prizePool, 'id');
    $stmt = $pdo->prepare("SELECT id, prize_name, winning_probability FROM fa_prize WHERE id IN (" . implode(',', array_fill(0, count($prizeIds), '?')) . ")");
    $stmt->execute($prizeIds);
    $prizeDetails = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // 创建ID到奖品详情的映射
    $prizeMap = [];
    foreach ($prizeDetails as $detail) {
        $prizeMap[$detail['id']] = $detail;
    }
    
    // 显示奖品信息（使用数据库中的概率）
    foreach ($prizePool as $index => $prize) {
        $prizeId = $prize['id'];
        $prizeName = $prizeMap[$prizeId]['prize_name'] ?? $prize['name'];
        $probability = $prizeMap[$prizeId]['winning_probability'] ?? 0;
        echo "奖品 " . ($index + 1) . ": " . $prizeName . " (概率: " . $probability . "%)<br>";
    }
    
    // 抽奖逻辑（使用数据库中的概率）
    echo "<br><h3>模拟抽奖过程</h3>";
    
    $totalProbability = 0;
    $validPrizes = [];
    
    foreach ($prizePool as $prize) {
        $prizeId = $prize['id'];
        $probability = $prizeMap[$prizeId]['winning_probability'] ?? 0;
        if ($probability > 0) {
            $validPrizes[] = [
                'id' => $prizeId,
                'name' => $prizeMap[$prizeId]['prize_name'] ?? $prize['name'],
                'probability' => $probability
            ];
            $totalProbability += $probability;
        }
    }
    
    if (empty($validPrizes)) {
        echo "❌ 没有有效的奖品（概率大于0）<br>";
        exit;
    }
    
    echo "总概率: " . $totalProbability . "%<br>";
    
    // 生成随机数
    $random = mt_rand(1, 10000); // 使用万分比
    echo "随机数: " . $random . " / 10000<br>";
    
    // 确定中奖奖品
    $currentProbability = 0;
    $winningPrize = null;
    
    foreach ($validPrizes as $prize) {
        $currentProbability += $prize['probability'] * 100; // 转换为万分比
        if ($random <= $currentProbability) {
            $winningPrize = $prize;
            break;
        }
    }
    
    if ($winningPrize) {
        echo "🎉 中奖奖品: " . $winningPrize['name'] . "<br>";
        echo "奖品ID: " . $winningPrize['id'] . "<br>";
        
        // 更新订单中奖信息
        $stmt = $pdo->prepare("UPDATE fa_order SET prize_id = ?, order_status = 2 WHERE id = ?");
        $result = $stmt->execute([$winningPrize['id'], $order['id']]);
        
        if ($result) {
            echo "✅ 订单中奖信息更新成功<br>";
        } else {
            echo "❌ 订单中奖信息更新失败<br>";
        }
        
        // 查询奖品详细信息
        $stmt = $pdo->prepare("SELECT * FROM fa_prize WHERE id = ?");
        $stmt->execute([$winningPrize['id']]);
        $prizeDetail = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($prizeDetail) {
            echo "奖品详情:<br>";
            echo "- 名称: " . $prizeDetail['prize_name'] . "<br>";
            echo "- 价值: " . ($prizeDetail['value'] ?? '未设置') . "<br>";
            echo "- 类型: " . ($prizeDetail['type'] ?? '未设置') . "<br>";
        }
        
    } else {
        echo "😢 未中奖<br>";
    }
    
} catch (PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage();
}
?>