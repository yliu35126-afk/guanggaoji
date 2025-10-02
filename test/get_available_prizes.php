<?php
// 查询可用奖品并更新测试订单
try {
    $pdo = new PDO(
        "mysql:host=localhost;dbname=tv923;charset=utf8mb4",
        "tv923",
        "8CaYtyeTrX3At4Wx"
    );
    
    echo "=== 查询可用奖品 ===\n";
    
    // 查询可用奖品
    $stmt = $pdo->query('SELECT id, prize_name, status FROM fa_prize WHERE status = 1 LIMIT 5');
    $prizes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($prizes)) {
        echo "未找到可用奖品，创建测试奖品...\n";
        
        // 创建测试奖品
        $stmt = $pdo->prepare('INSERT INTO fa_prize (prize_name, prize_image, stock_quantity, random_probability, status, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?, ?)');
        $currentTime = time();
        $stmt->execute([
            '测试奖品',
            '/uploads/test.jpg',
            100,
            50.00,
            1,
            $currentTime,
            $currentTime
        ]);
        
        $prizeId = $pdo->lastInsertId();
        echo "创建测试奖品成功，ID: $prizeId\n";
    } else {
        echo "可用奖品列表:\n";
        foreach ($prizes as $prize) {
            echo "ID: {$prize['id']}, 名称: {$prize['prize_name']}, 状态: {$prize['status']}\n";
        }
        $prizeId = $prizes[0]['id'];
        echo "选择奖品ID: $prizeId\n";
    }
    
    echo "\n=== 更新测试订单 ===\n";
    
    // 更新测试订单的奖品信息
    $stmt = $pdo->prepare('UPDATE fa_order SET prize_id = ?, prize_name = ? WHERE verification_code = ?');
    $prizeName = $prizes[0]['prize_name'] ?? '测试奖品';
    $result = $stmt->execute([$prizeId, $prizeName, 'TEST_CODE_323033']);
    
    if ($result) {
        echo "测试订单更新成功\n";
        echo "奖品ID: $prizeId\n";
        echo "奖品名称: $prizeName\n";
        
        // 验证更新结果
        $stmt = $pdo->prepare('SELECT * FROM fa_order WHERE verification_code = ?');
        $stmt->execute(['TEST_CODE_323033']);
        $order = $stmt->fetch(PDO::FETCH_ASSOC);
        
        echo "\n更新后的订单信息:\n";
        echo "订单ID: {$order['id']}\n";
        echo "核销码: {$order['verification_code']}\n";
        echo "支付状态: {$order['pay_status']}\n";
        echo "核销状态: {$order['verification_status']}\n";
        echo "奖品ID: {$order['prize_id']}\n";
        echo "奖品名称: {$order['prize_name']}\n";
    } else {
        echo "测试订单更新失败\n";
    }
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}