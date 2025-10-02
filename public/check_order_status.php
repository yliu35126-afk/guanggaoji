<?php
header('Content-Type: text/html; charset=UTF-8');

// 数据库配置
$host = '127.0.0.1';
$dbname = 'tv923';
$username = 'tv923';
$password = '123456';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 查询最新的订单
    $order_id = 'ORDER_20251003013925124621';
    
    echo "查询订单状态: $order_id\n\n";
    
    $stmt = $pdo->prepare("SELECT * FROM fa_order WHERE order_id = ?");
    $stmt->execute([$order_id]);
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($order) {
        echo "订单信息:\n";
        echo "- 订单ID: " . $order['order_id'] . "\n";
        echo "- 支付状态: " . $order['pay_status'] . "\n";
        echo "- 订单状态: " . $order['order_status'] . "\n";
        echo "- 订单金额: " . $order['order_amount'] . "\n";
        echo "- 创建时间: " . date('Y-m-d H:i:s', $order['createtime']) . "\n";
        echo "- 更新时间: " . date('Y-m-d H:i:s', $order['updatetime']) . "\n";
        echo "- 支付时间: " . ($order['pay_time'] ? date('Y-m-d H:i:s', $order['pay_time']) : '未支付') . "\n";
        echo "- 微信OpenID: " . ($order['openid'] ?: '无') . "\n";
        echo "- 设备码: " . ($order['device_code'] ?: '无') . "\n";
        echo "- 奖品ID: " . ($order['prize_id'] ?: '无') . "\n";
        echo "- 奖品名称: " . ($order['prize_name'] ?: '无') . "\n";
        
        // 如果有奖品ID，查询奖品详情
        if ($order['prize_id']) {
            $stmt2 = $pdo->prepare("SELECT * FROM fa_prize WHERE id = ?");
            $stmt2->execute([$order['prize_id']]);
            $prize = $stmt2->fetch(PDO::FETCH_ASSOC);
            
            if ($prize) {
                echo "\n奖品详情:\n";
                echo "- 奖品名称: " . $prize['name'] . "\n";
                echo "- 奖品类型: " . $prize['type'] . "\n";
                echo "- 奖品价值: " . $prize['value'] . "\n";
                echo "- 奖品状态: " . $prize['status'] . "\n";
            }
        }
    } else {
        echo "未找到订单: $order_id\n";
    }
    
} catch (PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage();
}
?>