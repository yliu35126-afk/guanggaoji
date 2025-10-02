<?php
/**
 * 测试修复后的API接口
 * 验证设备分润奖品API和订单详情API的修复效果
 */

// 设置错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 设置字符集
header('Content-Type: text/html; charset=utf-8');

echo "<h1>测试修复后的API接口</h1>\n";
echo "<hr>\n";

// 数据库配置
$dbConfig = [
    'host' => '127.0.0.1',
    'dbname' => 'tv923',
    'username' => 'root',
    'password' => '123456',
    'charset' => 'utf8mb4'
];

// 连接数据库
try {
    $pdo = new PDO(
        "mysql:host={$dbConfig['host']};dbname={$dbConfig['dbname']};charset={$dbConfig['charset']}",
        $dbConfig['username'],
        $dbConfig['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES {$dbConfig['charset']}"
        ]
    );
    echo "<p style='color: green;'>✅ 数据库连接成功</p>\n";
} catch (PDOException $e) {
    echo "<p style='color: red;'>❌ 数据库连接失败: " . $e->getMessage() . "</p>\n";
    exit;
}

// 获取测试数据
$deviceQuery = "SELECT device_id, merchant, profit_config_ids FROM fa_device WHERE is_debug = 0 LIMIT 1";
$device = $pdo->query($deviceQuery)->fetch();

$orderQuery = "SELECT id, order_id, openid, device_id FROM fa_order ORDER BY createtime DESC LIMIT 1";
$order = $pdo->query($orderQuery)->fetch();

$userQuery = "SELECT openid FROM fa_user ORDER BY createtime DESC LIMIT 1";
$user = $pdo->query($userQuery)->fetch();

echo "<h2>测试数据准备</h2>\n";
echo "<p><strong>测试设备:</strong> " . ($device ? $device['device_id'] : '无') . "</p>\n";
echo "<p><strong>测试订单:</strong> " . ($order ? $order['order_id'] : '无') . "</p>\n";
echo "<p><strong>测试用户:</strong> " . ($user ? substr($user['openid'], 0, 15) . '...' : '无') . "</p>\n";

