<?php
/**
 * API 403权限问题修复测试脚本
 * 测试修复后的API权限配置
 */

// 测试配置
$baseUrls = [
    'http://localhost',
    'http://127.0.0.1',
    'http://localhost:80'
];

$entryFile = 'gWRGDVqZTd.php';

/**
 * 发送API请求
 */
function testApi($url, $data = [], $method = 'GET') {
    $ch = curl_init();
    
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'User-Agent: API-Test-Client/1.0'
        ]
    ]);
    
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if (!empty($data)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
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

echo "=== API 403权限问题修复测试 ===\n\n";

// 测试用例
$tests = [
    [
        'name' => '扫码API (lottery/scan)',
        'path' => '/api/lottery/scan',
        'method' => 'POST',
        'data' => ['code' => 'TEST_CODE_123']
    ],
    [
        'name' => '代理核销API (agent/verifyOrder)',
        'path' => '/api/agent/verifyOrder',
        'method' => 'POST',
        'data' => [
            'verification_code' => 'TEST_VERIFY_123',
            'agent_id' => 1
        ]
    ],
    [
        'name' => '抽奖记录API (lottery/records)',
        'path' => '/api/lottery/records',
        'method' => 'GET',
        'data' => []
    ],
    [
        'name' => '设备分润配置API (device/profitconfig)',
        'path' => '/api/device/profitconfig',
        'method' => 'GET',
        'data' => []
    ]
];

foreach ($baseUrls as $baseUrl) {
    echo "--- 测试基础URL: $baseUrl ---\n";
    
    foreach ($tests as $test) {
        $url = $baseUrl . '/' . $entryFile . $test['path'];
        echo "\n测试: {$test['name']}\n";
        echo "URL: $url\n";
        echo "方法: {$test['method']}\n";
        
        $result = testApi($url, $test['data'], $test['method']);
        
        echo "HTTP状态码: {$result['http_code']}\n";
        
        if ($result['error']) {
            echo "cURL错误: {$result['error']}\n";
            continue;
        }
        
        // 分析响应
        if ($result['http_code'] == 200) {
            $responseData = json_decode($result['response'], true);
            if ($responseData) {
                echo "✓ API可访问 - 响应码: {$responseData['code']}\n";
                if (isset($responseData['msg'])) {
                    echo "响应消息: {$responseData['msg']}\n";
                }
            } else {
                echo "⚠ 响应不是有效JSON\n";
                echo "原始响应: " . substr($result['response'], 0, 200) . "...\n";
            }
        } elseif ($result['http_code'] == 403) {
            echo "✗ 仍然返回403权限错误\n";
            echo "响应内容: " . substr($result['response'], 0, 200) . "...\n";
        } elseif ($result['http_code'] == 404) {
            echo "✗ 404 - 路由不存在\n";
        } elseif ($result['http_code'] == 401) {
            echo "⚠ 401 - 需要登录认证\n";
        } else {
            echo "⚠ HTTP错误: {$result['http_code']}\n";
            echo "响应内容: " . substr($result['response'], 0, 200) . "...\n";
        }
    }
    
    echo "\n" . str_repeat("-", 50) . "\n";
}

echo "\n=== 测试完成 ===\n";
echo "如果仍然出现403错误，可能的原因：\n";
echo "1. Web服务器配置问题（Apache/Nginx）\n";
echo "2. .htaccess文件配置问题\n";
echo "3. PHP权限或模块问题\n";
echo "4. 入口文件路径问题\n";
echo "5. 数据库连接问题\n";
?>