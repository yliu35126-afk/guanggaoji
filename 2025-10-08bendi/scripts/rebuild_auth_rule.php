<?php
// 一键重建后台权限节点（全面、标准化）
// 用法：php scripts/rebuild_auth_rule.php

chdir(dirname(__DIR__));
require './thinkphp/base.php';

// 显式加载数据库配置，避免默认 root 无密码
try {
    $cfgPath = __DIR__ . '/../application/database.php';
    if (file_exists($cfgPath)) {
        $dbCfg = include $cfgPath;
        if (is_array($dbCfg)) { \think\Config::set('database', $dbCfg); }
    }
} catch (Throwable $e) { /* ignore */ }

use think\Db;

function println($msg){ echo $msg."\n"; }

// 标准动作集合
$standardActions = [
    'index' => ['title' => '查看', 'ismenu' => 1],
    'add' => ['title' => '新增', 'ismenu' => 0],
    'edit' => ['title' => '编辑', 'ismenu' => 0],
    'del' => ['title' => '删除', 'ismenu' => 0],
    'destroy' => ['title' => '真实删除', 'ismenu' => 0],
    'recyclebin' => ['title' => '回收站', 'ismenu' => 0],
    'restore' => ['title' => '还原', 'ismenu' => 0],
    'multi' => ['title' => '批量更新', 'ismenu' => 0],
    'import' => ['title' => '导入', 'ismenu' => 0],
    'detail' => ['title' => '详情', 'ismenu' => 0],
];

println('⚠️ 将清空 fa_auth_rule 并按控制器重建标准权限节点');
Db::execute("DELETE FROM fa_auth_rule WHERE id > 0");

// 扫描 admin 控制器
$controllers = glob('application/admin/controller/*.php');
foreach ($controllers as $file) {
    $controller = basename($file, '.php');
    $name = strtolower($controller);

    // 顶级菜单节点（控制器）
    $topId = Db::name('auth_rule')->insertGetId([
        'pid' => 0,
        'name' => $name,
        'title' => $controller,
        'icon' => 'fa-list',
        'ismenu' => 1,
        'menutype' => 'addtabs',
        'status' => 'normal',
        'weigh' => 100
    ]);

    // 标准动作（含 index 菜单项）
    foreach ($standardActions as $action => $meta) {
        Db::name('auth_rule')->insert([
            'pid' => $topId,
            'name' => $name . '/' . $action,
            'title' => $meta['title'],
            'icon' => 'fa-circle-o',
            'ismenu' => $meta['ismenu'],
            'menutype' => 'addtabs',
            'status' => 'normal',
            'weigh' => 90
        ]);
    }

    // 解析控制器中的其他 public 方法，补齐节点
    $code = @file_get_contents($file) ?: '';
    if ($code) {
        if (preg_match_all('/public\s+function\s+([a-zA-Z0-9_]+)\s*\(/', $code, $m)) {
            $methods = array_unique($m[1]);
            foreach ($methods as $method) {
                $method = strtolower($method);
                if (isset($standardActions[$method])) continue; // 已添加
                // 跳过构造与无权限方法
                if (in_array($method, ['__construct'])) continue;
                Db::name('auth_rule')->insert([
                    'pid' => $topId,
                    'name' => $name . '/' . $method,
                    'title' => $method,
                    'icon' => 'fa-circle-o',
                    'ismenu' => 0,
                    'menutype' => 'addtabs',
                    'status' => 'normal',
                    'weigh' => 80
                ]);
            }
        }
    }
}

// 超级管理员授予全部权限（使用 * 更稳妥）
Db::execute("UPDATE fa_auth_group SET rules='*' WHERE id=1");

println('✅ 权限节点重建完成，并为超级管理员授予全部权限');
?>