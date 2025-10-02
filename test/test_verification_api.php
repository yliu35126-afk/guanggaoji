<?php
/**
 * 扫码核销API完整测试脚本
 * 测试核销API的完整流程
 */

// 直接配置数据库连接参数
$config = [
    'hostname' => '127.0.0.1',
    'database' => 'tv923',
    'username' => 'root',
    'password' => '123456',
    'charset' => 'utf8mb4',
    'prefix' => 'fa_'
];

// API基础URL - 使用正确的入口文件
$baseUrl = 'https://yiqilishi.com.cn/gWRGDVqZTd.php';

echo "=== 扫码核销API完整测试 ===\n\n";

try {
    $pdo = new PDO(
        "mysql:host={$config['hostname']};dbname={$config['database']};charset={$config['charset']}", 
        $config['username'], 
        $config['password']
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✅ 数据库连接成功\n\n";
} catch (PDOException $e) {
    echo "❌ 数据库连接失败: " . $e->getMessage() . "\n";
    exit(1);
}

// 1. 获取测试数据
echo "=== 1. 获取测试数据 ===\n";
$stmt = $pdo->query("SELECT id, verification_code, prize_id, prize_name, verification_status, order_status, pay_status FROM fa_order WHERE order_status = 1 AND pay_status = 'paid' AND verification_status = 0 LIMIT 1");
$testOrder = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$testOrder) {
    echo "❌ 没有找到可测试的订单，创建测试订单...\n";
    
    // 创建测试订单
    $testVerificationCode = 'TEST_' . strtoupper(substr(md5(time()), 0, 8));
    $stmt = $pdo->prepare("INSERT INTO fa_order (verification_code, prize_id, prize_name, order_status, pay_status, verification_status, createtime, updatetime) VALUES (?, 0, '测试奖品', 1, 'paid', 0, ?, ?)");
    $currentTime = time();
    $stmt->execute([$testVerificationCode, $currentTime, $currentTime]);
    
    $testOrderId = $pdo->lastInsertId();
    $testOrder = [
        'id' => $testOrderId,
        'verification_code' => $testVerificationCode,
        'prize_id' => 0,
        'prize_name' => '测试奖品',
        'verification_status' => 0,
        'order_status' => 1,
        'pay_status' => 'paid'
    ];
    echo "✅ 创建测试订单成功\n";
}

echo "测试订单信息:\n";
echo "   订单ID: {$testOrder['id']}\n";
echo "   核销码: {$testOrder['verification_code']}\n";
echo "   奖品: {$testOrder['prize_name']}\n";
echo "   核销状态: {$testOrder['verification_status']}\n\n";

// 2. 测试扫码API (lottery/scan)
echo "=== 2. 测试扫码API ===\n";
$scanUrl = $baseUrl . '?addons=&controller=Lottery&action=scan';
$scanData = [
    'openid' => 'test_openid_' . time(),
    'raw_input' => "https://yiqilishi.com.cn/gWRGDVqZTd.php?verification={$testOrder['verification_code']}"
];

echo "请求URL: $scanUrl\n";
echo "请求数据: " . json_encode($scanData, JSON_UNESCAPED_UNICODE) . "\n";

$scanResult = apiRequest($scanUrl, $scanData);
if ($scanResult) {
    echo "✅ 扫码API响应成功\n";
    echo "响应数据: " . json_encode($scanResult, JSON_UNESCAPED_UNICODE) . "\n";
    
    if ($scanResult['code'] == 1) {
        echo "✅ 扫码验证成功\n";
    } else {
        echo "⚠️  扫码验证失败: {$scanResult['msg']}\n";
    }
} else {
    echo "❌ 扫码API请求失败\n";
}

echo "\n";

// 3. 测试核销API (agent/verifyOrder)
echo "=== 3. 测试核销API ===\n";
$verifyUrl = $baseUrl . '?addons=&controller=Agent&action=verifyOrder';
$verifyData = [
    'verification_code' => $testOrder['verification_code'],
    'openid' => 'test_openid_' . time(),
    'agent_id' => 1
];

echo "请求URL: $verifyUrl\n";
echo "请求数据: " . json_encode($verifyData, JSON_UNESCAPED_UNICODE) . "\n";

$verifyResult = apiRequest($verifyUrl, $verifyData);
if ($verifyResult) {
    echo "✅ 核销API响应成功\n";
    echo "响应数据: " . json_encode($verifyResult, JSON_UNESCAPED_UNICODE) . "\n";
    
    if ($verifyResult['code'] == 1) {
        echo "✅ 核销成功\n";
        
        // 验证数据库状态是否更新
        $stmt = $pdo->prepare("SELECT verification_status, verification_time FROM fa_order WHERE id = ?");
        $stmt->execute([$testOrder['id']]);
        $updatedOrder = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($updatedOrder && $updatedOrder['verification_status'] == 1) {
            echo "✅ 数据库状态更新成功\n";
            echo "   核销状态: {$updatedOrder['verification_status']}\n";
            echo "   核销时间: " . date('Y-m-d H:i:s', $updatedOrder['verification_time']) . "\n";
        } else {
            echo "❌ 数据库状态更新失败\n";
        }
    } else {
        echo "⚠️  核销失败: {$verifyResult['msg']}\n";
    }
} else {
    echo "❌ 核销API请求失败\n";
}

echo "\n";

// 4. 测试重复核销
echo "=== 4. 测试重复核销 ===\n";
$duplicateResult = apiRequest($verifyUrl, $verifyData);
if ($duplicateResult) {
    echo "✅ 重复核销API响应成功\n";
    echo "响应数据: " . json_encode($duplicateResult, JSON_UNESCAPED_UNICODE) . "\n";
    
    if ($duplicateResult['code'] == 0) {
        echo "✅ 重复核销正确拒绝\n";
    } else {
        echo "⚠️  重复核销处理异常\n";
    }
} else {
    echo "❌ 重复核销API请求失败\n";
}

echo "\n";

// 5. 测试无效核销码
echo "=== 5. 测试无效核销码 ===\n";
$invalidData = [
    'verification_code' => 'INVALID_CODE_123',
    'openid' => 'test_openid_' . time(),
    'agent_id' => 1
];

$invalidResult = apiRequest($verifyUrl, $invalidData);
if ($invalidResult) {
    echo "✅ 无效核销码API响应成功\n";
    echo "响应数据: " . json_encode($invalidResult, JSON_UNESCAPED_UNICODE) . "\n";
    
    if ($invalidResult['code'] == 0) {
        echo "✅ 无效核销码正确拒绝\n";
    } else {
        echo "⚠️  无效核销码处理异常\n";
    }
} else {
    echo "❌ 无效核销码API请求失败\n";
}

echo "\n=== 测试完成 ===\n";
echo "测试时间: " . date('Y-m-d H:i:s') . "\n";

/**
 * API请求函数
 */
function apiRequest($url, $data = []) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/x-www-form-urlencoded',
        'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36'
    ]);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        echo "CURL错误: $error\n";
        return false;
    }
    
    if ($httpCode != 200) {
        echo "HTTP错误: $httpCode\n";
        echo "响应内容: $response\n";
        return false;
    }
    
    $result = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        echo "JSON解析错误: " . json_last_error_msg() . "\n";
        echo "原始响应: $response\n";
        return false;
    }
    
    return $result;
}