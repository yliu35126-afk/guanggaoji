<?php
// 正确的API URL测试脚本

echo "=== 正确API URL测试 ===\n";

// 测试API端点
function testApiEndpoint($url, $method = 'GET', $data = null, $headers = []) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    if (!empty($headers)) {
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    }
    
    if ($method === 'POST' && $data) {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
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

// 基础URL
$baseUrl = "http://localhost:8080/gWRGDVqZTd.php/api";

echo "1. 测试抽奖相关API:\n";

// 测试抽奖记录API (正确路由)
$lotteryRecordsUrl = $baseUrl . "/lottery/records";
$result = testApiEndpoint($lotteryRecordsUrl);
echo "   抽奖记录API: " . $lotteryRecordsUrl . "\n";
echo "   HTTP状态码: " . $result['http_code'] . "\n";
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo "   响应: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "   响应: 非JSON格式\n";
        echo "   内容: " . substr($result['response'], 0, 200) . "...\n";
    }
} else {
    echo "   错误: " . $result['error'] . "\n";
}

echo "\n2. 测试扫码抽奖API:\n";

// 测试扫码抽奖API (正确路由)
$scanUrl = $baseUrl . "/lottery/scan";
$scanData = json_encode(['device_id' => 'test123', 'amount' => 1]);
$headers = ['Content-Type: application/json'];
$result = testApiEndpoint($scanUrl, 'POST', $scanData, $headers);
echo "   扫码抽奖API: " . $scanUrl . "\n";
echo "   HTTP状态码: " . $result['http_code'] . "\n";
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo "   响应: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "   响应: 非JSON格式\n";
        echo "   内容: " . substr($result['response'], 0, 200) . "...\n";
    }
} else {
    echo "   错误: " . $result['error'] . "\n";
}

echo "\n3. 测试设备相关API:\n";

// 测试设备信息API (正确路由)
$deviceInfoUrl = $baseUrl . "/device/info/test123";
$result = testApiEndpoint($deviceInfoUrl);
echo "   设备信息API: " . $deviceInfoUrl . "\n";
echo "   HTTP状态码: " . $result['http_code'] . "\n";
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo "   响应: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "   响应: 非JSON格式\n";
        echo "   内容: " . substr($result['response'], 0, 200) . "...\n";
    }
} else {
    echo "   错误: " . $result['error'] . "\n";
}

echo "\n4. 测试微信登录API:\n";

// 测试微信登录API (正确路由)
$wechatLoginUrl = $baseUrl . "/wechat/login";
$loginData = json_encode(['code' => 'test_code']);
$headers = ['Content-Type: application/json'];
$result = testApiEndpoint($wechatLoginUrl, 'POST', $loginData, $headers);
echo "   微信登录API: " . $wechatLoginUrl . "\n";
echo "   HTTP状态码: " . $result['http_code'] . "\n";
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo "   响应: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "   响应: 非JSON格式\n";
        echo "   内容: " . substr($result['response'], 0, 200) . "...\n";
    }
} else {
    echo "   错误: " . $result['error'] . "\n";
}

echo "\n=== 测试完成 ===\n";