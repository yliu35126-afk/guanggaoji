<?php
// 使用正确API URL格式的测试脚本

echo "=== 正确API URL格式测试 ===\n";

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

// 基础URL - 使用正确的格式
$baseUrl = "http://localhost:8080/api";

echo "使用正确的API URL格式: {$baseUrl}\n\n";

echo "1. 测试设备信息API:\n";
$deviceInfoUrl = $baseUrl . "/device/info/test123";
$result = testApiEndpoint($deviceInfoUrl);
echo "   URL: " . $deviceInfoUrl . "\n";
echo "   HTTP状态码: " . $result['http_code'] . "\n";
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo "   ✓ JSON响应: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "   响应内容: " . substr($result['response'], 0, 300) . "...\n";
    }
} else {
    echo "   ✗ 请求失败\n";
    if ($result['error']) {
        echo "   错误: " . $result['error'] . "\n";
    }
}

echo "\n2. 测试抽奖记录API:\n";
$lotteryRecordsUrl = $baseUrl . "/lottery/records";
$result = testApiEndpoint($lotteryRecordsUrl);
echo "   URL: " . $lotteryRecordsUrl . "\n";
echo "   HTTP状态码: " . $result['http_code'] . "\n";
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo "   ✓ JSON响应: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "   响应内容: " . substr($result['response'], 0, 300) . "...\n";
    }
} else {
    echo "   ✗ 请求失败\n";
    if ($result['error']) {
        echo "   错误: " . $result['error'] . "\n";
    }
}

echo "\n3. 测试扫码抽奖API:\n";
$scanUrl = $baseUrl . "/lottery/scan";
$scanData = json_encode(['device_id' => 'test123', 'amount' => 1]);
$headers = ['Content-Type: application/json'];
$result = testApiEndpoint($scanUrl, 'POST', $scanData, $headers);
echo "   URL: " . $scanUrl . "\n";
echo "   HTTP状态码: " . $result['http_code'] . "\n";
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo "   ✓ JSON响应: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "   响应内容: " . substr($result['response'], 0, 300) . "...\n";
    }
} else {
    echo "   ✗ 请求失败\n";
    if ($result['error']) {
        echo "   错误: " . $result['error'] . "\n";
    }
}

echo "\n4. 测试微信登录API:\n";
$wechatLoginUrl = $baseUrl . "/wechat/login";
$loginData = json_encode(['code' => 'test_code']);
$headers = ['Content-Type: application/json'];
$result = testApiEndpoint($wechatLoginUrl, 'POST', $loginData, $headers);
echo "   URL: " . $wechatLoginUrl . "\n";
echo "   HTTP状态码: " . $result['http_code'] . "\n";
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo "   ✓ JSON响应: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "   响应内容: " . substr($result['response'], 0, 300) . "...\n";
    }
} else {
    echo "   ✗ 请求失败\n";
    if ($result['error']) {
        echo "   错误: " . $result['error'] . "\n";
    }
}

echo "\n5. 测试设备注册API:\n";
$deviceRegisterUrl = $baseUrl . "/device/register";
$registerData = json_encode(['device_id' => 'test123', 'device_name' => '测试设备']);
$headers = ['Content-Type: application/json'];
$result = testApiEndpoint($deviceRegisterUrl, 'POST', $registerData, $headers);
echo "   URL: " . $deviceRegisterUrl . "\n";
echo "   HTTP状态码: " . $result['http_code'] . "\n";
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo "   ✓ JSON响应: " . json_encode($data, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "   响应内容: " . substr($result['response'], 0, 300) . "...\n";
    }
} else {
    echo "   ✗ 请求失败\n";
    if ($result['error']) {
        echo "   错误: " . $result['error'] . "\n";
    }
}

echo "\n=== 测试完成 ===\n";