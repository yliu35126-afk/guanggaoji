<?php
// 危险操作：删除当前配置数据库中的所有表，用于导入线上完整数据前清库
// 用法：php public/tools/drop_all_tables.php

require dirname(__DIR__) . '/../thinkphp/base.php';
$dbConfigFile = dirname(__DIR__) . '/../application/database.php';
if (!file_exists($dbConfigFile)) { echo "[ERROR] database.php not found: {$dbConfigFile}\n"; exit(1);} 
$dbConfig = include $dbConfigFile;
\think\Db::setConfig($dbConfig);

try {
    $dbName = $dbConfig['database'] ?? '';
    echo "[WARN] 将清空数据库：{$dbName} 的所有表\n";
    // 读取表列表
    $tables = \think\Db::query("SHOW TABLES");
    if (!$tables || count($tables) === 0) { echo "[INFO] 无表，无需清理。\n"; exit(0);} 
    // 识别列名（不同 MySQL 版本返回列名不同）
    $firstRow = $tables[0];
    $col = array_keys($firstRow)[0];
    // 关闭外键约束
    \think\Db::execute('SET FOREIGN_KEY_CHECKS=0');
    $count = 0;
    foreach ($tables as $row) {
        $t = $row[$col];
        \think\Db::execute("DROP TABLE IF EXISTS `{$t}`");
        $count++;
        echo "[DROP] {$t}\n";
    }
    // 恢复外键约束
    \think\Db::execute('SET FOREIGN_KEY_CHECKS=1');
    echo "[OK] 已删除表数量：{$count}\n";
    exit(0);
} catch (\Throwable $e) {
    echo "[ERROR] 清库失败: " . $e->getMessage() . "\n";
    exit(1);
}