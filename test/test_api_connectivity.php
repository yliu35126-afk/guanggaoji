<?php
/**
 * 小程序与后端API连通性测试脚本
 * 测试关键API接口的连通性和数据流转
 */

// 设置错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 设置字符集
header('Content-Type: text/html; charset=utf-8');

echo "<h1>小程序与后端API连通性测试</h1>\n";
echo "<hr>\n";

// 测试配置
$baseUrl = 'https://yiqilishi.com.cn';
$apiUrl = $baseUrl . '/api';
$adminUrl = $baseUrl . '/gWRGDVqZTd.php';

// 测试用例
$testCases = [
    // 1. 微信登录API
    [
        'name' => '微信登录API',
        'url' => $apiUrl . '/wechat/login',
        'method' => 'POST',
        'data' => [
            'code' => 'test_code_123',
            'userInfo' => [
                'nickName' => '测试用户',
                'avatarUrl' => 'https://example.com/avatar.jpg'
            ]
        ]
    ],
    
    // 2. 设备信息API
    [
        'name' => '设备分润配置API',
        'url' => $apiUrl . '/device/profitconfig',
        'method' => 'GET',
        'data' => [
            'device_id' => 'TEST001'
        ]
    ],
    
    // 3. 设备分润奖品API
    [
        'name' => '设备分润奖品API',
        'url' => $apiUrl . '/device/profitprizes',
        'method' => 'GET',
        'data' => [
            'device_id' => 'TEST001',
            'config_id' => 1
        ]
    ],
    
    // 4. 设备分享内容API
    [
        'name' => '设备分享内容API',
        'url' => $apiUrl . '/device/shareContent',
        'method' => 'GET',
        'data' => [
            'device_id' => 'TEST001'
        ]
    ],
    
    // 5. 订单列表API
    [
        'name' => '订单列表API',
        'url' => $apiUrl . '/orders/getList',
        'method' => 'GET',
        'data' => [
            'openid' => 'test_openid_123',
            'page' => 1,
            'limit' => 10
        ]
    ],
    
    // 6. 订单详情API
    [
        'name' => '订单详情API',
        'url' => $apiUrl . '/orders/detail',
        'method' => 'GET',
        'data' => [
            'order_id' => 1
        ]
    ],
    
    // 7. 订单操作API
    [
        'name' => '订单操作API',
        'url' => $apiUrl . '/orders/action',
        'method' => 'POST',
        'data' => [
            'device_id' => 'TEST001',
            'openid' => 'test_openid_123',
            'amount' => 1.00
        ]
    ],
    
    // 8. 代理角色查询API
    [
        'name' => '代理角色查询API',
        'url' => $apiUrl . '/agent/getRoleByOpenId',
        'method' => 'GET',
        'data' => [
            'openid' => 'test_openid_123'
        ]
    ],
    
    // 9. 订单验证API
    [
        'name' => '订单验证API',
        'url' => $apiUrl . '/agent/verifyOrder',
        'method' => 'POST',
        'data' => [
            'order_id' => 1,
            'verification_code' => '123456'
        ]
    ],
    
    // 10. 提现记录API
    [
        'name' => '提现记录API',
        'url' => $apiUrl . '/withdraw/records',
        'method' => 'GET',
        'data' => [
            'user_id' => 'test_openid_123'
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
        echo "<p><strong>返回数据:</strong> " . json_encode($analysis['data'], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "</p>\n";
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
if ($successCount > $totalCount * 0.7) {
    echo "<p style='color: green; font-size: 18px; font-weight: bold;'>✅ 小程序与后端基本打通，大部分API接口正常工作</p>\n";
} elseif ($successCount > $totalCount * 0.4) {
    echo "<p style='color: orange; font-size: 18px; font-weight: bold;'>⚠️ 小程序与后端部分打通，部分API接口存在问题</p>\n";
} else {
    echo "<p style='color: red; font-size: 18px; font-weight: bold;'>❌ 小程序与后端连通性较差，需要检查配置和网络</p>\n";
}

echo "<h3>建议</h3>\n";
echo "<ul>\n";
echo "<li>检查失败的API接口，确认参数格式和业务逻辑</li>\n";
echo "<li>验证数据库连接和数据完整性</li>\n";
echo "<li>确认WebSocket服务是否正常运行</li>\n";
echo "<li>测试实际的微信小程序登录流程</li>\n";
echo "</ul>\n";

echo "<p><em>测试完成时间: " . date('Y-m-d H:i:s') . "</em></p>\n";
?>