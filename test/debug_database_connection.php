<?php
// 数据库连接调试脚本
define('APP_PATH', __DIR__ . '/../application/');
define('ROOT_PATH', __DIR__ . '/../');

// 加载ThinkPHP框架
require_once ROOT_PATH . 'thinkphp/start.php';

use think\Db;
use think\Config;

echo "=== 数据库连接调试 ===\n";

try {
    // 1. 检查数据库配置
    echo "1. 检查数据库配置:\n";
    $dbConfig = Config::get('database');
    echo "   主机: " . $dbConfig['hostname'] . "\n";
    echo "   数据库: " . $dbConfig['database'] . "\n";
    echo "   用户名: " . $dbConfig['username'] . "\n";
    echo "   端口: " . $dbConfig['hostport'] . "\n";
    echo "   字符集: " . $dbConfig['charset'] . "\n";
    
    // 2. 测试数据库连接
    echo "\n2. 测试数据库连接:\n";
    $result = Db::query('SELECT 1 as test');
    if ($result) {
        echo "   ✓ 数据库连接成功\n";
    }
    
    // 3. 检查核心表是否存在
    echo "\n3. 检查核心表:\n";
    $tables = ['fa_user', 'fa_device', 'fa_order', 'fa_prize'];
    foreach ($tables as $table) {
        try {
            $count = Db::table($table)->count();
            echo "   ✓ {$table}: {$count} 条记录\n";
        } catch (Exception $e) {
            echo "   ✗ {$table}: " . $e->getMessage() . "\n";
        }
    }
    
    // 4. 测试简单查询
    echo "\n4. 测试查询操作:\n";
    try {
        $users = Db::table('fa_user')->limit(1)->select();
        echo "   ✓ 用户表查询成功\n";
    } catch (Exception $e) {
        echo "   ✗ 用户表查询失败: " . $e->getMessage() . "\n";
    }
    
} catch (Exception $e) {
    echo "数据库连接失败: " . $e->getMessage() . "\n";
    echo "错误文件: " . $e->getFile() . "\n";
    echo "错误行号: " . $e->getLine() . "\n";
}

echo "\n=== 调试完成 ===\n";