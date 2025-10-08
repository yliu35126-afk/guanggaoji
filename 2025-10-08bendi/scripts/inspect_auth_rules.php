<?php
// 诊断脚本：打印 fa_auth_rule 中 ismenu=1 的节点，以及组1权限与管理员组映射
// 运行：php scripts/inspect_auth_rules.php

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;

function out($label, $data) {
    echo $label . ": " . (is_string($data) ? $data : json_encode($data, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES)) . "\n";
}

// 数据库名称
$dbName = config('database.database');
out('database', $dbName);

// 读取 ismenu=1 的菜单节点（只看正常状态）
$menus = Db::table('fa_auth_rule')
    ->where(['ismenu' => 1, 'status' => 'normal'])
    ->order('weigh desc, id asc')
    ->field('id,pid,name,title,ismenu,status,weigh')
    ->select();
out('menu_count', count($menus));
out('menus', $menus);

// 检查关键菜单是否存在
$need = ['general/config','general/profile','general/attachment','auth/admin','user/user','prize'];
$exists = [];
foreach ($need as $n) {
    $exists[$n] = Db::table('fa_auth_rule')->where(['name' => $n])->count();
}
out('exists_required', $exists);

// 组1权限
$group1 = Db::table('fa_auth_group')->where('id', 1)->field('id,name,rules,status')->find();
out('group1', $group1);

// 管理员(假定ID=1)组映射
$adminAccess = Db::table('fa_auth_group_access')->where('uid', 1)->field('uid,group_id')->select();
out('admin_id_1_groups', $adminAccess);

// 当前是否有禁用菜单
$disabled = Db::table('fa_auth_rule')->where(['ismenu' => 1])->where('status', '<>', 'normal')->field('id,name,title,status')->select();
out('disabled_menu_items', $disabled);

// 提示
echo "\nHint: 若 menu_count=0 或 required 项为0，说明节点未插入或被禁用。" . "\n";

?>