<?php
/**
 * 调试设备分润奖品API问题
 * 分析为什么会出现"该分润配置不属于此设备"的错误
 */

// 设置错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 设置字符集
header('Content-Type: text/html; charset=utf-8');

echo "<h1>调试设备分润奖品API问题</h1>\n";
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
$deviceQuery = "SELECT device_id, merchant, profit_config_ids FROM fa_device WHERE is_debug = 0 LIMIT 3";
$devices = $pdo->query($deviceQuery)->fetchAll();

echo "<h2>设备与分润配置关系分析</h2>\n";

foreach ($devices as $device) {
    echo "<h3>设备: {$device['device_id']} ({$device['merchant']})</h3>\n";
    
    $profitConfigIds = $device['profit_config_ids'];
    echo "<p><strong>分润配置IDs:</strong> " . ($profitConfigIds ?: '无') . "</p>\n";
    
    if (!empty($profitConfigIds)) {
        $configIds = json_decode($profitConfigIds, true);
        if (is_array($configIds)) {
            echo "<p><strong>解析后的配置IDs:</strong> " . implode(', ', $configIds) . "</p>\n";
            
            // 查询这些配置是否存在
            $placeholders = str_repeat('?,', count($configIds) - 1) . '?';
            $configQuery = "SELECT id, config_name, lottery_amount, status FROM fa_profit_config WHERE id IN ($placeholders)";
            $stmt = $pdo->prepare($configQuery);
            $stmt->execute($configIds);
            $configs = $stmt->fetchAll();
            
            if (!empty($configs)) {
                echo "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse: collapse;'>\n";
                echo "<tr style='background-color: #f0f0f0;'>\n";
                echo "<th>配置ID</th><th>配置名称</th><th>抽奖金额</th><th>状态</th>\n";
                echo "</tr>\n";
                
                foreach ($configs as $config) {
                    $statusColor = $config['status'] == 1 ? 'green' : 'red';
                    $statusText = $config['status'] == 1 ? '启用' : '禁用';
                    echo "<tr>\n";
                    echo "<td>{$config['id']}</td>\n";
                    echo "<td>{$config['config_name']}</td>\n";
                    echo "<td>{$config['lottery_amount']}</td>\n";
                    echo "<td style='color: $statusColor;'>$statusText</td>\n";
                    echo "</tr>\n";
                }
                echo "</table>\n";
                
                // 测试API调用
                echo "<h4>API测试</h4>\n";
                $testConfigId = $configs[0]['id'];
                echo "<p>测试配置ID: $testConfigId</p>\n";
                
                // 模拟API调用逻辑
                $profitConfigIdsFromDb = json_decode($device['profit_config_ids'], true);
                $profitConfigIdsInt = is_array($profitConfigIdsFromDb) ? array_map('intval', $profitConfigIdsFromDb) : [];
                
                echo "<p><strong>数据库中的配置IDs:</strong> " . json_encode($profitConfigIdsFromDb) . "</p>\n";
                echo "<p><strong>转换为整数后:</strong> " . json_encode($profitConfigIdsInt) . "</p>\n";
                echo "<p><strong>测试配置ID:</strong> " . intval($testConfigId) . "</p>\n";
                
                if (in_array(intval($testConfigId), $profitConfigIdsInt)) {
                    echo "<p style='color: green;'>✅ 配置验证通过</p>\n";
                } else {
                    echo "<p style='color: red;'>❌ 配置验证失败 - 该分润配置不属于此设备</p>\n";
                }
                
            } else {
                echo "<p style='color: red;'>❌ 没有找到对应的分润配置</p>\n";
            }
        } else {
            echo "<p style='color: red;'>❌ 分润配置IDs格式错误</p>\n";
        }
    } else {
        echo "<p style='color: orange;'>⚠️ 该设备未配置分润配置</p>\n";
    }
    
    echo "<hr>\n";
}

// 检查分润配置表
echo "<h2>分润配置表分析</h2>\n";
$configQuery = "SELECT id, config_name, lottery_amount, status FROM fa_profit_config ORDER BY id";
$configs = $pdo->query($configQuery)->fetchAll();

echo "<p>总共有 " . count($configs) . " 个分润配置</p>\n";

if (!empty($configs)) {
    echo "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse: collapse; width: 100%;'>\n";
    echo "<tr style='background-color: #f0f0f0;'>\n";
    echo "<th>ID</th><th>配置名称</th><th>抽奖金额</th><th>状态</th>\n";
    echo "</tr>\n";
    
    foreach ($configs as $config) {
        $statusColor = $config['status'] == 1 ? 'green' : 'red';
        $statusText = $config['status'] == 1 ? '启用' : '禁用';
        echo "<tr>\n";
        echo "<td>{$config['id']}</td>\n";
        echo "<td>{$config['config_name']}</td>\n";
        echo "<td>{$config['lottery_amount']}</td>\n";
        echo "<td style='color: $statusColor;'>$statusText</td>\n";
        echo "</tr>\n";
    }
    echo "</table>\n";
}

// 问题分析和建议
echo "<h2>问题分析与修复建议</h2>\n";
echo "<div style='background-color: #f8f9fa; padding: 15px; border-left: 4px solid #007bff;'>\n";
echo "<h3>可能的问题原因：</h3>\n";
echo "<ol>\n";
echo "<li><strong>设备未绑定分润配置：</strong> 设备的 profit_config_ids 字段为空或null</li>\n";
echo "<li><strong>配置ID不匹配：</strong> 请求的 config_id 不在设备绑定的配置列表中</li>\n";
echo "<li><strong>配置已禁用：</strong> 分润配置的 status 字段为 0</li>\n";
echo "<li><strong>数据类型问题：</strong> 整数与字符串比较问题</li>\n";
echo "</ol>\n";

echo "<h3>修复建议：</h3>\n";
echo "<ol>\n";
echo "<li><strong>为设备绑定默认配置：</strong> 确保每个设备都有至少一个可用的分润配置</li>\n";
echo "<li><strong>改进错误提示：</strong> 提供更详细的错误信息，帮助调试</li>\n";
echo "<li><strong>添加自动配置：</strong> 当设备没有配置时，自动分配默认配置</li>\n";
echo "<li><strong>数据验证：</strong> 确保数据类型一致性</li>\n";
echo "</ol>\n";
echo "</div>\n";

echo "<p><em>调试完成时间: " . date('Y-m-d H:i:s') . "</em></p>\n";
?>