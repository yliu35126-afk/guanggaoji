<?php
// API端点调试脚本
define('APP_PATH', __DIR__ . '/../application/');
define('ROOT_PATH', __DIR__ . '/../');

// 加载ThinkPHP框架
require_once ROOT_PATH . 'thinkphp/start.php';

use think\Db;
use think\Config;

echo "=== API端点调试 ===\n";

// 测试API端点
function testApiEndpoint($url, $method = 'GET', $data = null) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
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

// 1. 测试微信配置API
echo "1. 测试微信配置:\n";
try {
    $wechatConfig = Config::get('wechat.miniprogram');
    echo "   AppID: " . $wechatConfig['appid'] . "\n";
    echo "   Secret: " . substr($wechatConfig['secret'], 0, 10) . "...\n";
    
    // 测试微信API连通性
    $tokenUrl = "https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid=" . $wechatConfig['appid'] . "&secret=" . $wechatConfig['secret'];
    $result = testApiEndpoint($tokenUrl);
    
    if ($result['http_code'] == 200) {
        $tokenData = json_decode($result['response'], true);
        if (isset($tokenData['access_token'])) {
            echo "   ✓ 微信API连接成功\n";
        } else {
            echo "   ✗ 微信API返回错误: " . ($tokenData['errmsg'] ?? '未知错误') . "\n";
        }
    } else {
        echo "   ✗ 微信API连接失败，HTTP状态码: " . $result['http_code'] . "\n";
    }
} catch (Exception $e) {
    echo "   ✗ 微信配置错误: " . $e->getMessage() . "\n";
}

// 2. 测试本地API端点
echo "\n2. 测试本地API端点:\n";
$baseUrl = "http://localhost:8080/gWRGDVqZTd.php";

// 测试抽奖记录API
$lotteryUrl = $baseUrl . "?addons=lottery&controller=lottery&action=records";
$result = testApiEndpoint($lotteryUrl);
echo "   抽奖记录API: HTTP " . $result['http_code'];
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo " - 响应码: " . $data['code'] . "\n";
    } else {
        echo " - 非JSON响应\n";
    }
} else {
    echo " - 失败\n";
}

// 测试设备配置API
$deviceUrl = $baseUrl . "?addons=device&controller=device&action=profitconfig&device_id=test123";
$result = testApiEndpoint($deviceUrl);
echo "   设备配置API: HTTP " . $result['http_code'];
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo " - 响应码: " . $data['code'] . "\n";
    } else {
        echo " - 非JSON响应\n";
    }
} else {
    echo " - 失败\n";
}

// 测试扫码API
$scanUrl = $baseUrl . "?addons=lottery&controller=lottery&action=scan";
$scanData = json_encode(['device_id' => 'test123', 'amount' => 1]);
$result = testApiEndpoint($scanUrl, 'POST', $scanData);
echo "   扫码抽奖API: HTTP " . $result['http_code'];
if ($result['http_code'] == 200) {
    $data = json_decode($result['response'], true);
    if (isset($data['code'])) {
        echo " - 响应码: " . $data['code'] . "\n";
    } else {
        echo " - 非JSON响应\n";
    }
} else {
    echo " - 失败\n";
}

// 3. 检查路由配置
echo "\n3. 检查路由配置:\n";
try {
    $routeFile = ROOT_PATH . 'application/api/route.php';
    if (file_exists($routeFile)) {
        echo "   ✓ API路由文件存在\n";
        $routes = include $routeFile;
        if (is_array($routes)) {
            echo "   ✓ 路由配置加载成功，共 " . count($routes) . " 条路由\n";
        }
    } else {
        echo "   ✗ API路由文件不存在\n";
    }
} catch (Exception $e) {
    echo "   ✗ 路由检查错误: " . $e->getMessage() . "\n";
}

echo "\n=== 调试完成 ===\n";