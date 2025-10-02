<?php
/**
 * 调试订单详情API问题
 * 分析为什么会出现"订单不存在"的错误
 */

// 设置错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 设置字符集
header('Content-Type: text/html; charset=utf-8');

echo "<h1>调试订单详情API问题</h1>\n";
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

// 获取订单数据分析
echo "<h2>订单数据分析</h2>\n";

// 查询订单总数
$totalOrdersQuery = "SELECT COUNT(*) as total FROM fa_order";
$totalOrders = $pdo->query($totalOrdersQuery)->fetch()['total'];
echo "<p>订单总数: <strong>$totalOrders</strong></p>\n";

// 查询最近的订单
$recentOrdersQuery = "SELECT id, order_id, openid, device_id, order_amount, pay_status, createtime FROM fa_order ORDER BY createtime DESC LIMIT 5";
$recentOrders = $pdo->query($recentOrdersQuery)->fetchAll();

echo "<h3>最近5个订单</h3>\n";
if (!empty($recentOrders)) {
    echo "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse: collapse; width: 100%;'>\n";
    echo "<tr style='background-color: #f0f0f0;'>\n";
    echo "<th>内部ID</th><th>订单号</th><th>OpenID</th><th>设备ID</th><th>金额</th><th>支付状态</th><th>创建时间</th>\n";
    echo "</tr>\n";
    
    foreach ($recentOrders as $order) {
        $createTime = date('Y-m-d H:i:s', $order['createtime']);
        $payStatusText = $order['pay_status'] == 1 ? '已支付' : '未支付';
        $payStatusColor = $order['pay_status'] == 1 ? 'green' : 'red';
        
        echo "<tr>\n";
        echo "<td>{$order['id']}</td>\n";
        echo "<td>{$order['order_id']}</td>\n";
        echo "<td>" . substr($order['openid'], 0, 10) . "...</td>\n";
        echo "<td>{$order['device_id']}</td>\n";
        echo "<td>{$order['order_amount']}</td>\n";
        echo "<td style='color: $payStatusColor;'>$payStatusText</td>\n";
        echo "<td>$createTime</td>\n";
        echo "</tr>\n";
    }
    echo "</table>\n";
    
    // 测试API调用逻辑
    echo "<h3>API调用测试</h3>\n";
    $testOrder = $recentOrders[0];
    $testOpenid = $testOrder['openid'];
    $testOrderId = $testOrder['id'];
    $testOrderNumber = $testOrder['order_id'];
    
    echo "<p><strong>测试数据:</strong></p>\n";
    echo "<ul>\n";
    echo "<li>OpenID: " . substr($testOpenid, 0, 15) . "...</li>\n";
    echo "<li>内部订单ID: $testOrderId</li>\n";
    echo "<li>订单号: $testOrderNumber</li>\n";
    echo "</ul>\n";
    
    // 模拟API查询逻辑 - 使用内部ID
    echo "<h4>测试1: 使用内部ID查询</h4>\n";
    $query1 = "SELECT * FROM fa_order WHERE openid = ? AND (id = ? OR order_id = ?)";
    $stmt1 = $pdo->prepare($query1);
    $stmt1->execute([$testOpenid, $testOrderId, $testOrderId]);
    $result1 = $stmt1->fetch();
    
    if ($result1) {
        echo "<p style='color: green;'>✅ 使用内部ID查询成功</p>\n";
    } else {
        echo "<p style='color: red;'>❌ 使用内部ID查询失败</p>\n";
    }
    
    // 模拟API查询逻辑 - 使用订单号
    echo "<h4>测试2: 使用订单号查询</h4>\n";
    $query2 = "SELECT * FROM fa_order WHERE openid = ? AND (id = ? OR order_id = ?)";
    $stmt2 = $pdo->prepare($query2);
    $stmt2->execute([$testOpenid, $testOrderNumber, $testOrderNumber]);
    $result2 = $stmt2->fetch();
    
    if ($result2) {
        echo "<p style='color: green;'>✅ 使用订单号查询成功</p>\n";
    } else {
        echo "<p style='color: red;'>❌ 使用订单号查询失败</p>\n";
    }
    
    // 测试错误的openid
    echo "<h4>测试3: 使用错误的OpenID</h4>\n";
    $wrongOpenid = 'wrong_openid_test';
    $query3 = "SELECT * FROM fa_order WHERE openid = ? AND (id = ? OR order_id = ?)";
    $stmt3 = $pdo->prepare($query3);
    $stmt3->execute([$wrongOpenid, $testOrderId, $testOrderId]);
    $result3 = $stmt3->fetch();
    
    if ($result3) {
        echo "<p style='color: green;'>✅ 使用错误OpenID查询成功（不应该发生）</p>\n";
    } else {
        echo "<p style='color: red;'>❌ 使用错误OpenID查询失败（正常）</p>\n";
    }
    
} else {
    echo "<p style='color: orange;'>⚠️ 没有找到订单数据</p>\n";
}

// 分析用户数据
echo "<h2>用户数据分析</h2>\n";
$userQuery = "SELECT COUNT(*) as total FROM fa_user";
$totalUsers = $pdo->query($userQuery)->fetch()['total'];
echo "<p>用户总数: <strong>$totalUsers</strong></p>\n";

// 查询最近的用户
$recentUsersQuery = "SELECT openid, nickname, createtime FROM fa_user ORDER BY createtime DESC LIMIT 3";
$recentUsers = $pdo->query($recentUsersQuery)->fetchAll();

if (!empty($recentUsers)) {
    echo "<h3>最近3个用户</h3>\n";
    echo "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse: collapse;'>\n";
    echo "<tr style='background-color: #f0f0f0;'>\n";
    echo "<th>OpenID</th><th>昵称</th><th>创建时间</th>\n";
    echo "</tr>\n";
    
    foreach ($recentUsers as $user) {
        $createTime = date('Y-m-d H:i:s', $user['createtime']);
        echo "<tr>\n";
        echo "<td>" . substr($user['openid'], 0, 15) . "...</td>\n";
        echo "<td>{$user['nickname']}</td>\n";
        echo "<td>$createTime</td>\n";
        echo "</tr>\n";
    }
    echo "</table>\n";
}

// 问题分析和建议
echo "<h2>问题分析与修复建议</h2>\n";
echo "<div style='background-color: #f8f9fa; padding: 15px; border-left: 4px solid #007bff;'>\n";
echo "<h3>可能的问题原因：</h3>\n";
echo "<ol>\n";
echo "<li><strong>OpenID不匹配：</strong> 请求的openid与订单中的openid不一致</li>\n";
echo "<li><strong>订单ID格式问题：</strong> 传入的order_id可能是字符串格式的订单号，而不是数字ID</li>\n";
echo "<li><strong>数据权限问题：</strong> 用户只能查看自己的订单</li>\n";
echo "<li><strong>订单状态问题：</strong> 某些状态的订单可能被过滤</li>\n";
echo "</ol>\n";

echo "<h3>修复建议：</h3>\n";
echo "<ol>\n";
echo "<li><strong>改进查询逻辑：</strong> 支持同时通过内部ID和订单号查询</li>\n";
echo "<li><strong>增强错误提示：</strong> 提供更详细的错误信息，帮助调试</li>\n";
echo "<li><strong>添加日志记录：</strong> 记录查询参数，便于问题排查</li>\n";
echo "<li><strong>参数验证：</strong> 确保传入的参数格式正确</li>\n";
echo "</ol>\n";
echo "</div>\n";

echo "<p><em>调试完成时间: " . date('Y-m-d H:i:s') . "</em></p>\n";
?>