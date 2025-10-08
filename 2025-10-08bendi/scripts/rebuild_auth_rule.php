<?php
// 一键重建后台权限节点（兼容缺失 menu:refresh / addon:refresh 的环境）
// 用法：php scripts/rebuild_auth_rule.php

chdir(dirname(__DIR__));
require './thinkphp/base.php';

use think\Db;

// 清空旧节点
Db::execute("DELETE FROM fa_auth_rule WHERE id > 0");

// 自动扫描 admin 控制器，按控制器名生成一级节点
$controllers = glob('application/admin/controller/*.php');
foreach ($controllers as $file) {
    $name = basename($file, '.php');
    $url = strtolower($name);
    Db::execute("INSERT INTO fa_auth_rule (pid,name,title,ismenu,status) VALUES (0,'{$url}','{$name}',1,'normal')");
}

// 重新赋予超级管理员全部权限
Db::execute("UPDATE fa_auth_group SET rules=(SELECT GROUP_CONCAT(id SEPARATOR ',') FROM fa_auth_rule) WHERE id=1");

echo "✅ 已重建权限节点并恢复超级管理员权限\n";
?>