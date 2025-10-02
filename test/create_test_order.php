<?php
// 创建测试订单和核销码

try {
    // 使用websocket配置中的数据库连接信息
    $pdo = new PDO(
        "mysql:host=localhost;dbname=tv923;charset=utf8mb4",
        "tv923",
        "8CaYtyeTrX3At4Wx"
    );
    
    $code = 'TEST_CODE_' . substr(time(), -6);
    $orderId = 'TEST_ORDER_' . time();
    
    echo "开始创建测试订单...\n";
    
    // 先检查表结构
    $checkSql = "DESCRIBE fa_order";
    $checkStmt = $pdo->query($checkSql);
    $columns = $checkStmt->fetchAll(PDO::FETCH_COLUMN);
    echo "fa_order表字段: " . implode(', ', $columns) . "\n";
    
    $sql = 'INSERT INTO fa_order (order_id, device_id, verification_code, pay_status, verification_status, order_amount, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?, ?, ?)';
    $stmt = $pdo->prepare($sql);
    $result = $stmt->execute([$orderId, 'TEST001', $code, 'paid', 0, 10.00, time(), time()]);
    
    if ($result) {
        echo "测试订单创建成功\n";
        echo "订单ID: {$orderId}\n";
        echo "核销码: {$code}\n";
        echo "设备ID: TEST001\n";
        echo "支付状态: paid\n";
        echo "核销状态: 0 (未核销)\n";
        
        // 更新测试页面中的核销码
        $testFile = '../public/integration_test.html';
        $content = file_get_contents($testFile);
        $content = preg_replace('/code: \'[^\']*\'/', "code: '{$code}'", $content);
        file_put_contents($testFile, $content);
        echo "已更新测试页面中的核销码\n";
    } else {
        echo "测试订单创建失败\n";
        $errorInfo = $stmt->errorInfo();
        echo "错误信息: " . $errorInfo[2] . "\n";
    }
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}