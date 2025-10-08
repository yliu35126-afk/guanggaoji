<?php
// 直接使用与 restore_menu_direct.php 一致的凭据检查菜单规则表
// 运行：php scripts/inspect_menu_rules_direct.php

$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

function out($msg){ echo $msg . "\n"; }

try {
    $mysqli = new mysqli($host, $username, $password, $database, $port);
    if ($mysqli->connect_error) {
        die("数据库连接失败: " . $mysqli->connect_error);
    }
    $mysqli->set_charset('utf8mb4');
    out("数据库连接成功: {$database}");

    $total = $mysqli->query("SELECT COUNT(*) AS c FROM fa_auth_rule")->fetch_assoc()['c'] ?? 0;
    $menus = $mysqli->query("SELECT COUNT(*) AS c FROM fa_auth_rule WHERE ismenu=1")->fetch_assoc()['c'] ?? 0;
    $normalMenus = $mysqli->query("SELECT COUNT(*) AS c FROM fa_auth_rule WHERE ismenu=1 AND status='normal'")->fetch_assoc()['c'] ?? 0;
    out("规则总数: {$total}");
    out("菜单(ismenu=1)数量: {$menus}");
    out("正常状态菜单数量: {$normalMenus}");

    out("顶级菜单(前10):");
    $res = $mysqli->query("SELECT id,name,title,status FROM fa_auth_rule WHERE pid=0 AND ismenu=1 ORDER BY id ASC LIMIT 10");
    while ($row = $res->fetch_assoc()) {
        out("- ID={$row['id']}, name={$row['name']}, title={$row['title']}, status={$row['status']}");
    }

    out("子菜单(前10):");
    $res2 = $mysqli->query("SELECT id,pid,name,title,status FROM fa_auth_rule WHERE pid>0 AND ismenu=1 ORDER BY id ASC LIMIT 10");
    while ($row = $res2->fetch_assoc()) {
        out("- ID={$row['id']}, pid={$row['pid']}, name={$row['name']}, title={$row['title']}, status={$row['status']}");
    }

    // 授权规则计数
    $grp = $mysqli->query("SELECT rules FROM fa_auth_group WHERE id=1")->fetch_assoc();
    $ruleCount = 0;
    if ($grp && !empty($grp['rules'])) {
        $ruleCount = count(array_filter(explode(',', $grp['rules'])));
    }
    out("超级管理员授权规则数: {$ruleCount}");

    out("✅ 检查完成");
    $mysqli->close();
} catch (Exception $e) {
    out('执行失败：' . $e->getMessage());
}