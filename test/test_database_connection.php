<?php
/**
 * 数据库连接测试脚本
 * 测试数据库连接是否正常
 */

// 设置应用目录
define('APP_PATH', __DIR__ . '/../application/');

// 加载框架引导文件
require __DIR__ . '/../thinkphp/base.php';

echo "=== 数据库连接测试 ===\n\n";

try {
    // 获取数据库配置
    $config = include APP_PATH . 'database.php';
    
    echo "数据库配置信息：\n";
    echo "类型: {$config['type']}\n";
    echo "主机: {$config['hostname']}\n";
    echo "数据库: {$config['database']}\n";
    echo "用户名: {$config['username']}\n";
    echo "端口: " . ($config['hostport'] ?: '默认') . "\n";
    echo "字符集: {$config['charset']}\n";
    echo "表前缀: {$config['prefix']}\n\n";
    
    // 测试数据库连接
    echo "正在测试数据库连接...\n";
    
    $pdo = new PDO(
        "mysql:host={$config['hostname']};dbname={$config['database']};charset={$config['charset']}",
        $config['username'],
        $config['password'],
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]
    );
    
    echo "✓ 数据库连接成功！\n\n";
    
    // 测试表是否存在
    echo "检查核心表是否存在：\n";
    $tables = ['fa_user', 'fa_device', 'fa_order', 'fa_prize', 'fa_profit_record'];
    
    foreach ($tables as $table) {
        $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        $exists = $stmt->fetch();
        
        if ($exists) {
            echo "✓ 表 $table 存在\n";
            
            // 检查表的字符集
            $stmt = $pdo->prepare("SELECT TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?");
            $stmt->execute([$config['database'], $table]);
            $collation = $stmt->fetchColumn();
            
            if ($collation) {
                echo "  字符集: $collation\n";
                if (strpos($collation, 'utf8') === false) {
                    echo "  ⚠ 警告: 字符集不是UTF8\n";
                }
            }
        } else {
            echo "✗ 表 $table 不存在\n";
        }
    }
    
    echo "\n";
    
    // 测试简单查询
    echo "测试简单查询：\n";
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_user");
        $result = $stmt->fetch();
        echo "✓ 用户表查询成功，记录数: {$result['count']}\n";
    } catch (Exception $e) {
        echo "✗ 用户表查询失败: " . $e->getMessage() . "\n";
    }
    
    try {
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_device");
        $result = $stmt->fetch();
        echo "✓ 设备表查询成功，记录数: {$result['count']}\n";
    } catch (Exception $e) {
        echo "✗ 设备表查询失败: " . $e->getMessage() . "\n";
    }
    
} catch (PDOException $e) {
    echo "✗ 数据库连接失败: " . $e->getMessage() . "\n";
    echo "\n可能的原因：\n";
    echo "1. MySQL服务未启动\n";
    echo "2. 数据库配置错误\n";
    echo "3. 数据库不存在\n";
    echo "4. 用户名密码错误\n";
    echo "5. 端口配置错误\n";
} catch (Exception $e) {
    echo "✗ 其他错误: " . $e->getMessage() . "\n";
}

echo "\n=== 测试完成 ===\n";
?>