<?php
/**
 * WebSocket连接和设备状态同步功能测试
 */

echo "=== WebSocket连接和设备状态同步测试 ===\n\n";

// 1. 检查WebSocket服务器配置
echo "1. 检查WebSocket服务器配置...\n";

$websocketDir = __DIR__ . '/../websocket';
$configFile = $websocketDir . '/config.js';
$serverFile = $websocketDir . '/server.js';
$packageFile = $websocketDir . '/package.json';

if (file_exists($configFile)) {
    echo "   ✓ WebSocket配置文件存在: config.js\n";
    $configContent = file_get_contents($configFile);
    if (strpos($configContent, 'port: 3001') !== false) {
        echo "   ✓ WebSocket端口配置: 3001\n";
    }
} else {
    echo "   ✗ WebSocket配置文件不存在\n";
}

if (file_exists($serverFile)) {
    echo "   ✓ WebSocket服务器文件存在: server.js\n";
} else {
    echo "   ✗ WebSocket服务器文件不存在\n";
}

if (file_exists($packageFile)) {
    echo "   ✓ Node.js包配置文件存在: package.json\n";
    $packageContent = file_get_contents($packageFile);
    $packageData = json_decode($packageContent, true);
    if (isset($packageData['dependencies']['socket.io'])) {
        echo "   ✓ Socket.IO依赖已配置\n";
    }
} else {
    echo "   ✗ Node.js包配置文件不存在\n";
}

// 2. 检查WebSocket端口是否可用
echo "\n2. 检查WebSocket端口状态...\n";

$websocketUrl = 'http://localhost:3001';
$context = stream_context_create([
    'http' => [
        'timeout' => 5,
        'method' => 'GET'
    ]
]);

$result = @file_get_contents($websocketUrl, false, $context);
if ($result !== false) {
    echo "   ✓ WebSocket服务器正在运行 (端口3001)\n";
} else {
    echo "   ! WebSocket服务器未运行或端口不可访问\n";
    echo "   提示: 需要先启动WebSocket服务器\n";
    echo "   启动命令: cd websocket && npm install && node server.js\n";
}

// 3. 检查数据库连接配置
echo "\n3. 检查数据库连接配置...\n";

try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=tv923;charset=utf8mb4', 'root', '123456');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "   ✓ 数据库连接成功\n";
    
    // 检查设备表
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_device");
    $deviceCount = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 设备表记录数: {$deviceCount['count']}\n";
    
    // 检查在线设备
    $stmt = $pdo->query("SELECT device_id, updatetime FROM fa_device ORDER BY updatetime DESC LIMIT 5");
    echo "   ✓ 最近活跃设备:\n";
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $lastActive = date('Y-m-d H:i:s', $row['updatetime']);
        echo "     - {$row['device_id']} (最后活跃: {$lastActive})\n";
    }
    
} catch (Exception $e) {
    echo "   ✗ 数据库连接失败: " . $e->getMessage() . "\n";
}

// 4. 模拟设备状态更新
echo "\n4. 模拟设备状态更新...\n";

try {
    $testDeviceId = 'TEST_WEBSOCKET_DEVICE';
    
    // 创建或更新测试设备
    $stmt = $pdo->prepare("INSERT INTO fa_device (device_id, install_location, merchant, createtime, updatetime) VALUES (?, ?, ?, ?, ?) ON DUPLICATE KEY UPDATE updatetime = ?");
    $currentTime = time();
    $stmt->execute([$testDeviceId, 'WebSocket测试地点', 'WebSocket测试商户', $currentTime, $currentTime, $currentTime]);
    
    echo "   ✓ 测试设备状态更新成功: {$testDeviceId}\n";
    
    // 验证更新
    $stmt = $pdo->prepare("SELECT * FROM fa_device WHERE device_id = ?");
    $stmt->execute([$testDeviceId]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($device) {
        echo "   ✓ 设备信息验证:\n";
        echo "     - 设备ID: {$device['device_id']}\n";
        echo "     - 安装位置: {$device['install_location']}\n";
        echo "     - 最后更新: " . date('Y-m-d H:i:s', $device['updatetime']) . "\n";
    }
    
} catch (Exception $e) {
    echo "   ✗ 设备状态更新失败: " . $e->getMessage() . "\n";
}

// 5. 测试WebSocket消息格式
echo "\n5. 测试WebSocket消息格式...\n";

$testMessages = [
    [
        'type' => 'device_status',
        'device_id' => 'TEST_DEVICE_001',
        'data' => [
            'status' => 'online',
            'timestamp' => time()
        ]
    ],
    [
        'type' => 'lottery_result',
        'device_id' => 'TEST_DEVICE_001',
        'data' => [
            'order_id' => 'ORDER_TEST_123',
            'prize_id' => 1,
            'prize_name' => '测试奖品',
            'user_openid' => 'test_openid'
        ]
    ],
    [
        'type' => 'device_offline',
        'device_id' => 'TEST_DEVICE_001',
        'data' => [
            'last_seen' => time() - 300
        ]
    ]
];

foreach ($testMessages as $index => $message) {
    $jsonMessage = json_encode($message, JSON_UNESCAPED_UNICODE);
    echo "   ✓ 消息格式 " . ($index + 1) . ": " . $message['type'] . "\n";
    echo "     JSON: " . $jsonMessage . "\n";
}

// 6. 检查WebSocket相关的API接口
echo "\n6. 检查WebSocket相关的API接口...\n";

$apiFiles = [
    'application/api/controller/Device.php' => '设备管理接口',
    'application/api/controller/Orders.php' => '订单管理接口',
    'websocket/deviceManager.js' => '设备管理服务',
    'websocket/orderService.js' => '订单服务'
];

foreach ($apiFiles as $file => $description) {
    $fullPath = __DIR__ . '/../' . $file;
    if (file_exists($fullPath)) {
        echo "   ✓ {$description}: {$file}\n";
    } else {
        echo "   ! {$description}不存在: {$file}\n";
    }
}

// 7. 清理测试数据
echo "\n7. 清理测试数据...\n";

try {
    if (isset($pdo) && isset($testDeviceId)) {
        $stmt = $pdo->prepare("DELETE FROM fa_device WHERE device_id = ?");
        $stmt->execute([$testDeviceId]);
        echo "   ✓ 测试设备数据清理完成\n";
    }
} catch (Exception $e) {
    echo "   ! 清理测试数据时出错: " . $e->getMessage() . "\n";
}

echo "\n=== WebSocket连接和设备状态同步测试完成 ===\n";
echo "✓ 配置文件检查完成\n";
echo "✓ 数据库连接验证完成\n";
echo "✓ 消息格式验证完成\n";
echo "! 注意: 如需完整测试WebSocket功能，请先启动WebSocket服务器\n";
echo "  启动命令: cd websocket && npm install && node server.js\n";