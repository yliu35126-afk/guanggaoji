<?php
/**
 * 扫码核销功能完整测试脚本
 * 测试扫码核销的完整流程
 */

// 直接配置数据库连接参数
$config = [
    'hostname' => '127.0.0.1',
    'database' => 'tv923',
    'username' => 'root',
    'password' => '123456',
    'charset' => 'utf8mb4',
    'prefix' => 'fa_'
];

try {
    $pdo = new PDO(
        "mysql:host={$config['hostname']};dbname={$config['database']};charset={$config['charset']}", 
        $config['username'], 
        $config['password']
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✅ 数据库连接成功\n";
    echo "字符集: {$config['charset']}\n\n";
} catch (PDOException $e) {
    echo "❌ 数据库连接失败: " . $e->getMessage() . "\n";
    exit(1);
}

// 测试1: 检查核心表结构
echo "=== 测试1: 检查核心表结构 ===\n";
$tables = ['fa_order', 'fa_prize', 'fa_user', 'fa_device'];
foreach ($tables as $table) {
    try {
        $stmt = $pdo->query("SHOW CREATE TABLE $table");
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        if (strpos($result['Create Table'], 'utf8mb4') !== false) {
            echo "✅ $table 表字符集正确 (utf8mb4)\n";
        } else {
            echo "⚠️  $table 表字符集可能不正确\n";
        }
    } catch (Exception $e) {
        echo "❌ $table 表检查失败: " . $e->getMessage() . "\n";
    }
}

// 测试2: 检查订单数据
echo "\n=== 测试2: 检查订单数据 ===\n";
try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_order WHERE order_status = 1 AND pay_status = 'paid'");
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "✅ 已支付订单数量: {$result['count']}\n";
    
    // 获取一个可核销的订单
    $stmt = $pdo->query("SELECT id, verification_code, prize_id, prize_name, verification_status FROM fa_order WHERE order_status = 1 AND pay_status = 'paid' AND verification_status = 0 LIMIT 1");
    $order = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($order) {
        echo "✅ 找到可核销订单:\n";
        echo "   订单ID: {$order['id']}\n";
        echo "   核销码: {$order['verification_code']}\n";
        echo "   奖品ID: {$order['prize_id']}\n";
        echo "   奖品名称: {$order['prize_name']}\n";
        echo "   核销状态: {$order['verification_status']}\n";
        
        // 保存测试用的核销码
        $testVerificationCode = $order['verification_code'];
    } else {
        echo "⚠️  没有找到可核销的订单\n";
        $testVerificationCode = null;
    }
} catch (Exception $e) {
    echo "❌ 订单数据检查失败: " . $e->getMessage() . "\n";
    $testVerificationCode = null;
}

// 测试3: 模拟扫码API调用
echo "\n=== 测试3: 模拟扫码API调用 ===\n";
if ($testVerificationCode) {
    // 模拟API请求数据
    $apiData = [
        'raw_input' => "https://yiqilishi.com.cn/index.php?verification={$testVerificationCode}",
        'openid' => 'test_openid_' . time()
    ];
    
    echo "模拟扫码数据:\n";
    echo "   原始输入: {$apiData['raw_input']}\n";
    echo "   用户OpenID: {$apiData['openid']}\n";
    
    // 测试核销码提取逻辑
    $extractedCode = extractVerificationCodeFromUrl($apiData['raw_input']);
    if ($extractedCode === $testVerificationCode) {
        echo "✅ 核销码提取正确: $extractedCode\n";
    } else {
        echo "❌ 核销码提取失败，期望: $testVerificationCode，实际: $extractedCode\n";
    }
} else {
    echo "⚠️  跳过API测试，没有可用的核销码\n";
}

// 测试4: 检查WebSocket配置
echo "\n=== 测试4: 检查WebSocket配置 ===\n";
$websocketConfig = '../websocket/config.js';
if (file_exists($websocketConfig)) {
    echo "✅ WebSocket配置文件存在\n";
    $content = file_get_contents($websocketConfig);
    if (strpos($content, 'port') !== false) {
        echo "✅ WebSocket端口配置正常\n";
    }
} else {
    echo "⚠️  WebSocket配置文件不存在\n";
}

// 测试5: 检查小程序API配置
echo "\n=== 测试5: 检查小程序API配置 ===\n";
$miniProgramApi = '../weixin/miniprogram/config/api.js';
if (file_exists($miniProgramApi)) {
    echo "✅ 小程序API配置文件存在\n";
    $content = file_get_contents($miniProgramApi);
    if (strpos($content, 'scanCode') !== false) {
        echo "✅ 扫码API配置存在\n";
    } else {
        echo "⚠️  扫码API配置可能缺失\n";
    }
} else {
    echo "⚠️  小程序API配置文件不存在\n";
}

echo "\n=== 测试完成 ===\n";
echo "数据库字符集: {$config['charset']}\n";
echo "测试时间: " . date('Y-m-d H:i:s') . "\n";

/**
 * 从URL中提取核销码的辅助函数
 */
function extractVerificationCodeFromUrl($rawInput) {
    // 解析URL参数
    $urlParts = parse_url($rawInput);
    if (isset($urlParts['query'])) {
        parse_str($urlParts['query'], $params);
        
        // 尝试多种参数名
        $possibleKeys = ['verification', 'code', 'v', 'scene'];
        foreach ($possibleKeys as $key) {
            if (isset($params[$key]) && !empty($params[$key])) {
                return $params[$key];
            }
        }
    }
    
    // 如果没有找到参数，尝试直接从字符串中提取
    if (preg_match('/[A-Z0-9]{8,12}/', $rawInput, $matches)) {
        return $matches[0];
    }
    
    return null;
}