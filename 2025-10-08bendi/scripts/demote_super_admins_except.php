<?php
// 将除 admin、testadmin 外的所有后台账号移除超级管理员身份（组ID=1）
// 使用：php scripts/demote_super_admins_except.php

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);
$configPath = $root . '/application/database.php';
if (!class_exists('think\\Env')) { class EnvStub { public static function get($n,$d=null){ return $d; } } class_alias('EnvStub','think\\Env'); }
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

// 获取 admin 与 testadmin 的 uid
$keepUsernames = ['admin','testadmin'];
$keepUids = [];
foreach ($keepUsernames as $uname) {
    $stmt = $mysqli->prepare("SELECT id FROM fa_admin WHERE username = ? LIMIT 1");
    $stmt->bind_param('s', $uname);
    $stmt->execute();
    $stmt->bind_result($uid);
    if ($stmt->fetch()) { $keepUids[] = (int)$uid; }
    $stmt->close();
}
if (empty($keepUids)) {
    fwrite(STDERR, "警告：未找到 admin/testadmin 账号，仍将移除其他账号的组1关联。\n");
}

// 统计将要删除的关联
$uidList = implode(',', array_map('intval', $keepUids));
$whereNotIn = $uidList ? ("uid NOT IN (".$uidList.")") : "1=1";
$sqlCount = "SELECT COUNT(*) AS c FROM fa_auth_group_access WHERE group_id=1 AND $whereNotIn";
$res = $mysqli->query($sqlCount);
$row = $res->fetch_assoc();
$toDelete = (int)$row['c'];
$res->close();
echo "准备移除组1关联记录：{$toDelete} 条\n";

// 执行删除：移除非 admin/testadmin 的组1关联
$sqlDel = "DELETE FROM fa_auth_group_access WHERE group_id=1 AND $whereNotIn";
$mysqli->query($sqlDel);
echo "已移除：" . $mysqli->affected_rows . " 条\n";

// 安全加固：若存在除ID=1外规则为 '*' 的组，展开为全部规则ID，避免误判超级管理员
$rules = [];
$res2 = $mysqli->query("SELECT id FROM fa_auth_rule WHERE status='normal'");
while ($r = $res2->fetch_assoc()) { $rules[] = (int)$r['id']; }
$res2->close();
$allIds = implode(',', $rules);
$res3 = $mysqli->query("SELECT id,name,rules FROM fa_auth_group WHERE id<>1 AND rules='*'");
while ($g = $res3->fetch_assoc()) {
    $stmt = $mysqli->prepare("UPDATE fa_auth_group SET rules=?, status='normal' WHERE id=?");
    $stmt->bind_param('si', $allIds, $g['id']);
    $stmt->execute();
    $stmt->close();
    echo sprintf("[加固] 组：%s(ID=%d) 已将规则从'*'展开为%d项\n", $g['name'], $g['id'], count($rules));
}
echo "处理完成。\n";
$mysqli->close();
exit(0);
?>