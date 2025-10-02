<?php
// 检查测试订单是否存在
try {
    $pdo = new PDO(
        "mysql:host=localhost;dbname=tv923;charset=utf8mb4",
        "tv923",
        "8CaYtyeTrX3At4Wx"
    );
    
    $stmt = $pdo->prepare('SELECT * FROM fa_order WHERE verification_code = ?');
    $stmt->execute(['TEST_CODE_323033']);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($result) {
        echo "找到测试订单:\n";
        echo "ID: " . $result['id'] . "\n";
        echo "订单号: " . $result['order_id'] . "\n";
        echo "核销码: " . $result['verification_code'] . "\n";
        echo "支付状态: " . $result['pay_status'] . "\n";
        echo "核销状态: " . $result['verification_status'] . "\n";
        echo "设备ID: " . $result['device_id'] . "\n";
    } else {
        echo "未找到测试订单，核销码: TEST_CODE_323033\n";
        
        // 查看最近的订单
        $stmt2 = $pdo->query('SELECT * FROM fa_order ORDER BY id DESC LIMIT 5');
        $recent = $stmt2->fetchAll(PDO::FETCH_ASSOC);
        echo "\n最近的5个订单:\n";
        foreach ($recent as $order) {
            echo "ID: {$order['id']}, 核销码: {$order['verification_code']}, 状态: {$order['pay_status']}\n";
        }
    }
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}