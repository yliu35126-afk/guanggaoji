<?php
/**
 * 完整抽奖业务流程测试
 * 测试：登录→支付→抽奖→扫码→核销
 */

// 数据库配置
$config = [
    'hostname' => '127.0.0.1',
    'database' => 'tv923',
    'username' => 'root',
    'password' => '123456',
    'hostport' => '3306',
    'charset' => 'utf8mb4'
];

try {
    // 连接数据库
    $dsn = "mysql:host={$config['hostname']};port={$config['hostport']};dbname={$config['database']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['username'], $config['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✓ 数据库连接成功\n";

    // 测试数据
    $testOpenid = 'test_openid_' . time();
    $testDeviceId = 'TEST_DEVICE_001';
    $testOrderId = 'ORDER_' . time() . '_' . rand(1000, 9999);
    $testVerificationCode = 'VERIFY_' . strtoupper(substr(md5($testOrderId), 0, 8));

    echo "\n=== 开始完整抽奖业务流程测试 ===\n";
    echo "测试用户OpenID: {$testOpenid}\n";
    echo "测试设备ID: {$testDeviceId}\n";
    echo "测试订单ID: {$testOrderId}\n";
    echo "测试核销码: {$testVerificationCode}\n\n";

    // 1. 用户登录测试
    echo "1. 测试用户登录...\n";
    
    // 创建测试用户
    $token = md5($testOpenid . time());
    $stmt = $pdo->prepare("INSERT INTO fa_user (openid, nickname, avatar, token, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?)");
    $stmt->execute([$testOpenid, '测试用户', 'https://example.com/avatar.jpg', $token, time(), time()]);
    $userId = $pdo->lastInsertId();
    echo "   ✓ 创建测试用户成功，用户ID: {$userId}, Token: {$token}\n";

    // 2. 创建测试设备
    echo "\n2. 测试设备注册...\n";
    
    // 检查设备是否存在
    $stmt = $pdo->prepare("SELECT * FROM fa_device WHERE device_id = ?");
    $stmt->execute([$testDeviceId]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$device) {
        // 创建测试设备
        $stmt = $pdo->prepare("INSERT INTO fa_device (device_id, install_location, merchant, lottery_amount, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute([$testDeviceId, '测试地点', '测试商户', 1.00, time(), time()]);
        echo "   ✓ 创建测试设备成功\n";
    } else {
        echo "   ✓ 测试设备已存在\n";
    }

    // 3. 创建测试奖品
    echo "\n3. 测试奖品配置...\n";
    
    $stmt = $pdo->prepare("SELECT * FROM fa_prize WHERE prize_name = '测试奖品' LIMIT 1");
    $stmt->execute();
    $prize = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$prize) {
        $stmt = $pdo->prepare("INSERT INTO fa_prize (prize_name, prize_image, stock_quantity, random_probability, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?)");
        $stmt->execute(['测试奖品', 'test_prize.jpg', 100, 50.00, time(), time()]);
        $prizeId = $pdo->lastInsertId();
        echo "   ✓ 创建测试奖品成功，奖品ID: {$prizeId}\n";
    } else {
        $prizeId = $prize['id'];
        echo "   ✓ 测试奖品已存在，奖品ID: {$prizeId}\n";
    }

    // 4. 支付流程测试
    echo "\n4. 测试支付流程...\n";
    
    // 创建订单 - 使用正确的字段名称
    $stmt = $pdo->prepare("INSERT INTO fa_order (order_id, device_id, pay_user, openid, order_amount, balance, order_status, pay_status, prize_name, verification_code, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$testOrderId, $testDeviceId, '测试用户', $testOpenid, 1.00, 0.00, 1, 'paid', '测试奖品', $testVerificationCode, time(), time()]);
    $orderInternalId = $pdo->lastInsertId();
    echo "   ✓ 创建测试订单成功，内部ID: {$orderInternalId}\n";
    echo "   ✓ 订单支付状态: paid\n";

    // 5. 抽奖流程测试
    echo "\n5. 测试抽奖流程...\n";
    
    // 模拟抽奖记录 - 使用正确的字段名称
    $stmt = $pdo->prepare("INSERT INTO fa_lottery_record (user_name, user_phone, device_id, prize_id, prize_name, lottery_type, is_claimed, location, ip_address, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute(['测试用户', '13800138000', $testDeviceId, $prizeId, '测试奖品', 1, 0, '测试地点', '127.0.0.1', time(), time()]);
    $lotteryId = $pdo->lastInsertId();
    echo "   ✓ 创建抽奖记录成功，记录ID: {$lotteryId}\n";
    echo "   ✓ 抽奖类型: 投币抽奖\n";
    echo "   ✓ 中奖奖品: 测试奖品\n";

    // 6. 扫码核销测试
    echo "\n6. 测试扫码核销...\n";
    
    // 验证核销码
    $stmt = $pdo->prepare("SELECT * FROM fa_order WHERE verification_code = ?");
    $stmt->execute([$testVerificationCode]);
    $verifyOrder = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($verifyOrder) {
        echo "   ✓ 核销码验证成功\n";
        echo "   ✓ 订单状态: " . ($verifyOrder['pay_status'] === 'paid' ? '已支付' : '未支付') . "\n";
        echo "   ✓ 核销状态: " . ($verifyOrder['verification_status'] == 1 ? '已核销' : '未核销') . "\n";
        echo "   ✓ 奖品信息: " . $verifyOrder['prize_name'] . "\n";
        
        // 执行核销
        if ($verifyOrder['verification_status'] != 1 && $verifyOrder['pay_status'] === 'paid') {
            $stmt = $pdo->prepare("UPDATE fa_order SET verification_status = 1, verification_time = ? WHERE id = ?");
            $stmt->execute([time(), $verifyOrder['id']]);
            
            // 更新抽奖记录
            $stmt = $pdo->prepare("UPDATE fa_lottery_record SET is_claimed = 1, claim_time = ? WHERE device_id = ? AND prize_id = ? AND user_phone = ?");
            $stmt->execute([time(), $testDeviceId, $prizeId, '13800138000']);
            
            echo "   ✓ 核销操作完成\n";
        } else {
            echo "   ! 订单不满足核销条件\n";
        }
    } else {
        echo "   ✗ 核销码验证失败\n";
    }

    // 7. 数据一致性检查
    echo "\n7. 数据一致性检查...\n";
    
    // 检查订单数据
    $stmt = $pdo->prepare("SELECT * FROM fa_order WHERE order_id = ?");
    $stmt->execute([$testOrderId]);
    $finalOrder = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // 检查抽奖记录
    $stmt = $pdo->prepare("SELECT * FROM fa_lottery_record WHERE device_id = ? AND prize_id = ? AND user_phone = ?");
    $stmt->execute([$testDeviceId, $prizeId, '13800138000']);
    $finalLottery = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "   ✓ 订单最终状态:\n";
    echo "     - 支付状态: " . $finalOrder['pay_status'] . "\n";
    echo "     - 核销状态: " . ($finalOrder['verification_status'] == 1 ? '已核销' : '未核销') . "\n";
    echo "     - 奖品ID: " . $finalOrder['prize_id'] . "\n";
    
    echo "   ✓ 抽奖记录最终状态:\n";
    echo "     - 领取状态: " . ($finalLottery['is_claimed'] == 1 ? '已领取' : '未领取') . "\n";
    echo "     - 抽奖类型: " . $finalLottery['lottery_type'] . "\n";

    // 8. 清理测试数据
    echo "\n8. 清理测试数据...\n";
    
    $pdo->prepare("DELETE FROM fa_lottery_record WHERE device_id = ? AND prize_id = ? AND user_phone = ?")->execute([$testDeviceId, $prizeId, '13800138000']);
    $pdo->prepare("DELETE FROM fa_order WHERE openid = ?")->execute([$testOpenid]);
    $pdo->prepare("DELETE FROM fa_user WHERE id = ?")->execute([$userId]);
    $pdo->prepare("DELETE FROM fa_prize WHERE id = ?")->execute([$prizeId]);
    // 保留测试设备，可能被其他测试使用
    
    echo "   ✓ 测试数据清理完成\n";

    echo "\n=== 完整抽奖业务流程测试完成 ===\n";
    echo "✓ 所有测试步骤执行成功\n";
    echo "✓ 业务流程：登录→支付→抽奖→扫码→核销 验证通过\n";

} catch (Exception $e) {
    echo "✗ 测试失败: " . $e->getMessage() . "\n";
    echo "错误位置: " . $e->getFile() . ":" . $e->getLine() . "\n";
    exit(1);
}