// API测试函数
function testApi($url, $params = [], $method = 'GET') {
    $ch = curl_init();
    
    if ($method === 'GET' && !empty($params)) {
        $url .= '?' . http_build_query($params);
    }
    
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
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

echo "<hr>\n";
echo "<h2>API测试结果</h2>\n";

$baseUrl = 'http://localhost/fuwuqi09-26/extracted/gWRGDVqZTd.php';
$testResults = [];

// 测试1: 设备分润奖品API - 使用有配置的设备
if ($device) {
    echo "<h3>测试1: 设备分润奖品API（有配置设备）</h3>\n";
    $params = [
        'addons' => '',
        'controller' => 'device',
        'action' => 'profitprizes',
        'device_id' => $device['device_id'],
        'lottery_amount' => '0.01'
    ];
    
    // 修正URL路径
    $testUrl = 'http://localhost/fuwuqi09-26/extracted/gWRGDVqZTd.php';
    $result = testApi($testUrl, $params);
    $testResults['profit_prizes_configured'] = $result;
    
    echo "<p><strong>请求URL:</strong> $testUrl?" . http_build_query($params) . "</p>\n";
    echo "<p><strong>HTTP状态码:</strong> {$result['http_code']}</p>\n";
    
    if ($result['error']) {
        echo "<p style='color: red;'><strong>错误:</strong> {$result['error']}</p>\n";
    } else {
        $responseData = json_decode($result['response'], true);
        if ($responseData && isset($responseData['code'])) {
            $statusColor = $responseData['code'] == 1 ? 'green' : 'red';
            $statusText = $responseData['code'] == 1 ? '成功' : '失败';
            echo "<p style='color: $statusColor;'><strong>API状态:</strong> $statusText</p>\n";
            echo "<p><strong>返回消息:</strong> {$responseData['msg']}</p>\n";
            
            if ($responseData['code'] == 1 && isset($responseData['data'])) {
                $data = $responseData['data'];
                echo "<p><strong>配置ID:</strong> {$data['config_id']}</p>\n";
                echo "<p><strong>配置名称:</strong> {$data['config_name']}</p>\n";
                echo "<p><strong>供应商奖品数:</strong> {$data['total_supplier_prizes']}</p>\n";
                echo "<p><strong>商户奖品数:</strong> {$data['total_merchant_prizes']}</p>\n";
            }
        } else {
            echo "<p style='color: orange;'><strong>响应:</strong> " . htmlspecialchars($result['response']) . "</p>\n";
        }
    }
}

// 测试2: 设备分润奖品API - 使用无配置的设备（测试默认配置功能）
echo "<h3>测试2: 设备分润奖品API（无配置设备 - 测试默认配置）</h3>\n";
$params = [
    'addons' => '',
    'controller' => 'device',
    'action' => 'profitprizes',
    'device_id' => 'testdev8888888888',
    'lottery_amount' => '0.01'
];

$result = testApi($baseUrl, $params);
$testResults['profit_prizes_default'] = $result;

echo "<p><strong>请求URL:</strong> $baseUrl?" . http_build_query($params) . "</p>\n";
echo "<p><strong>HTTP状态码:</strong> {$result['http_code']}</p>\n";

if ($result['error']) {
    echo "<p style='color: red;'><strong>错误:</strong> {$result['error']}</p>\n";
} else {
    $responseData = json_decode($result['response'], true);
    if ($responseData && isset($responseData['code'])) {
        $statusColor = $responseData['code'] == 1 ? 'green' : 'red';
        $statusText = $responseData['code'] == 1 ? '成功' : '失败';
        echo "<p style='color: $statusColor;'><strong>API状态:</strong> $statusText</p>\n";
        echo "<p><strong>返回消息:</strong> {$responseData['msg']}</p>\n";
        
        if ($responseData['code'] == 1 && isset($responseData['data'])) {
            echo "<p style='color: green;'>✅ 默认配置功能正常工作</p>\n";
        }
    } else {
        echo "<p style='color: orange;'><strong>响应:</strong> " . htmlspecialchars($result['response']) . "</p>\n";
    }
}

// 测试3: 订单详情API - 使用真实订单数据
if ($order && $user) {
    echo "<h3>测试3: 订单详情API（真实数据）</h3>\n";
    $params = [
        'addons' => '',
        'controller' => 'orders',
        'action' => 'detail',
        'openid' => $order['openid'],
        'order_id' => $order['id']
    ];
    
    $result = testApi($baseUrl, $params);
    $testResults['order_detail_real'] = $result;
    
    echo "<p><strong>请求URL:</strong> $baseUrl?" . http_build_query($params) . "</p>\n";
    echo "<p><strong>HTTP状态码:</strong> {$result['http_code']}</p>\n";
    
    if ($result['error']) {
        echo "<p style='color: red;'><strong>错误:</strong> {$result['error']}</p>\n";
    } else {
        $responseData = json_decode($result['response'], true);
        if ($responseData && isset($responseData['code'])) {
            $statusColor = $responseData['code'] == 1 ? 'green' : 'red';
            $statusText = $responseData['code'] == 1 ? '成功' : '失败';
            echo "<p style='color: $statusColor;'><strong>API状态:</strong> $statusText</p>\n";
            echo "<p><strong>返回消息:</strong> {$responseData['msg']}</p>\n";
            
            if ($responseData['code'] == 1 && isset($responseData['data'])) {
                $data = $responseData['data'];
                echo "<p><strong>订单号:</strong> {$data['order_id']}</p>\n";
                echo "<p><strong>订单金额:</strong> {$data['amount']}</p>\n";
                echo "<p><strong>设备ID:</strong> {$data['device_id']}</p>\n";
            }
        } else {
            echo "<p style='color: orange;'><strong>响应:</strong> " . htmlspecialchars($result['response']) . "</p>\n";
        }
    }
}

// 测试4: 订单详情API - 使用错误的openid（测试错误处理）
if ($order) {
    echo "<h3>测试4: 订单详情API（错误OpenID - 测试错误处理）</h3>\n";
    $params = [
        'addons' => '',
        'controller' => 'orders',
        'action' => 'detail',
        'openid' => 'wrong_openid_test',
        'order_id' => $order['id']
    ];
    
    $result = testApi($baseUrl, $params);
    $testResults['order_detail_error'] = $result;
    
    echo "<p><strong>请求URL:</strong> $baseUrl?" . http_build_query($params) . "</p>\n";
    echo "<p><strong>HTTP状态码:</strong> {$result['http_code']}</p>\n";
    
    if ($result['error']) {
        echo "<p style='color: red;'><strong>错误:</strong> {$result['error']}</p>\n";
    } else {
        $responseData = json_decode($result['response'], true);
        if ($responseData && isset($responseData['code'])) {
            $statusColor = $responseData['code'] == 0 ? 'green' : 'red'; // 期望失败
            $statusText = $responseData['code'] == 0 ? '正确失败' : '意外成功';
            echo "<p style='color: $statusColor;'><strong>API状态:</strong> $statusText</p>\n";
            echo "<p><strong>返回消息:</strong> {$responseData['msg']}</p>\n";
            
            if ($responseData['code'] == 0) {
                echo "<p style='color: green;'>✅ 错误处理功能正常工作</p>\n";
            }
        } else {
            echo "<p style='color: orange;'><strong>响应:</strong> " . htmlspecialchars($result['response']) . "</p>\n";
        }
    }
}

// 测试总结
echo "<hr>\n";
echo "<h2>测试总结</h2>\n";

$successCount = 0;
$totalCount = count($testResults);

foreach ($testResults as $testName => $result) {
    $responseData = json_decode($result['response'], true);
    if ($result['http_code'] == 200 && $responseData) {
        if (($testName === 'order_detail_error' && $responseData['code'] == 0) || 
            ($testName !== 'order_detail_error' && $responseData['code'] == 1)) {
            $successCount++;
        }
    }
}

$successRate = $totalCount > 0 ? round(($successCount / $totalCount) * 100, 1) : 0;

echo "<div style='background-color: #f8f9fa; padding: 15px; border-left: 4px solid #007bff;'>\n";
echo "<h3>修复效果评估</h3>\n";
echo "<p><strong>测试通过率:</strong> $successCount/$totalCount ($successRate%)</p>\n";

if ($successRate >= 75) {
    echo "<p style='color: green;'><strong>✅ 修复效果良好</strong> - 大部分API功能正常</p>\n";
} elseif ($successRate >= 50) {
    echo "<p style='color: orange;'><strong>⚠️ 修复效果一般</strong> - 部分API仍有问题</p>\n";
} else {
    echo "<p style='color: red;'><strong>❌ 修复效果不佳</strong> - 多数API仍有问题</p>\n";
}

echo "<h4>修复内容回顾:</h4>\n";
echo "<ul>\n";
echo "<li><strong>设备分润奖品API:</strong> 为无配置设备提供默认配置支持</li>\n";
echo "<li><strong>订单详情API:</strong> 增强错误处理和调试信息</li>\n";
echo "</ul>\n";
echo "</div>\n";

echo "<p><em>测试完成时间: " . date('Y-m-d H:i:s') . "</em></p>\n";
?>