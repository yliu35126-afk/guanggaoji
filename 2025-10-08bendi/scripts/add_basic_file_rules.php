<?php
// 为所有顶级菜单(type='menu' 且 pid=0)补齐基础按钮权限点：index/add/edit/del
// 不修改任何菜单结构；仅插入缺失的 file 类型节点
// 运行：php scripts/add_basic_file_rules.php

function println($msg){ echo $msg . PHP_EOL; }

$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

try {
    $db = new mysqli($host, $username, $password, $database, $port);
    if ($db->connect_error) {
        die('数据库连接失败: ' . $db->connect_error);
    }
    $db->set_charset('utf8mb4');

    $map = [
        ['suffix' => 'index', 'title' => '查看', 'icon' => 'fa fa-eye',  'weigh' => 100],
        ['suffix' => 'add',   'title' => '添加', 'icon' => 'fa fa-plus', 'weigh' => 99],
        ['suffix' => 'edit',  'title' => '编辑', 'icon' => 'fa fa-pencil','weigh' => 98],
        ['suffix' => 'del',   'title' => '删除', 'icon' => 'fa fa-trash', 'weigh' => 97],
    ];

    $totalCreated = 0;
    foreach ($map as $m) {
        $sql = "INSERT INTO fa_auth_rule (pid, type, name, title, icon, weigh, status)
                SELECT m.id, 'file', CONCAT(m.name, '/".$m['suffix']."'), '".$m['title']."', '".$m['icon']."', " . (int)$m['weigh'] . ", 'normal'
                FROM fa_auth_rule m
                LEFT JOIN fa_auth_rule f ON f.name = CONCAT(m.name, '/".$m['suffix']."')
                WHERE m.pid=0 AND m.type='menu' AND m.name<>'' AND f.id IS NULL";
        if (!$db->query($sql)) {
            println('执行失败: ' . $db->error);
            continue;
        }
        $affected = $db->affected_rows; // 插入的行数
        $totalCreated += max(0, $affected);
        println('补齐 ' . $m['suffix'] . ' -> 新增 ' . max(0, $affected) . ' 条');
    }

    // 恢复超级管理员的全部权限（不影响菜单）
    $db->query("UPDATE fa_auth_group SET rules='*' WHERE id=1");

    println('✅ 全部完成：本次新增 file 权限点共计 ' . $totalCreated . ' 条');
    println('提示：未触碰左侧导航(type=\'menu\')，仅补齐按钮权限点。');

    $db->close();
} catch (Throwable $e) {
    println('执行异常：' . $e->getMessage());
}

?>