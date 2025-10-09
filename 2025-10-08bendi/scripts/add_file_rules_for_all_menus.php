<?php
// 为所有菜单(type='menu')节点（不限层级）补齐基础按钮权限点：index/add/edit/del/multi
// 不修改任何菜单结构；仅插入缺失的 file 类型节点
// 运行：php scripts/add_file_rules_for_all_menus.php

function println($msg){ echo $msg . PHP_EOL; }

$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

try {
    $db = new mysqli($host, $username, $password, $database, $port);
    if ($db->connect_error) { die('数据库连接失败: ' . $db->connect_error); }
    $db->set_charset('utf8mb4');

    $map = [
        ['suffix' => 'index', 'title' => '查看', 'icon' => 'fa fa-eye',  'weigh' => 100],
        ['suffix' => 'add',   'title' => '添加', 'icon' => 'fa fa-plus', 'weigh' => 99],
        ['suffix' => 'edit',  'title' => '编辑', 'icon' => 'fa fa-pencil','weigh' => 98],
        ['suffix' => 'del',   'title' => '删除', 'icon' => 'fa fa-trash', 'weigh' => 97],
        ['suffix' => 'multi', 'title' => '批量操作', 'icon' => 'fa fa-tasks', 'weigh' => 96],
    ];

    // 找出所有菜单节点（不限层级）
    $menus = [];
    $rs = $db->query("SELECT id,name FROM fa_auth_rule WHERE type='menu' AND name<>'' ORDER BY id ASC");
    while ($row = $rs->fetch_assoc()) { $menus[] = $row; }
    $rs->free();

    $totalCreated = 0; $skipCount = 0;
    foreach ($menus as $mrow) {
        $pid = (int)$mrow['id'];
        $base = $mrow['name'];
        foreach ($map as $m) {
            $nodeName = $base . '/' . $m['suffix'];
            $check = $db->prepare("SELECT id FROM fa_auth_rule WHERE name=? LIMIT 1");
            $check->bind_param('s', $nodeName);
            $check->execute();
            $check->store_result();
            if ($check->num_rows > 0) { $skipCount++; $check->close(); continue; }
            $check->close();

            $stmt = $db->prepare("INSERT INTO fa_auth_rule (type,pid,name,title,icon,url,condition,remark,ismenu,menutype,extend,py,pinyin,createtime,updatetime,weigh,status) VALUES ('file', ?, ?, ?, ?, '', '', '', 0, 'addtabs', '', '', '', ?, ?, ?, 'normal')");
            $now = time();
            $weigh = (int)$m['weigh'];
            $stmt->bind_param('isssiiii', $pid, $nodeName, $m['title'], $m['icon'], $now, $now, $weigh);
            if ($stmt->execute()) { $totalCreated++; } else { println('插入失败: ' . $nodeName . ' -> ' . $stmt->error); }
            $stmt->close();
        }
    }

    println('✅ 完成：本次新增 file 权限点 ' . $totalCreated . ' 条；跳过已存在 ' . $skipCount . ' 条');
    println('说明：未触碰左侧导航(type=\'menu\')，已为所有菜单分支补齐按钮权限点。');

    $db->close();
} catch (Throwable $e) {
    println('执行异常：' . $e->getMessage());
}

?>