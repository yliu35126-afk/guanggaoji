<?php
/**
 * 数据库字符集一致性检查脚本
 * 检查所有表的字符集是否为utf8mb4_general_ci
 * 根据系统开发规范文档要求
 */

// 设置环境
define('APP_PATH', dirname(__DIR__) . '/application/');
define('ROOT_PATH', dirname(__DIR__) . '/');

// 引入ThinkPHP框架
require_once ROOT_PATH . 'thinkphp/start.php';

use think\Db;
use think\Config;

echo "=== 数据库字符集一致性检查 ===\n";
echo "时间: " . date('Y-m-d H:i:s') . "\n\n";

try {
    // 获取数据库配置
    $config = Config::get('database');
    echo "数据库配置:\n";
    echo "- 主机: {$config['hostname']}\n";
    echo "- 数据库: {$config['database']}\n";
    echo "- 字符集: {$config['charset']}\n";
    echo "- 表前缀: {$config['prefix']}\n\n";

    // 检查数据库默认字符集
    $dbCharset = Db::query("SELECT DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME 
                           FROM information_schema.SCHEMATA 
                           WHERE SCHEMA_NAME = ?", [$config['database']]);
    
    if ($dbCharset) {
        echo "数据库默认字符集:\n";
        echo "- 字符集: {$dbCharset[0]['DEFAULT_CHARACTER_SET_NAME']}\n";
        echo "- 排序规则: {$dbCharset[0]['DEFAULT_COLLATION_NAME']}\n\n";
    }

    // 获取所有表的字符集信息
    $tables = Db::query("SELECT TABLE_NAME, TABLE_COLLATION 
                        FROM information_schema.TABLES 
                        WHERE TABLE_SCHEMA = ? 
                        AND TABLE_TYPE = 'BASE TABLE'
                        ORDER BY TABLE_NAME", [$config['database']]);

    echo "表字符集检查结果:\n";
    echo str_repeat("-", 80) . "\n";
    printf("%-30s %-25s %-15s\n", "表名", "排序规则", "状态");
    echo str_repeat("-", 80) . "\n";

    $correctTables = 0;
    $incorrectTables = [];
    $targetCollation = 'utf8mb4_general_ci';

    foreach ($tables as $table) {
        $tableName = $table['TABLE_NAME'];
        $collation = $table['TABLE_COLLATION'];
        $status = ($collation === $targetCollation) ? "✓ 正确" : "✗ 需修复";
        
        printf("%-30s %-25s %-15s\n", $tableName, $collation, $status);
        
        if ($collation === $targetCollation) {
            $correctTables++;
        } else {
            $incorrectTables[] = [
                'name' => $tableName,
                'current' => $collation,
                'target' => $targetCollation
            ];
        }
    }

    echo str_repeat("-", 80) . "\n";
    echo "统计结果:\n";
    echo "- 总表数: " . count($tables) . "\n";
    echo "- 正确字符集: {$correctTables}\n";
    echo "- 需要修复: " . count($incorrectTables) . "\n\n";

    // 如果有需要修复的表，生成修复SQL
    if (!empty($incorrectTables)) {
        echo "需要修复的表:\n";
        $fixSql = [];
        
        foreach ($incorrectTables as $table) {
            echo "- {$table['name']}: {$table['current']} → {$table['target']}\n";
            $fixSql[] = "ALTER TABLE `{$table['name']}` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;";
        }
        
        echo "\n修复SQL语句:\n";
        echo str_repeat("-", 50) . "\n";
        foreach ($fixSql as $sql) {
            echo $sql . "\n";
        }
        echo str_repeat("-", 50) . "\n";
        
        // 保存修复SQL到文件
        $sqlFile = dirname(__FILE__) . '/fix_charset.sql';
        file_put_contents($sqlFile, implode("\n", $fixSql));
        echo "修复SQL已保存到: {$sqlFile}\n";
    }

    // 检查核心表的字段字符集
    echo "\n核心表字段字符集检查:\n";
    $coreTables = ['fa_user', 'fa_device', 'fa_order', 'fa_prize', 'fa_profit_record'];
    
    foreach ($coreTables as $tableName) {
        echo "\n{$tableName} 表字段:\n";
        
        $columns = Db::query("SELECT COLUMN_NAME, CHARACTER_SET_NAME, COLLATION_NAME 
                             FROM information_schema.COLUMNS 
                             WHERE TABLE_SCHEMA = ? 
                             AND TABLE_NAME = ? 
                             AND CHARACTER_SET_NAME IS NOT NULL
                             ORDER BY ORDINAL_POSITION", [$config['database'], $tableName]);
        
        if ($columns) {
            foreach ($columns as $column) {
                $status = ($column['COLLATION_NAME'] === $targetCollation) ? "✓" : "✗";
                echo "  {$status} {$column['COLUMN_NAME']}: {$column['CHARACTER_SET_NAME']}/{$column['COLLATION_NAME']}\n";
            }
        } else {
            echo "  该表不存在或无字符字段\n";
        }
    }

    echo "\n=== 检查完成 ===\n";
    
    if (empty($incorrectTables)) {
        echo "✓ 所有表字符集都正确配置为 utf8mb4_general_ci\n";
    } else {
        echo "✗ 发现 " . count($incorrectTables) . " 个表需要修复字符集\n";
        echo "请执行生成的修复SQL语句\n";
    }

} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo "文件: " . $e->getFile() . "\n";
    echo "行号: " . $e->getLine() . "\n";
}