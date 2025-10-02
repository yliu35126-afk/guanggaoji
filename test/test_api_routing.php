<?php
/**
 * API路由测试脚本
 * 测试扫码和核销API的正确访问方式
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
        CURLOPT_USERAGENT => 'API Test Script'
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

echo "\n=== API路由测试开始 ===\n";

// 测试不同的URL格式
$baseUrls = [
    'https://yiqilishi.com.cn/index.php',
    'https://yiqilishi.com.cn/gWRGDVqZTd.php',
    'https://yiqilishi.com.cn'
];

$apiPaths = [
    // 传统REST风格
    '/api/lottery/scan',
    '/api/agent/verifyOrder',
    
    // 参数风格
    '?addons=&controller=Lottery&action=scan',
    '?addons=&controller=Agent&action=verifyOrder',
    
    // 模块风格
    '?m=api&c=lottery&a=scan',
    '?m=api&c=agent&a=verifyOrder'
];

foreach ($baseUrls as $baseUrl) {
    echo "\n--- 测试基础URL: $baseUrl ---\n";
    
    foreach ($apiPaths as $path) {
        $fullUrl = $baseUrl . $path;
        echo "测试URL: $fullUrl\n";
        
        // 测试扫码API
        if (strpos($path, 'scan') !== false || strpos($path, 'lottery') !== false) {
            $result = testApi($fullUrl, ['code' => $testVerificationCode]);
            echo "  扫码API - HTTP状态码: {$result['http_code']}\n";
            
            if ($result['http_code'] == 200) {
                $responseData = json_decode($result['response'], true);
                if ($responseData) {
                    echo "  响应: " . json_encode($responseData, JSON_UNESCAPED_UNICODE) . "\n";
                } else {
                    echo "  响应(原始): " . substr($result['response'], 0, 200) . "...\n";
                }
            } elseif ($result['http_code'] == 404) {
                echo "  ✗ 404 - 路由不存在\n";
            } else {
                echo "  HTTP错误: {$result['http_code']}\n";
            }
        }
        
        // 测试核销API
        if (strpos($path, 'verify') !== false || strpos($path, 'agent') !== false) {
            $result = testApi($fullUrl, [
                'verification_code' => $testVerificationCode,
                'agent_id' => 1
            ]);
            echo "  核销API - HTTP状态码: {$result['http_code']}\n";
            
            if ($result['http_code'] == 200) {
                $responseData = json_decode($result['response'], true);
                if ($responseData) {
                    echo "  响应: " . json_encode($responseData, JSON_UNESCAPED_UNICODE) . "\n";
                } else {
                    echo "  响应(原始): " . substr($result['response'], 0, 200) . "...\n";
                }
            } elseif ($result['http_code'] == 404) {
                echo "  ✗ 404 - 路由不存在\n";
            } else {
                echo "  HTTP错误: {$result['http_code']}\n";
            }
        }
        
        echo "\n";
    }
}

// 检查路由配置文件
echo "\n=== 检查路由配置 ===\n";

$routeFiles = [
    'application/route.php',
    'application/api/route.php',
    'public/router.php'
];

foreach ($routeFiles as $file) {
    $fullPath = __DIR__ . '/../' . $file;
    if (file_exists($fullPath)) {
        echo "✓ 找到路由文件: $file\n";
        $content = file_get_contents($fullPath);
        
        // 检查是否包含API路由
        if (strpos($content, 'lottery') !== false || strpos($content, 'agent') !== false) {
            echo "  包含相关API路由配置\n";
        } else {
            echo "  未找到相关API路由配置\n";
        }
    } else {
        echo "✗ 路由文件不存在: $file\n";
    }
}

// 检查控制器文件
echo "\n=== 检查控制器文件 ===\n";

$controllers = [
    'application/api/controller/Lottery.php',
    'application/api/controller/Agent.php'
];

foreach ($controllers as $controller) {
    $fullPath = __DIR__ . '/../' . $controller;
    if (file_exists($fullPath)) {
        echo "✓ 控制器存在: $controller\n";
        
        $content = file_get_contents($fullPath);
        if (strpos($content, 'public function scan') !== false) {
            echo "  包含scan方法\n";
        }
        if (strpos($content, 'public function verifyOrder') !== false) {
            echo "  包含verifyOrder方法\n";
        }
    } else {
        echo "✗ 控制器不存在: $controller\n";
    }
}

echo "\n=== 测试完成 ===\n";