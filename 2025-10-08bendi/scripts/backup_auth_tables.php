<?php
// 备份权限相关表（fa_auth_rule, fa_auth_group）到 fix_history 目录
// 用法：php scripts/backup_auth_tables.php

$root = dirname(__DIR__);
$configPath = $root . '/application/database.php';

// 兼容脚本环境下未加载 ThinkPHP 的情况
if (!class_exists('think\\Env')) {
    class EnvStub { public static function get($name, $default = null) { return $default; } }
    class_alias('EnvStub', 'think\\Env');
}

if (!file_exists($configPath)) {
    fwrite(STDERR, "找不到数据库配置：{$configPath}\n");
    exit(1);
}
$dbConfig = include $configPath;
if (!isset($dbConfig['hostname'])) {
    $dbConfig = $dbConfig['connections']['mysql'] ?? $dbConfig;
}

$mysqli = new mysqli(
    $dbConfig['hostname'],
    $dbConfig['username'],
    $dbConfig['password'],
    $dbConfig['database'],
    isset($dbConfig['hostport']) ? (int)$dbConfig['hostport'] : 3306
);
if ($mysqli->connect_errno) {
    fwrite(STDERR, "数据库连接失败：{$mysqli->connect_error}\n");
    exit(1);
}
$mysqli->set_charset('utf8mb4');

function fetchAllAssoc($mysqli, $sql) {
    $res = $mysqli->query($sql);
    $rows = [];
    if ($res) {
        while ($row = $res->fetch_assoc()) { $rows[] = $row; }
        $res->free();
    }
    return $rows;
}

$rules = fetchAllAssoc($mysqli, "SELECT * FROM fa_auth_rule ORDER BY id ASC");
$groups = fetchAllAssoc($mysqli, "SELECT * FROM fa_auth_group ORDER BY id ASC");

$backup = [
    'timestamp' => date('Y-m-d H:i:s'),
    'database' => $dbConfig['database'],
    'rule_count' => count($rules),
    'group_count' => count($groups),
    'auth_rule' => $rules,
    'auth_group' => $groups,
];

$fixDir = $root . '/fix_history';
if (!is_dir($fixDir)) { mkdir($fixDir, 0777, true); }
$outfile = $fixDir . '/auth_backup_' . date('Ymd_His') . '.json';
file_put_contents($outfile, json_encode($backup, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));

echo "备份完成：{$outfile}\n";
$mysqli->close();
exit(0);
?>