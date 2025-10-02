<?php
/**
 * 使用真实设备数据测试API连通性
 * 从数据库获取真实的设备ID和用户数据进行测试
 */

// 设置错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 设置字符集
header('Content-Type: text/html; charset=utf-8');

echo "<h1>使用真实数据测试小程序与后端API连通性</h1>\n";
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

// 获取真实数据
echo "<h2>获取真实测试数据</h2>\n";

// 获取设备数据
$deviceQuery = "SELECT device_id, merchant, qrcode_url, lottery_amount FROM fa_device WHERE is_debug = 0 LIMIT 5";
$devices = $pdo->query($deviceQuery)->fetchAll();
echo "<p>找到 " . count($devices) . " 个活跃设备</p>\n";

// 获取用户数据
$userQuery = "SELECT openid, nickname FROM fa_user WHERE status = 'normal' LIMIT 3";
$users = $pdo->query($userQuery)->fetchAll();
echo "<p>找到 " . count($users) . " 个正常用户</p>\n";

// 获取订单数据
$orderQuery = "SELECT id, openid, device_id, amount FROM fa_order LIMIT 3";
$orders = $pdo->query($orderQuery)->fetchAll();
echo "<p>找到 " . count($orders) . " 个订单记录</p>\n";

if (empty($devices)) {
    echo "<p style='color: red;'>❌ 没有找到可用的设备数据，无法进行测试</p>\n";
    exit;
}

// 测试配置
$baseUrl = 'https://yiqilishi.com.cn';
$apiUrl = $baseUrl . '/api';

// 使用真实数据的测试用例
$testDevice = $devices[0];
$testUser = !empty($users) ? $users[0] : ['openid' => 'test_openid_123'];
$testOrder = !empty($orders) ? $orders[0] : ['id' => 1];

echo "<h3>测试数据</h3>\n";
echo "<ul>\n";
echo "<li><strong>测试设备:</strong> {$testDevice['device_id']} ({$testDevice['merchant']})</li>\n";
echo "<li><strong>测试用户:</strong> {$testUser['openid']}</li>\n";
echo "<li><strong>测试订单:</strong> {$testOrder['id']}</li>\n";
echo "</ul>\n";

$testCases = [
    // 1. 设备分润配置API
    [
        'name' => '设备分润配置API',
        'url' => $apiUrl . '/device/profitconfig',
        'method' => 'GET',
        'data' => [
            'device_id' => $testDevice['device_id']
        ]
    ],
    
    // 2. 设备分润奖品API
    [
        'name' => '设备分润奖品API',
        'url' => $apiUrl . '/device/profitprizes',
        'method' => 'GET',
        'data' => [
            'device_id' => $testDevice['device_id'],
            'config_id' => 1
        ]
    ],
    
    // 3. 设备分享内容API
    [
        'name' => '设备分享内容API',
        'url' => $apiUrl . '/device/shareContent',
        'method' => 'GET',
        'data' => [
            'device_id' => $testDevice['device_id']
        ]
    ],
    
    // 4. 订单列表API
    [
        'name' => '订单列表API',
        'url' => $apiUrl . '/orders/getList',
        'method' => 'GET',
        'data' => [
            'openid' => $testUser['openid'],
            'page' => 1,
            'limit' => 10
        ]
    ],
    
    // 5. 订单详情API
    [
        'name' => '订单详情API',
        'url' => $apiUrl . '/orders/detail',
        'method' => 'GET',
        'data' => [
            'order_id' => $testOrder['id'],
            'openid' => $testUser['openid']
        ]
    ]
];

/**
 * 发送HTTP请求
 */
