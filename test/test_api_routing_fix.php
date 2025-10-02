<?php
/**
 * API路由修复测试脚本
 * 测试修复后的API路由配置
 */

// 测试配置
$baseUrl = 'http://localhost';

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

echo "=== API路由修复测试 ===\n\n";

// 测试用例
$tests = [
    [
        'name' => '抽奖记录API (无需登录)',
        'path' => '/api/lottery/records',
        'method' => 'GET',
        'data' => []
    ],
    [
        'name' => '设备分润配置API (无需登录)',
        'path' => '/api/device/profitconfig',
        'method' => 'GET',
        'data' => []
    ],
    [
        'name' => '扫码API (已修复权限)',
        'path' => '/api/lottery/scan',
        'method' => 'POST',
        'data' => ['code' => 'TEST_CODE_123']
    ],
    [
        'name' => '代理核销API (无需登录)',
        'path' => '/api/agent/verifyOrder',
        'method' => 'POST',
        'data' => [
            'verification_code' => 'TEST_VERIFY_123',
            'agent_id' => 1
        ]
    ]
];

foreach ($tests as $test) {
    $url = $baseUrl . $test['path'];
    echo "测试: {$test['name']}\n";
    echo "URL: $url\n";
    echo "方法: {$test['method']}\n";
    
    $result = testApi($url, $test['data'], $test['method']);
    
    echo "HTTP状态码: {$result['http_code']}\n";
    
    if ($result['error']) {
        echo "cURL错误: {$result['error']}\n";
        echo str_repeat("-", 50) . "\n\n";
        continue;
    }
    
    // 分析响应
    switch ($result['http_code']) {
        case 200:
            $responseData = json_decode($result['response'], true);
            if ($responseData && isset($responseData['code'])) {
                echo "✓ API可访问 - 响应码: {$responseData['code']}\n";
                if (isset($responseData['msg'])) {
                    echo "响应消息: {$responseData['msg']}\n";
                }
                if (isset($responseData['data']) && is_array($responseData['data'])) {
                    echo "数据字段: " . (empty($responseData['data']) ? '空数组' : '包含数据') . "\n";
                }
            } else {
                echo "⚠ 响应不是标准API格式\n";
                echo "原始响应: " . substr($result['response'], 0, 200) . "...\n";
            }
            break;
        case 403:
            echo "✗ 仍然返回403权限错误\n";
            echo "响应内容: " . substr($result['response'], 0, 200) . "...\n";
            break;
        case 404:
            echo "✗ 404 - 路由不存在\n";
            echo "响应内容: " . substr($result['response'], 0, 200) . "...\n";
            break;
        case 401:
            echo "⚠ 401 - 需要登录认证（这是正常的，说明路由工作了）\n";
            break;
        case 500:
            echo "✗ 500 - 服务器内部错误\n";
            echo "错误信息: " . substr($result['response'], 0, 300) . "...\n";
            break;
        default:
            echo "⚠ HTTP错误: {$result['http_code']}\n";
            echo "响应内容: " . substr($result['response'], 0, 200) . "...\n";
    }
    
    echo str_repeat("-", 50) . "\n\n";
}

echo "=== 测试总结 ===\n";
echo "✓ 200状态码 = API正常工作\n";
echo "⚠ 401状态码 = 路由正确但需要登录（正常）\n";
echo "✗ 403状态码 = 权限问题仍未解决\n";
echo "✗ 404状态码 = 路由配置问题\n";
echo "✗ 500状态码 = 服务器配置或代码错误\n";
?>