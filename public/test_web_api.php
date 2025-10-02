<?php
/**
 * Web API测试 - 通过Web服务器测试API
 */

// 设置错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

echo "<h2>设备分润配置API测试</h2>";

$device_id = 'DEV_107E8AF6ABC78E5B';
$api_url = "http://localhost/fuwuqi09-26/extracted/public/index.php/api/device/profitconfig?device_id=" . $device_id;

echo "<p><strong>测试URL:</strong> " . htmlspecialchars($api_url) . "</p>";

// 使用cURL测试API
$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $api_url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_FOLLOWLOCATION, false); // 不跟随重定向
curl_setopt($ch, CURLOPT_TIMEOUT, 30);
curl_setopt($ch, CURLOPT_HEADER, true); // 包含响应头
curl_setopt($ch, CURLOPT_NOBODY, false);

$response = curl_exec($ch);
$http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$error = curl_error($ch);
curl_close($ch);

echo "<h3>响应结果:</h3>";
echo "<p><strong>HTTP状态码:</strong> " . $http_code . "</p>";

if ($error) {
    echo "<p><strong>cURL错误:</strong> " . htmlspecialchars($error) . "</p>";
}

echo "<h4>完整响应:</h4>";
echo "<pre>" . htmlspecialchars($response) . "</pre>";

// 分离响应头和响应体
$header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
if ($header_size > 0) {
    $headers = substr($response, 0, $header_size);
    $body = substr($response, $header_size);
    
    echo "<h4>响应头:</h4>";
    echo "<pre>" . htmlspecialchars($headers) . "</pre>";
    
    echo "<h4>响应体:</h4>";
    echo "<pre>" . htmlspecialchars($body) . "</pre>";
    
    // 尝试解析JSON
    $json_data = json_decode($body, true);
    if ($json_data) {
        echo "<h4>解析后的JSON:</h4>";
        echo "<pre>" . json_encode($json_data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "</pre>";
    }
}

echo "<hr>";
echo "<p>测试时间: " . date('Y-m-d H:i:s') . "</p>";
?>