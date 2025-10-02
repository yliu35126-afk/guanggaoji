<?php
/**
 * 修复后的API路由测试脚本
 * 测试添加路由配置后的扫码和核销API访问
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

// 获取测试订单
$stmt = $pdo->prepare("SELECT * FROM {$dbConfig['prefix']}order WHERE pay_status = 'paid' AND verification_status = 0 LIMIT 1");
$stmt->execute();
$testOrder = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$testOrder) {
    echo "✗ 没有找到可测试的已支付未核销订单\n";
    exit(1);
}

$testVerificationCode = $testOrder['verification_code'];
echo "✓ 找到测试订单: ID={$testOrder['id']}, 核销码={$testVerificationCode}\n";

// API测试函数
function testApi($url, $data = [], $method = 'POST') {
    $ch = curl_init();
    
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 30,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_USERAGENT => 'API Test Script',
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json'
        ]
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
        'error' => $error
    ];
}

echo "\n=== 修复后API路由测试 ===\n";

// 测试正确的API URL格式
$tests = [
    [
        'name' => '扫码API (REST风格)',
        'url' => 'https://yiqilishi.com.cn/api/lottery/scan',
        'method' => 'POST',
        'data' => ['code' => $testVerificationCode]
    ],
    [
        'name' => '核销API (REST风格)',
        'url' => 'https://yiqilishi.com.cn/api/agent/verifyOrder',
        'method' => 'POST',
        'data' => [
            'verification_code' => $testVerificationCode,
            'agent_id' => 1
        ]
    ],
    [
        'name' => '扫码API (参数风格 - index.php)',
        'url' => 'https://yiqilishi.com.cn/index.php?m=api&c=lottery&a=scan',
        'method' => 'POST',
        'data' => ['code' => $testVerificationCode]
    ],
    [
        'name' => '核销API (参数风格 - index.php)',
        'url' => 'https://yiqilishi.com.cn/index.php?m=api&c=agent&a=verifyOrder',
        'method' => 'POST',
        'data' => [
            'verification_code' => $testVerificationCode,
            'agent_id' => 1
        ]
    ],
    [
        'name' => '扫码API (参数风格 - gWRGDVqZTd.php)',
        'url' => 'https://yiqilishi.com.cn/gWRGDVqZTd.php?m=api&c=lottery&a=scan',
        'method' => 'POST',
        'data' => ['code' => $testVerificationCode]
    ],
    [
        'name' => '核销API (参数风格 - gWRGDVqZTd.php)',
        'url' => 'https://yiqilishi.com.cn/gWRGDVqZTd.php?m=api&c=agent&a=verifyOrder',
        'method' => 'POST',
        'data' => [
            'verification_code' => $testVerificationCode,
            'agent_id' => 1
        ]
    ]
];

foreach ($tests as $test) {
    echo "\n--- 测试: {$test['name']} ---\n";
    echo "URL: {$test['url']}\n";
    
    $result = testApi($test['url'], $test['data'], $test['method']);
    
    echo "HTTP状态码: {$result['http_code']}\n";
    
    if ($result['error']) {
        echo "cURL错误: {$result['error']}\n";
        continue;
    }
    
    if ($result['http_code'] == 200) {
        $responseData = json_decode($result['response'], true);
        if ($responseData) {
            echo "✓ API响应成功\n";
            echo "响应数据: " . json_encode($responseData, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
            
            // 检查响应格式
            if (isset($responseData['code'])) {
                if ($responseData['code'] == 1) {
                    echo "✓ 业务逻辑成功\n";
                } else {
                    echo "⚠ 业务逻辑失败: {$responseData['msg']}\n";
                }
            }
        } else {
            echo "⚠ 响应不是有效JSON\n";
            echo "原始响应: " . substr($result['response'], 0, 500) . "...\n";
        }
    } elseif ($result['http_code'] == 404) {
        echo "✗ 404 - 路由仍然不存在\n";
    } elseif ($result['http_code'] == 401) {
        echo "⚠ 401 - 需要登录认证\n";
    } elseif ($result['http_code'] == 403) {
        echo "⚠ 403 - 权限不足\n";
    } else {
        echo "✗ HTTP错误: {$result['http_code']}\n";
        echo "响应内容: " . substr($result['response'], 0, 200) . "...\n";
    }
}

// 测试其他lottery API
echo "\n=== 测试其他Lottery API ===\n";

$otherTests = [
    [
        'name' => '抽奖记录API',
        'url' => 'https://yiqilishi.com.cn/api/lottery/records',
        'method' => 'GET',
        'data' => []
    ],
    [
        'name' => '抽奖统计API',
        'url' => 'https://yiqilishi.com.cn/api/lottery/stats',
        'method' => 'GET',
        'data' => []
    ]
];

foreach ($otherTests as $test) {
    echo "\n--- 测试: {$test['name']} ---\n";
    $result = testApi($test['url'], $test['data'], $test['method']);
    echo "HTTP状态码: {$result['http_code']}\n";
    
    if ($result['http_code'] == 200) {
        $responseData = json_decode($result['response'], true);
        if ($responseData && isset($responseData['code'])) {
            echo "✓ API可访问，响应码: {$responseData['code']}\n";
        }
    }
}

echo "\n=== 测试完成 ===\n";