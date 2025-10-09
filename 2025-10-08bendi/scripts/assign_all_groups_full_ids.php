<?php
// 强制为所有分组写入完整权限ID列表（覆盖现有rules）
// 使用：php scripts/assign_all_groups_full_ids.php

$root = dirname(__DIR__);
$configPath = $root . '/application/database.php';
if (!class_exists('think\\Env')) {
    class EnvStub { public static function get($name, $default = null) { return $default; } }
    class_alias('EnvStub', 'think\\Env');
}
if (!file_exists($configPath)) { fwrite(STDERR, "找不到数据库配置：{$configPath}\n"); exit(1); }
$dbConfig = include $configPath;
if (!isset($dbConfig['hostname'])) { $dbConfig = $dbConfig['connections']['mysql'] ?? $dbConfig; }

$mysqli = new mysqli(
    $dbConfig['hostname'],
    $dbConfig['username'],
    $dbConfig['password'],
    $dbConfig['database'],
    isset($dbConfig['hostport']) ? (int)$dbConfig['hostport'] : 3306
);
if ($mysqli->connect_errno) { fwrite(STDERR, "数据库连接失败：{$mysqli->connect_error}\n"); exit(1); }
$mysqli->set_charset($dbConfig['charset'] ?? 'utf8mb4');

// 读取所有正常规则ID
$rules = [];
$res = $mysqli->query("SELECT id FROM fa_auth_rule WHERE status='normal'");
while ($row = $res->fetch_assoc()) { $rules[] = (int)$row['id']; }
if (empty($rules)) { fwrite(STDERR, "未读取到任何权限规则\n"); exit(2); }
$allIdsList = implode(',', $rules);

// 覆盖写入到所有分组
$res2 = $mysqli->query("SELECT id,name FROM fa_auth_group");
$total = 0; $updated = 0;
while ($g = $res2->fetch_assoc()) {
    $total++;
    $stmt = $mysqli->prepare("UPDATE fa_auth_group SET rules = ?, status = 'normal' WHERE id = ?");
    $stmt->bind_param('si', $allIdsList, $g['id']);
    $stmt->execute();
    $updated += ($stmt->affected_rows >= 0) ? 1 : 0;
    $stmt->close();
    echo sprintf("[写入] 组：%s(ID=%d) 设为全部规则（%d项）\n", $g['name'], $g['id'], count($rules));
}

echo sprintf("完成：%d/%d 分组已写入完整权限。\n", $updated, $total);
$mysqli->close();
exit(0);
?>