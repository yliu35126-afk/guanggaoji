<?php
/**
 * 本地API测试脚本
 */

echo "=== 本地API测试开始 ===\n";

// 本地服务器配置
$baseUrls = [
    'http://localhost/gWRGDVqZTd.php',
    'http://127.0.0.1/gWRGDVqZTd.php',
    'http://localhost:80/gWRGDVqZTd.php'
];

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
            echo "响应内容: " . substr($response, 0, 300) . "...\n";
        }
        return true;
    } else {
        echo "✗ API访问失败\n";
        echo "响应内容: " . substr($response, 0, 300) . "...\n";
        return false;
    }
}

// 测试每个基础URL
foreach ($baseUrls as $baseUrl) {
    echo "\n" . str_repeat("=", 60) . "\n";
    echo "测试基础URL: $baseUrl\n";
    echo str_repeat("=", 60) . "\n";
    
    // 测试基本访问
    echo "\n--- 测试基本访问 ---\n";
    testApi($baseUrl);
    
    // 测试API路由
    $apis = [
        [
            'name' => '扫码API',
            'path' => '?s=api/lottery/scan',
            'method' => 'POST',
            'data' => ['code' => 'TEST123']
        ],
        [
            'name' => '核销API',
            'path' => '?s=api/agent/verifyOrder',
            'method' => 'POST',
            'data' => ['verification_code' => 'TEST123', 'agent_id' => 1]
        ],
        [
            'name' => '抽奖记录API',
            'path' => '?s=api/lottery/records',
            'method' => 'GET',
            'data' => []
        ]
    ];
    
    foreach ($apis as $api) {
        echo "\n--- 测试: {$api['name']} ---\n";
        $fullUrl = $baseUrl . $api['path'];
        testApi($fullUrl, $api['data'], $api['method']);
    }
}

echo "\n=== 本地测试完成 ===\n";