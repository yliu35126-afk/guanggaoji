<?php
// 仅补齐“附件管理(图片)”的权限点，不更改侧栏、不更改用户组
// 运行：php scripts/add_attachment_actions.php

function println($msg){ echo $msg . PHP_EOL; }

// 使用直连数据库的方式，避免 CLI 环境下配置差异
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

    $menuName = 'general/attachment'; // 左侧导航中的“附件管理/图片”对应的控制器

    // 找到顶级菜单/父节点
    $stmt = $db->prepare("SELECT id FROM fa_auth_rule WHERE name=? LIMIT 1");
    $stmt->bind_param('s', $menuName);
    $stmt->execute();
    $stmt->bind_result($pid);
    $pid = 0;
    if (!$stmt->fetch()) {
        println('未找到菜单节点 general/attachment，未做任何修改');
        $stmt->close();
        $db->close();
        exit(0);
    }
    $stmt->close();

    // 根据左侧实际功能补齐常见动作
    $actions = [
        'index'      => '查看',
        'add'        => '添加',
        'edit'       => '编辑',
        'del'        => '删除',
        'multi'      => '批量操作',
        'upload'     => '上传文件',
        'select'     => '选择文件',
        'recyclebin' => '回收站',
        'restore'    => '还原',
        'destroy'    => '真实删除'
    ];

    $created = 0; $existed = 0; $errors = 0;
    foreach ($actions as $act => $title) {
        $nodeName = $menuName . '/' . $act;

        // 检查是否存在
        $stmt = $db->prepare("SELECT COUNT(*) FROM fa_auth_rule WHERE name=?");
        $stmt->bind_param('s', $nodeName);
        $stmt->execute();
        $stmt->bind_result($cnt);
        $stmt->fetch();
        $stmt->close();

        if ((int)$cnt > 0) { $existed++; continue; }

        // 插入缺失的权限点
        $now = time();
        $stmt = $db->prepare("INSERT INTO fa_auth_rule (type,pid,name,title,icon,url,condition,remark,ismenu,menutype,extend,py,pinyin,createtime,updatetime,weigh,status) VALUES ('file', ?, ?, ?, 'fa-circle-o', '', '', '', 0, 'addtabs', '', '', '', ?, ?, 0, 'normal')");
        $stmt->bind_param('issiii', $pid, $nodeName, $title, $now, $now);
        if ($stmt->execute()) {
            $created++;
        } else {
            $errors++;
            println('插入失败: ' . $nodeName . ' => ' . $stmt->error);
        }
        $stmt->close();
    }

    println("✅ 完成：新增权限点 {$created} 个，已存在 {$existed} 个，失败 {$errors} 个");
    println('注意：本脚本只做权限点补齐，不触碰左侧导航、不修改任何角色组规则');

    $db->close();
} catch (Throwable $e) {
    println('执行异常：' . $e->getMessage());
}

?>