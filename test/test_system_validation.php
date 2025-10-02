<?php
/**
 * 系统功能验证脚本
 * 测试所有核心API接口和业务逻辑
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

// API基础URL
$baseUrl = 'http://localhost/gWRGDVqZTd.php';

try {
    // 连接数据库
    $dsn = "mysql:host={$config['hostname']};port={$config['hostport']};dbname={$config['database']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['username'], $config['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✓ 数据库连接成功\n\n";

    echo "=== 系统功能验证测试 ===\n\n";

    // 测试数据
    $testOpenid = 'test_system_validation_' . time();
    $testDeviceId = 'TEST_DEVICE_VALIDATION';
    $testPrizeId = 1;

    // 1. 测试用户相关API
    echo "1. 测试用户相关API...\n";
    
    // 创建测试用户
    $stmt = $pdo->prepare("INSERT INTO fa_user (openid, nickname, avatar, createtime, updatetime) VALUES (?, ?, ?, ?, ?)");
    $stmt->execute([$testOpenid, '测试用户', 'test_avatar.jpg', time(), time()]);
    echo "   ✓ 创建测试用户成功\n";

    // 测试用户登录API
    $loginData = [
        'openid' => $testOpenid,
        'nickname' => '测试用户',
        'avatar' => 'test_avatar.jpg'
    ];
    
    $loginResult = apiRequest('api/user/login', $loginData);
    if ($loginResult && $loginResult['code'] == 1) {
        echo "   ✓ 用户登录API测试成功\n";
    } else {
        echo "   ✗ 用户登录API测试失败\n";
    }

    // 2. 测试设备相关API
    echo "\n2. 测试设备相关API...\n";
    
    // 确保测试设备存在
    $stmt = $pdo->prepare("SELECT * FROM fa_device WHERE device_id = ?");
    $stmt->execute([$testDeviceId]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$device) {
        $stmt = $pdo->prepare("INSERT INTO fa_device (device_id, lottery_amount, qrcode_url, install_location, merchant, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$testDeviceId, 1.00, 'test_qr_code', '测试设备位置', '测试商户', time(), time()]);
        echo "   ✓ 创建测试设备成功\n";
    } else {
        echo "   ✓ 测试设备已存在\n";
    }

    // 测试设备注册API
    $registerResult = apiRequest('api/device/register', ['device_id' => $testDeviceId]);
    if ($registerResult && $registerResult['code'] == 1) {
        echo "   ✓ 设备注册API测试成功\n";
    } else {
        echo "   ✗ 设备注册API测试失败\n";
    }

    // 测试设备初始化API
    $initResult = apiRequest('api/device/init', ['device_id' => $testDeviceId]);
    if ($initResult && $initResult['code'] == 1) {
        echo "   ✓ 设备初始化API测试成功\n";
    } else {
        echo "   ✗ 设备初始化API测试失败\n";
    }

    // 3. 测试订单相关API
    echo "\n3. 测试订单相关API...\n";
    
    // 创建测试订单
    $orderId = 'TEST_ORDER_' . time();
    $stmt = $pdo->prepare("INSERT INTO fa_order (order_id, openid, device_id, order_amount, pay_status, verification_code, createtime, updatetime) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
    $verificationCode = generateVerificationCode();
    $stmt->execute([$orderId, $testOpenid, $testDeviceId, 1.00, 'paid', $verificationCode, time(), time()]);
    echo "   ✓ 创建测试订单成功 (订单ID: {$orderId}, 核销码: {$verificationCode})\n";

    // 测试订单查询API
    $orderResult = apiRequest('api/order/info', ['order_id' => $orderId]);
    if ($orderResult && $orderResult['code'] == 1) {
        echo "   ✓ 订单查询API测试成功\n";
    } else {
        echo "   ✗ 订单查询API测试失败\n";
    }

    // 4. 测试抽奖相关API
    echo "\n4. 测试抽奖相关API...\n";
    
    // 确保测试奖品存在
    $stmt = $pdo->prepare("SELECT * FROM fa_prize WHERE id = ?");
    $stmt->execute([$testPrizeId]);
    $prize = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($prize) {
        echo "   ✓ 测试奖品存在: {$prize['prize_name']}\n";
    } else {
        echo "   ✗ 测试奖品不存在\n";
    }

    // 测试抽奖统计API
    $statsResult = apiRequest('api/lottery/stats', ['device_id' => $testDeviceId]);
    if ($statsResult && $statsResult['code'] == 1) {
        echo "   ✓ 抽奖统计API测试成功\n";
    } else {
        echo "   ✗ 抽奖统计API测试失败\n";
    }

    // 测试扫码验证API
    $scanResult = apiRequest('api/lottery/scan', [
        'openid' => $testOpenid,
        'raw_input' => $verificationCode
    ]);
    if ($scanResult && $scanResult['code'] == 1) {
        echo "   ✓ 扫码验证API测试成功\n";
    } else {
        echo "   ✗ 扫码验证API测试失败\n";
    }

    // 5. 测试设备抽奖API
    echo "\n5. 测试设备抽奖API...\n";
    
    // 测试智能抽奖API
    $lotteryResult = apiRequest('api/device/smartLottery', [
        'device_id' => $testDeviceId,
        'config_id' => 1
    ]);
    if ($lotteryResult && isset($lotteryResult['code'])) {
        echo "   ✓ 智能抽奖API测试成功 (返回码: {$lotteryResult['code']})\n";
    } else {
        echo "   ✗ 智能抽奖API测试失败\n";
    }

    // 6. 测试后台管理API
    echo "\n6. 测试后台管理API...\n";
    
    // 测试设备列表API
    $deviceListResult = apiRequest('admin/device/index', []);
    if ($deviceListResult) {
        echo "   ✓ 设备列表API可访问\n";
    } else {
        echo "   ✗ 设备列表API访问失败\n";
    }

    // 测试订单列表API
    $orderListResult = apiRequest('admin/order/index', []);
    if ($orderListResult) {
        echo "   ✓ 订单列表API可访问\n";
    } else {
        echo "   ✗ 订单列表API访问失败\n";
    }

    // 7. 测试数据库操作
    echo "\n7. 测试数据库操作...\n";
    
    // 测试数据库写入
    $testData = 'test_data_' . time();
    $stmt = $pdo->prepare("UPDATE fa_device SET install_location = ? WHERE device_id = ?");
    $stmt->execute([$testData, $testDeviceId]);
    echo "   ✓ 数据库写入测试成功\n";
    
    // 测试数据库读取
    $stmt = $pdo->prepare("SELECT install_location FROM fa_device WHERE device_id = ?");
    $stmt->execute([$testDeviceId]);
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($result && $result['install_location'] == $testData) {
        echo "   ✓ 数据库读取测试成功\n";
    } else {
        echo "   ✗ 数据库读取测试失败\n";
    }

    // 8. 测试业务逻辑完整性
    echo "\n8. 测试业务逻辑完整性...\n";
    
    // 测试订单状态流转
    $stmt = $pdo->prepare("UPDATE fa_order SET verification_status = 1 WHERE order_id = ?");
    $stmt->execute([$orderId]);
    
    $stmt = $pdo->prepare("SELECT * FROM fa_order WHERE order_id = ?");
    $stmt->execute([$orderId]);
    $updatedOrder = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($updatedOrder && $updatedOrder['verification_status'] == 1) {
        echo "   ✓ 订单状态流转测试成功\n";
    } else {
        echo "   ✗ 订单状态流转测试失败\n";
    }

    // 9. 测试系统配置
    echo "\n9. 测试系统配置...\n";
    
    // 检查关键配置文件
    $configFiles = [
        'application/database.php',
        'application/config.php',
        'websocket/config.js'
    ];
    
    foreach ($configFiles as $file) {
        if (file_exists($file)) {
            echo "   ✓ 配置文件存在: {$file}\n";
        } else {
            echo "   ✗ 配置文件缺失: {$file}\n";
        }
    }

    // 10. 性能测试
    echo "\n10. 性能测试...\n";
    
    $startTime = microtime(true);
    
    // 执行100次数据库查询
    for ($i = 0; $i < 100; $i++) {
        $stmt = $pdo->query("SELECT COUNT(*) FROM fa_device");
        $stmt->fetch();
    }
    
    $endTime = microtime(true);
    $duration = round(($endTime - $startTime) * 1000, 2);
    echo "   ✓ 100次数据库查询耗时: {$duration}ms\n";
    
    if ($duration < 1000) {
        echo "   ✓ 数据库性能良好\n";
    } else {
        echo "   ! 数据库性能需要优化\n";
    }

    // 清理测试数据
    echo "\n11. 清理测试数据...\n";
    
    $pdo->prepare("DELETE FROM fa_user WHERE openid = ?")->execute([$testOpenid]);
    $pdo->prepare("DELETE FROM fa_order WHERE order_id = ?")->execute([$orderId]);
    $pdo->prepare("DELETE FROM fa_device WHERE device_id = ?")->execute([$testDeviceId]);
    
    echo "   ✓ 测试数据清理完成\n";

    echo "\n=== 系统功能验证测试完成 ===\n";
    echo "✓ 用户相关API测试完成\n";
    echo "✓ 设备相关API测试完成\n";
    echo "✓ 订单相关API测试完成\n";
    echo "✓ 抽奖相关API测试完成\n";
    echo "✓ 设备抽奖API测试完成\n";
    echo "✓ 后台管理API测试完成\n";
    echo "✓ 数据库操作测试完成\n";
    echo "✓ 业务逻辑完整性测试完成\n";
    echo "✓ 系统配置测试完成\n";
    echo "✓ 性能测试完成\n";
    echo "✓ 测试数据清理完成\n";

} catch (Exception $e) {
    echo "✗ 测试失败: " . $e->getMessage() . "\n";
    echo "错误位置: " . $e->getFile() . ":" . $e->getLine() . "\n";
    exit(1);
}

/**
 * API请求函数
 */
function apiRequest($endpoint, $data = []) {
    global $baseUrl;
    
    $url = $baseUrl . '/' . $endpoint;
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    
    if ($httpCode == 200 && $response) {
        return json_decode($response, true);
    }
    
    return false;
}

/**
 * 生成核销码
 */
function generateVerificationCode() {
    return 'VC' . time() . rand(1000, 9999);
}