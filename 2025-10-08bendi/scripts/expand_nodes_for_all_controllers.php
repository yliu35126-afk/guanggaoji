<?php
// 扩展并修复所有控制器的权限节点（非破坏性）
// 用法：php scripts/expand_nodes_for_all_controllers.php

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

function logln($msg){ echo $msg . "\n"; }

$standard = [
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

$controllers = glob('application/admin/controller/*.php');
$created = 0; $updated = 0; $skipped = 0;

foreach ($controllers as $file) {
    $controller = basename($file, '.php');
    $name = strtolower($controller);

    // 顶级节点：存在则修正，不存在则创建
    $top = Db::name('auth_rule')->where(['pid'=>0,'name'=>$name])->find();
    if ($top) {
        // 修正字段：状态与菜单标记
        $updated += Db::name('auth_rule')->where('id',$top['id'])->update([
            'title' => $controller,
            'icon' => 'fa-list',
            'ismenu' => 1,
            'menutype' => 'addtabs',
            'status' => 'normal',
        ]) ? 1 : 0;
        $topId = $top['id'];
    } else {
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
        $created++;
    }

    // 标准动作：不存在则创建，存在则修正 ismenu/status
    foreach ($standard as $action => $meta) {
        $full = $name . '/' . $action;
        $rule = Db::name('auth_rule')->where(['pid'=>$topId,'name'=>$full])->find();
        if ($rule) {
            $updated += Db::name('auth_rule')->where('id',$rule['id'])->update([
                'title' => $meta['title'],
                'icon' => 'fa-circle-o',
                'ismenu' => $meta['ismenu'],
                'menutype' => 'addtabs',
                'status' => 'normal',
            ]) ? 1 : 0;
        } else {
            Db::name('auth_rule')->insert([
                'pid' => $topId,
                'name' => $full,
                'title' => $meta['title'],
                'icon' => 'fa-circle-o',
                'ismenu' => $meta['ismenu'],
                'menutype' => 'addtabs',
                'status' => 'normal',
                'weigh' => 90
            ]);
            $created++;
        }
    }

    // 补齐控制器里的其他 public 方法
    $code = @file_get_contents($file) ?: '';
    if ($code) {
        if (preg_match_all('/public\s+function\s+([a-zA-Z0-9_]+)\s*\(/', $code, $m)) {
            $methods = array_unique($m[1]);
            foreach ($methods as $method) {
                $method = strtolower($method);
                if (isset($standard[$method]) || $method === '__construct') { $skipped++; continue; }
                $full = $name . '/' . $method;
                $exists = Db::name('auth_rule')->where(['pid'=>$topId,'name'=>$full])->find();
                if (!$exists) {
                    Db::name('auth_rule')->insert([
                        'pid' => $topId,
                        'name' => $full,
                        'title' => $method,
                        'icon' => 'fa-circle-o',
                        'ismenu' => 0,
                        'menutype' => 'addtabs',
                        'status' => 'normal',
                        'weigh' => 80
                    ]);
                    $created++;
                }
            }
        }
    }
}

// 不改变已有用户组授权，但提示超级管理员可一键启用全部权限
logln("✅ 扩展完成：created={$created}, updated={$updated}, skipped={$skipped}");
?>