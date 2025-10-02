<?php
/**
 * 综合API功能测试脚本
 * 验证扫码和核销API的完整业务流程
 */

// 数据库配置
$dbConfig = [
    'hostname' => 'localhost',
    'database' => 'tv923',
    'username' => 'tv923',
    'password' => 'tv923',
    'charset' => 'utf8mb4',
    'prefix' => 'fa_'
];

// 连接数据库
try {
    $dsn = "mysql:host={$dbConfig['hostname']};dbname={$dbConfig['database']};charset={$dbConfig['charset']}";
    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✓ 数据库连接成功\n";
} catch (PDOException $e) {
    die("✗ 数据库连接失败: " . $e->getMessage() . "\n");
}

// API测试函数
function testApi($url, $data = [], $method = 'POST', $headers = []) {
    $ch = curl_init();
    
    $defaultHeaders = [
        'Content-Type: application/x-www-form-urlencoded',
        'Accept: application/json',
        'User-Agent: API Test Script'
    ];
    
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => array_merge($defaultHeaders, $headers)
    ]);
    
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if (!empty($data)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        }
    }
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    return [
        'http_code' => $httpCode,
        'response' => $response,
        'error' => $error,
        'json' => json_decode($response, true)
    ];
}

// 获取测试数据
function getTestData($pdo, $dbConfig) {
    // 获取已支付未核销的订单
    $stmt = $pdo->prepare("SELECT * FROM {$dbConfig['prefix']}order WHERE pay_status = 'paid' AND verification_status = 0 LIMIT 1");
    $stmt->execute();
    $testOrder = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // 获取已核销的订单（用于重复核销测试）
    $stmt = $pdo->prepare("SELECT * FROM {$dbConfig['prefix']}order WHERE pay_status = 'paid' AND verification_status = 1 LIMIT 1");
    $stmt->execute();
    $verifiedOrder = $stmt->fetch(PDO::FETCH_ASSOC);
    
    // 获取代理信息
    $stmt = $pdo->prepare("SELECT * FROM {$dbConfig['prefix']}agent LIMIT 1");
    $stmt->execute();
    $agent = $stmt->fetch(PDO::FETCH_ASSOC);
    
    return [
        'test_order' => $testOrder,
        'verified_order' => $verifiedOrder,
        'agent' => $agent
    ];
}

echo "\n=== 综合API功能测试开始 ===\n";

$testData = getTestData($pdo, $dbConfig);

if (!$testData['test_order']) {
    echo "✗ 没有找到可测试的已支付未核销订单\n";
    exit(1);
}

$testVerificationCode = $testData['test_order']['verification_code'];
echo "✓ 找到测试订单: ID={$testData['test_order']['id']}, 核销码={$testVerificationCode}\n";

if ($testData['agent']) {
    echo "✓ 找到测试代理: ID={$testData['agent']['id']}, 名称={$testData['agent']['agent_name']}\n";
} else {
    echo "⚠ 未找到代理数据，将使用默认代理ID=1\n";
}

// 测试场景
$scenarios = [
    [
        'name' => '正常扫码流程',
        'scan_url' => 'https://yiqilishi.com.cn/api/lottery/scan',
        'verify_url' => 'https://yiqilishi.com.cn/api/agent/verifyOrder',
        'verification_code' => $testVerificationCode,
        'agent_id' => $testData['agent']['id'] ?? 1,
        'expected_scan_success' => true,
        'expected_verify_success' => true
    ]
];

// 如果有已核销订单，添加重复核销测试
if ($testData['verified_order']) {
    $scenarios[] = [
        'name' => '重复核销测试',
        'scan_url' => 'https://yiqilishi.com.cn/api/lottery/scan',
        'verify_url' => 'https://yiqilishi.com.cn/api/agent/verifyOrder',
        'verification_code' => $testData['verified_order']['verification_code'],
        'agent_id' => $testData['agent']['id'] ?? 1,
        'expected_scan_success' => true,
        'expected_verify_success' => false,
        'expected_verify_msg' => '已核销'
    ];
}

// 添加无效核销码测试
$scenarios[] = [
    'name' => '无效核销码测试',
    'scan_url' => 'https://yiqilishi.com.cn/api/lottery/scan',
    'verify_url' => 'https://yiqilishi.com.cn/api/agent/verifyOrder',
    'verification_code' => 'INVALID_CODE_' . time(),
    'agent_id' => $testData['agent']['id'] ?? 1,
    'expected_scan_success' => false,
    'expected_verify_success' => false,
    'expected_scan_msg' => '无效',
    'expected_verify_msg' => '无效'
];