function sendRequest($url, $method = 'GET', $data = []) {
    $ch = curl_init();
    
    // 基础配置
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 30);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    
    // 设置请求头
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json',
        'User-Agent: API-Test/1.0'
    ];
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    
    // 根据请求方法设置参数
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if (!empty($data)) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }
    } elseif ($method === 'GET' && !empty($data)) {
        $url .= '?' . http_build_query($data);
        curl_setopt($ch, CURLOPT_URL, $url);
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

/**
 * 分析响应结果
 */
function analyzeResponse($response, $httpCode, $error) {
    if (!empty($error)) {
        return [
            'status' => 'ERROR',
            'message' => "网络错误: $error"
        ];
    }
    
    if ($httpCode !== 200) {
        return [
            'status' => 'HTTP_ERROR',
            'message' => "HTTP状态码: $httpCode"
        ];
    }
    
    $data = json_decode($response, true);
    if (json_last_error() !== JSON_ERROR_NONE) {
        return [
            'status' => 'JSON_ERROR',
            'message' => "JSON解析错误: " . json_last_error_msg(),
            'raw_response' => substr($response, 0, 200) . '...'
        ];
    }
    
    // 检查API响应格式
    if (isset($data['code'])) {
        if ($data['code'] == 1) {
            return [
                'status' => 'SUCCESS',
                'message' => $data['msg'] ?? '操作成功',
                'data' => $data['data'] ?? null
            ];
        } else {
            return [
                'status' => 'API_ERROR',
                'message' => $data['msg'] ?? '未知错误',
                'code' => $data['code']
            ];
        }
    }
    
    return [
        'status' => 'UNKNOWN',
        'message' => '响应格式不符合预期',
        'raw_response' => substr($response, 0, 200) . '...'
    ];
}

// 执行测试
$results = [];
$successCount = 0;
$totalCount = count($testCases);

echo "<h2>开始测试 $totalCount 个API接口...</h2>\n";

foreach ($testCases as $index => $testCase) {
    $testNumber = $index + 1;
    echo "<h3>[$testNumber/$totalCount] 测试: {$testCase['name']}</h3>\n";
    
    $url = $testCase['url'];
    if ($testCase['method'] === 'GET' && !empty($testCase['data'])) {
        $url .= '?' . http_build_query($testCase['data']);
    }
    
    echo "<p><strong>请求URL:</strong> $url</p>\n";
    echo "<p><strong>请求方法:</strong> {$testCase['method']}</p>\n";
    
    if ($testCase['method'] === 'POST' && !empty($testCase['data'])) {
        echo "<p><strong>请求数据:</strong> " . json_encode($testCase['data'], JSON_UNESCAPED_UNICODE) . "</p>\n";
    }
    
    // 发送请求
    $result = sendRequest($testCase['url'], $testCase['method'], $testCase['data']);
    $analysis = analyzeResponse($result['response'], $result['http_code'], $result['error']);
    
    // 显示结果
    $statusColor = '';
    switch ($analysis['status']) {
        case 'SUCCESS':
            $statusColor = 'color: green;';
            $successCount++;
            break;
        case 'API_ERROR':
            $statusColor = 'color: orange;';
            break;
        default:
            $statusColor = 'color: red;';
            break;
    }
    
    echo "<p><strong>测试结果:</strong> <span style='$statusColor'>{$analysis['status']}</span></p>\n";
    echo "<p><strong>响应消息:</strong> {$analysis['message']}</p>\n";
    
    if (isset($analysis['code'])) {
        echo "<p><strong>错误代码:</strong> {$analysis['code']}</p>\n";
    }
    
    if (isset($analysis['data']) && !empty($analysis['data'])) {
        $dataPreview = is_array($analysis['data']) ? json_encode($analysis['data'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : $analysis['data'];
        if (strlen($dataPreview) > 500) {
            $dataPreview = substr($dataPreview, 0, 500) . '...';
        }
        echo "<p><strong>返回数据:</strong> <pre>$dataPreview</pre></p>\n";
    }
    
    if (isset($analysis['raw_response'])) {
        echo "<p><strong>原始响应:</strong> {$analysis['raw_response']}</p>\n";
    }
    
    $results[] = [
        'name' => $testCase['name'],
        'url' => $testCase['url'],
        'method' => $testCase['method'],
        'status' => $analysis['status'],
        'message' => $analysis['message']
    ];
    
    echo "<hr>\n";
    
    // 避免请求过快
    usleep(500000); // 0.5秒延迟
}

// 测试WebSocket连接
echo "<h2>测试WebSocket服务</h2>\n";
$websocketHost = 'yiqilishi.com.cn';
$websocketPort = 2346;

$websocketTest = @fsockopen($websocketHost, $websocketPort, $errno, $errstr, 5);
if ($websocketTest) {
    echo "<p style='color: green;'>✅ WebSocket服务端口 $websocketPort 可访问</p>\n";
    fclose($websocketTest);
} else {
    echo "<p style='color: red;'>❌ WebSocket服务端口 $websocketPort 不可访问 ($errno: $errstr)</p>\n";
}

// 测试总结
echo "<h2>测试总结</h2>\n";
echo "<p><strong>总测试数:</strong> $totalCount</p>\n";
echo "<p><strong>成功数:</strong> <span style='color: green;'>$successCount</span></p>\n";
echo "<p><strong>失败数:</strong> <span style='color: red;'>" . ($totalCount - $successCount) . "</span></p>\n";
echo "<p><strong>成功率:</strong> " . round(($successCount / $totalCount) * 100, 2) . "%</p>\n";

// 详细结果表格
echo "<h3>详细结果</h3>\n";
echo "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse: collapse; width: 100%;'>\n";
echo "<tr style='background-color: #f0f0f0;'>\n";
echo "<th>序号</th><th>接口名称</th><th>请求方法</th><th>状态</th><th>消息</th>\n";
echo "</tr>\n";

foreach ($results as $index => $result) {
    $statusColor = '';
    switch ($result['status']) {
        case 'SUCCESS':
            $statusColor = 'background-color: #d4edda;';
            break;
        case 'API_ERROR':
            $statusColor = 'background-color: #fff3cd;';
            break;
        default:
            $statusColor = 'background-color: #f8d7da;';
            break;
    }
    
    echo "<tr style='$statusColor'>\n";
    echo "<td>" . ($index + 1) . "</td>\n";
    echo "<td>{$result['name']}</td>\n";
    echo "<td>{$result['method']}</td>\n";
    echo "<td>{$result['status']}</td>\n";
    echo "<td>{$result['message']}</td>\n";
    echo "</tr>\n";
}

echo "</table>\n";

// 连通性结论
echo "<h2>连通性结论</h2>\n";
if ($successCount >= $totalCount * 0.8) {
    echo "<p style='color: green; font-size: 18px; font-weight: bold;'>✅ 小程序与后端已经打通，API接口工作正常</p>\n";
} elseif ($successCount >= $totalCount * 0.6) {
    echo "<p style='color: orange; font-size: 18px; font-weight: bold;'>⚠️ 小程序与后端基本打通，部分API接口需要优化</p>\n";
} else {
    echo "<p style='color: red; font-size: 18px; font-weight: bold;'>❌ 小程序与后端连通性存在问题，需要进一步检查</p>\n";
}

echo "<h3>系统状态分析</h3>\n";
echo "<ul>\n";
echo "<li><strong>数据库连接:</strong> ✅ 正常</li>\n";
echo "<li><strong>设备数据:</strong> ✅ 有 " . count($devices) . " 个活跃设备</li>\n";
echo "<li><strong>用户数据:</strong> ✅ 有 " . count($users) . " 个正常用户</li>\n";
echo "<li><strong>订单数据:</strong> ✅ 有 " . count($orders) . " 个订单记录</li>\n";
echo "<li><strong>API接口:</strong> " . ($successCount >= $totalCount * 0.6 ? "✅" : "❌") . " $successCount/$totalCount 个接口正常</li>\n";
echo "</ul>\n";

echo "<p><em>测试完成时间: " . date('Y-m-d H:i:s') . "</em></p>\n";
?>