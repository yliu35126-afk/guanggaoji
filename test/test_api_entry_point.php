<?php
/**
 * API入口文件测试脚本
 * 测试API应该使用哪个入口文件
 */

// 测试配置
$baseUrl = 'http://localhost';
$entryFiles = ['index.php', 'gWRGDVqZTd.php'];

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

echo "=== API入口文件测试 ===\n\n";

// 测试API路径
$apiPaths = [
    '/api/lottery/records',
    '/api/device/profitconfig',
    '/api/lottery/scan',
    '/api/agent/verifyOrder'
];

foreach ($entryFiles as $entryFile) {
    echo "--- 测试入口文件: $entryFile ---\n";
    
    foreach ($apiPaths as $apiPath) {
        $url = $baseUrl . '/' . $entryFile . $apiPath;
        echo "\n测试API: $apiPath\n";
        echo "URL: $url\n";
        
        $result = testApi($url, [], 'GET');
        
        echo "HTTP状态码: {$result['http_code']}\n";
        
        if ($result['error']) {
            echo "cURL错误: {$result['error']}\n";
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
                } else {
                    echo "⚠ 响应不是标准API格式\n";
                    echo "原始响应: " . substr($result['response'], 0, 100) . "...\n";
                }
                break;
            case 403:
                echo "✗ 403权限错误\n";
                break;
            case 404:
                echo "✗ 404路由不存在\n";
                break;
            case 401:
                echo "⚠ 401需要登录认证\n";
                break;
            case 500:
                echo "✗ 500服务器内部错误\n";
                echo "错误信息: " . substr($result['response'], 0, 200) . "...\n";
                break;
            default:
                echo "⚠ HTTP错误: {$result['http_code']}\n";
                echo "响应内容: " . substr($result['response'], 0, 200) . "...\n";
        }
    }
    
    echo "\n" . str_repeat("-", 50) . "\n";
}

echo "\n=== 测试结论 ===\n";
echo "根据测试结果：\n";
echo "- 如果index.php返回200/401，说明API应该使用index.php\n";
echo "- 如果gWRGDVqZTd.php返回200/401，说明API应该使用gWRGDVqZTd.php\n";
echo "- 如果都返回403/404，说明存在配置问题\n";
?>