foreach ($scenarios as $scenario) {
    echo "\n" . str_repeat("=", 50) . "\n";
    echo "测试场景: {$scenario['name']}\n";
    echo str_repeat("=", 50) . "\n";
    
    // 步骤1: 测试扫码API
    echo "\n--- 步骤1: 扫码API测试 ---\n";
    $scanResult = testApi($scenario['scan_url'], [
        'code' => $scenario['verification_code']
    ]);
    
    echo "扫码API HTTP状态码: {$scanResult['http_code']}\n";
    
    if ($scanResult['error']) {
        echo "✗ cURL错误: {$scanResult['error']}\n";
        continue;
    }
    
    if ($scanResult['http_code'] == 200 && $scanResult['json']) {
        echo "✓ 扫码API响应成功\n";
        echo "响应数据: " . json_encode($scanResult['json'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        
        $scanSuccess = ($scanResult['json']['code'] == 1);
        if ($scanSuccess == $scenario['expected_scan_success']) {
            echo "✓ 扫码结果符合预期\n";
        } else {
            echo "✗ 扫码结果不符合预期\n";
        }
        
        // 检查特定消息
        if (isset($scenario['expected_scan_msg'])) {
            $msg = $scanResult['json']['msg'] ?? '';
            if (strpos($msg, $scenario['expected_scan_msg']) !== false) {
                echo "✓ 扫码消息符合预期: {$msg}\n";
            } else {
                echo "✗ 扫码消息不符合预期: {$msg}\n";
            }
        }
        
        // 检查订单信息
        if ($scanSuccess && isset($scanResult['json']['data'])) {
            $orderData = $scanResult['json']['data'];
            echo "订单信息:\n";
            echo "  - 订单ID: {$orderData['order_id']}\n";
            echo "  - 设备ID: {$orderData['device_id']}\n";
            echo "  - 支付状态: {$orderData['pay_status']}\n";
            echo "  - 核销状态: {$orderData['verification_status']}\n";
            echo "  - 是否可核销: " . ($orderData['can_verify'] ? '是' : '否') . "\n";
            if (!empty($orderData['tips'])) {
                echo "  - 提示信息: {$orderData['tips']}\n";
            }
        }
    } else {
        echo "✗ 扫码API失败: HTTP {$scanResult['http_code']}\n";
        if ($scanResult['response']) {
            echo "响应内容: " . substr($scanResult['response'], 0, 200) . "...\n";
        }
        continue;
    }
    
    // 步骤2: 测试核销API
    echo "\n--- 步骤2: 核销API测试 ---\n";
    $verifyResult = testApi($scenario['verify_url'], [
        'verification_code' => $scenario['verification_code'],
        'agent_id' => $scenario['agent_id']
    ]);
    
    echo "核销API HTTP状态码: {$verifyResult['http_code']}\n";
    
    if ($verifyResult['error']) {
        echo "✗ cURL错误: {$verifyResult['error']}\n";
        continue;
    }
    
    if ($verifyResult['http_code'] == 200 && $verifyResult['json']) {
        echo "✓ 核销API响应成功\n";
        echo "响应数据: " . json_encode($verifyResult['json'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
        
        $verifySuccess = ($verifyResult['json']['code'] == 1);
        if ($verifySuccess == $scenario['expected_verify_success']) {
            echo "✓ 核销结果符合预期\n";
        } else {
            echo "✗ 核销结果不符合预期\n";
        }
        
        // 检查特定消息
        if (isset($scenario['expected_verify_msg'])) {
            $msg = $verifyResult['json']['msg'] ?? '';
            if (strpos($msg, $scenario['expected_verify_msg']) !== false) {
                echo "✓ 核销消息符合预期: {$msg}\n";
            } else {
                echo "✗ 核销消息不符合预期: {$msg}\n";
            }
        }
        
        // 如果核销成功，检查数据库状态
        if ($verifySuccess && $scenario['name'] === '正常扫码流程') {
            echo "\n--- 步骤3: 验证数据库状态 ---\n";
            $stmt = $pdo->prepare("SELECT verification_status, verification_time FROM {$dbConfig['prefix']}order WHERE verification_code = ?");
            $stmt->execute([$scenario['verification_code']]);
            $updatedOrder = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($updatedOrder && $updatedOrder['verification_status'] == 1) {
                echo "✓ 数据库状态已正确更新\n";
                echo "  - 核销状态: {$updatedOrder['verification_status']}\n";
                echo "  - 核销时间: " . date('Y-m-d H:i:s', $updatedOrder['verification_time']) . "\n";
            } else {
                echo "✗ 数据库状态未正确更新\n";
            }
        }
    } else {
        echo "✗ 核销API失败: HTTP {$verifyResult['http_code']}\n";
        if ($verifyResult['response']) {
            echo "响应内容: " . substr($verifyResult['response'], 0, 200) . "...\n";
        }
    }
}

// 测试其他相关API
echo "\n" . str_repeat("=", 50) . "\n";
echo "测试其他相关API\n";
echo str_repeat("=", 50) . "\n";

$otherApis = [
    [
        'name' => '抽奖记录API',
        'url' => 'https://yiqilishi.com.cn/api/lottery/records',
        'method' => 'GET'
    ],
    [
        'name' => '抽奖统计API',
        'url' => 'https://yiqilishi.com.cn/api/lottery/stats',
        'method' => 'GET'
    ],
    [
        'name' => '代理核销记录API',
        'url' => 'https://yiqilishi.com.cn/api/agent/getVerificationRecords',
        'method' => 'GET'
    ]
];

foreach ($otherApis as $api) {
    echo "\n--- 测试: {$api['name']} ---\n";
    $result = testApi($api['url'], [], $api['method']);
    
    echo "HTTP状态码: {$result['http_code']}\n";
    
    if ($result['http_code'] == 200 && $result['json']) {
        echo "✓ API可访问\n";
        echo "响应码: {$result['json']['code']}\n";
        echo "响应消息: {$result['json']['msg']}\n";
    } else {
        echo "⚠ API访问异常\n";
    }
}

echo "\n" . str_repeat("=", 50) . "\n";
echo "综合测试完成\n";
echo str_repeat("=", 50) . "\n";