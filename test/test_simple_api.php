<?php
/**
 * 简化API测试脚本
 */

echo "=== API测试开始 ===\n";

// API测试函数
function testApi($url, $data = [], $method = 'POST') {
    echo "测试URL: $url\n";
    
    $ch = curl_init();
    
    curl_setopt_array($ch, [
        CURLOPT_URL => $url,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/x-www-form-urlencoded',
            'Accept: application/json'
        ]
    ]);
    
    if ($method === 'POST' && !empty($data)) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
    }
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error = curl_error($ch);
    curl_close($ch);
    
    echo "HTTP状态码: $httpCode\n";
    
    if ($error) {
        echo "cURL错误: $error\n";
        return false;
    }
    
    if ($httpCode == 200) {
        echo "✓ API可访问\n";
        $json = json_decode($response, true);
        if ($json) {
            echo "响应: " . json_encode($json, JSON_UNESCAPED_UNICODE) . "\n";
        } else {
            echo "响应内容: " . substr($response, 0, 200) . "...\n";
        }
        return true;
    } else {
        echo "✗ API访问失败\n";
        echo "响应内容: " . substr($response, 0, 200) . "...\n";
        return false;
    }
}

// 测试基本API
$apis = [
    [
        'name' => '扫码API (无参数)',
        'url' => 'https://yiqilishi.com.cn/api/lottery/scan',
        'method' => 'POST',
        'data' => []
    ],
    [
        'name' => '扫码API (测试参数)',
        'url' => 'https://yiqilishi.com.cn/api/lottery/scan',
        'method' => 'POST',
        'data' => ['code' => 'TEST123']
    ],
    [
        'name' => '核销API (无参数)',
        'url' => 'https://yiqilishi.com.cn/api/agent/verifyOrder',
        'method' => 'POST',
        'data' => []
    ],
    [
        'name' => '抽奖记录API',
        'url' => 'https://yiqilishi.com.cn/api/lottery/records',
        'method' => 'GET',
        'data' => []
    ]
];

foreach ($apis as $api) {
    echo "\n" . str_repeat("-", 40) . "\n";
    echo "测试: {$api['name']}\n";
    echo str_repeat("-", 40) . "\n";
    
    testApi($api['url'], $api['data'], $api['method']);
}

echo "\n=== 测试完成 ===\n";