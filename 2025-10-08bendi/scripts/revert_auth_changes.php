<?php
// 撤销最近的权限操作：移除超级管理员通配权限，不动权限节点表

chdir(dirname(__DIR__));
require './thinkphp/base.php';

// 显式加载数据库配置（application/database.php）
try {
    $cfgPath = __DIR__ . '/../application/database.php';
    if (file_exists($cfgPath)) {
        $dbCfg = include $cfgPath;
        if (is_array($dbCfg)) { \think\Config::set('database', $dbCfg); }
    }
} catch (Throwable $e) { /* ignore */ }

use think\Db;

function println($msg){ echo $msg."\n"; }

try {
    $group = Db::name('auth_group')->where('id', 1)->field('id,name,rules')->find();
    if (!$group) {
        println('未找到超级管理员用户组（ID=1），未做任何修改');
        exit(0);
    }

    $before = (string)($group['rules'] ?? '');
    if (trim($before) === '*') {
        Db::name('auth_group')->where('id', 1)->update(['rules' => '']);
        println('✅ 已移除超级管理员的通配权限（*），当前 rules 为空');
    } else {
        println('ℹ️ 超级管理员当前并非通配权限（*），未做修改');
    }

    // 提示当前记录
    $after = Db::name('auth_group')->where('id', 1)->field('id,name,rules')->find();
    println('当前用户组规则：' . ($after['rules'] === '' ? '[空]' : (string)$after['rules']));
    println('完成');
    exit(0);
} catch (Throwable $e) {
    println('❌ 撤销操作失败：' . $e->getMessage());
    exit(1);
}

?>