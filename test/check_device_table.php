<?php
/**
 * 查看fa_device表结构
 */

// 设置错误报告
error_reporting(E_ALL);
ini_set('display_errors', 1);

// 设置字符集
header('Content-Type: text/html; charset=utf-8');

echo "<h1>查看fa_device表结构</h1>\n";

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

// 查看表结构
echo "<h2>fa_device表结构</h2>\n";
try {
    $stmt = $pdo->query("DESCRIBE fa_device");
    $columns = $stmt->fetchAll();
    
    echo "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse: collapse;'>\n";
    echo "<tr style='background-color: #f0f0f0;'>\n";
    echo "<th>字段名</th><th>类型</th><th>是否为空</th><th>键</th><th>默认值</th><th>额外</th>\n";
    echo "</tr>\n";
    
    foreach ($columns as $column) {
        echo "<tr>\n";
        echo "<td>{$column['Field']}</td>\n";
        echo "<td>{$column['Type']}</td>\n";
        echo "<td>{$column['Null']}</td>\n";
        echo "<td>{$column['Key']}</td>\n";
        echo "<td>{$column['Default']}</td>\n";
        echo "<td>{$column['Extra']}</td>\n";
        echo "</tr>\n";
    }
    echo "</table>\n";
    
} catch (PDOException $e) {
    echo "<p style='color: red;'>❌ 查询表结构失败: " . $e->getMessage() . "</p>\n";
}

// 查看表数据示例
echo "<h2>fa_device表数据示例（前5条）</h2>\n";
try {
    $stmt = $pdo->query("SELECT * FROM fa_device LIMIT 5");
    $rows = $stmt->fetchAll();
    
    if (empty($rows)) {
        echo "<p>表中没有数据</p>\n";
    } else {
        echo "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse: collapse;'>\n";
        echo "<tr style='background-color: #f0f0f0;'>\n";
        
        // 表头
        foreach (array_keys($rows[0]) as $column) {
            echo "<th>$column</th>\n";
        }
        echo "</tr>\n";
        
        // 数据行
        foreach ($rows as $row) {
            echo "<tr>\n";
            foreach ($row as $value) {
                $displayValue = $value === null ? 'NULL' : htmlspecialchars($value);
                echo "<td>$displayValue</td>\n";
            }
            echo "</tr>\n";
        }
        echo "</table>\n";
    }
    
} catch (PDOException $e) {
    echo "<p style='color: red;'>❌ 查询表数据失败: " . $e->getMessage() . "</p>\n";
}

// 查看其他相关表
$tables = ['fa_user', 'fa_order', 'fa_prize'];
foreach ($tables as $table) {
    echo "<h2>{$table}表结构</h2>\n";
    try {
        $stmt = $pdo->query("DESCRIBE $table");
        $columns = $stmt->fetchAll();
        
        echo "<p><strong>字段列表:</strong> ";
        $fieldNames = array_column($columns, 'Field');
        echo implode(', ', $fieldNames);
        echo "</p>\n";
        
        // 查看数据量
        $stmt = $pdo->query("SELECT COUNT(*) as count FROM $table");
        $count = $stmt->fetch()['count'];
        echo "<p><strong>数据量:</strong> $count 条</p>\n";
        
    } catch (PDOException $e) {
        echo "<p style='color: red;'>❌ 查询{$table}表失败: " . $e->getMessage() . "</p>\n";
    }
}

echo "<p><em>查询完成时间: " . date('Y-m-d H:i:s') . "</em></p>\n";
?>