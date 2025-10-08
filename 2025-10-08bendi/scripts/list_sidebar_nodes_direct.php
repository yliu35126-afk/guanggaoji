<?php
// 直接输出与后台左侧菜单相关的全部权限节点（ismenu=1），以树形打印
// 运行：php scripts/list_sidebar_nodes_direct.php

$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

function out($msg){ echo $msg . "\n"; }

try {
    $db = new mysqli($host, $username, $password, $database, $port);
    if ($db->connect_error) {
        die('数据库连接失败: ' . $db->connect_error);
    }
    $db->set_charset('utf8mb4');

    // 拉取全部 ismenu=1 的节点
    $rs = $db->query("SELECT id,pid,name,title,url,status,weigh FROM fa_auth_rule WHERE ismenu=1 ORDER BY pid ASC, weigh DESC, id ASC");
    $list = [];
    while ($row = $rs->fetch_assoc()) { $list[] = $row; }
    $total = count($list);
    out("📊 菜单权限节点总数: {$total}");
    out(str_repeat('=', 60));

    // 构建 pid -> children
    $byPid = [];
    foreach ($list as $r) { $byPid[$r['pid']][] = $r; }

    $tops = isset($byPid[0]) ? $byPid[0] : [];
    foreach ($tops as $top) {
        $url = trim($top['url']) !== '' ? $top['url'] : ('/admin/' . $top['name']);
        out(sprintf("├─ [%d] %s (%s) | url=%s | status=%s", $top['id'], $top['title'], $top['name'], $url, $top['status']));
        $subs = isset($byPid[$top['id']]) ? $byPid[$top['id']] : [];
        foreach ($subs as $sub) {
            $surl = trim($sub['url']) !== '' ? $sub['url'] : ('/admin/' . $sub['name']);
            out(sprintf("│   ├─ [%d] %s (%s) | url=%s | status=%s", $sub['id'], $sub['title'], $sub['name'], $surl, $sub['status']));
        }
    }

    out(str_repeat('=', 60));
    out('✅ 输出完成');

    $db->close();
} catch (Exception $e) {
    out('执行失败：' . $e->getMessage());
}