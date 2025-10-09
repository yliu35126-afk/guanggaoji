<?php

// 审慎补齐“权限管理”模块常用节点（auth/admin, auth/group, auth/rule）
// 仅插入缺失节点，不修改或删除任何已有节点，不对角色进行授权

use think\Db;

define('APP_PATH', dirname(__DIR__) . '/application/');
require dirname(__DIR__) . '/thinkphp/base.php';
\think\App::initCommon();

function logx($msg)
{
    echo date('[Y-m-d H:i:s] ') . $msg . "\n";
}

// 目标控制器清单
$controllers = [
    'auth/admin' => '管理员管理',
    'auth/group' => '角色组管理',
    'auth/rule'  => '规则管理',
];

// 常用动作集合（含选择页与回收站系动作）
$actions = [
    'index'       => '查看',
    'add'         => '添加',
    'edit'        => '编辑',
    'del'         => '删除',
    'multi'       => '批量更新',
    'selectpage'  => '选择页',
    'recyclebin'  => '回收站',
    'restore'     => '还原',
    'destroy'     => '真实删除',
];

$totalAdded = 0;
$totalSkipped = 0;

foreach ($controllers as $controllerName => $controllerTitle) {
    // 父节点必须存在，否则安全跳过该控制器
    $parent = Db::name('auth_rule')->where(['name' => $controllerName])->find();
    if (!$parent) {
        logx("未找到父节点 {$controllerName}，跳过补齐（不做任何更改）");
        continue;
    }
    $pid = (int)$parent['id'];

    $added = 0;
    $skipped = 0;
    foreach ($actions as $action => $title) {
        $name = $controllerName . '/' . $action;
        $exists = Db::name('auth_rule')->where(['name' => $name])->find();
        if ($exists) {
            $skipped++;
            continue;
        }
        Db::name('auth_rule')->insert([
            'pid'       => $pid,
            'name'      => $name,
            'title'     => $title,
            'icon'      => '',
            'condition' => '',
            'ismenu'    => 0,
            'status'    => 'normal',
            'type'      => 'file',
            'weigh'     => 0,
        ]);
        $added++;
    }
    $totalAdded += $added;
    $totalSkipped += $skipped;
    logx("{$controllerTitle} 节点补齐：新增 {$added}，跳过 {$skipped}");
}

logx("权限管理模块节点补齐完成：总新增 {$totalAdded}，总跳过 {$totalSkipped}");