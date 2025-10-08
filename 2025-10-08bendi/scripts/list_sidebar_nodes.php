<?php
// 列出与后台左侧菜单相关的全部权限节点（fa_auth_rule 中 ismenu=1）
// 运行：php scripts/list_sidebar_nodes.php

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;

function println($msg){ echo $msg . "\n"; }

try {
    $rules = Db::table('fa_auth_rule')
        ->where('ismenu', 1)
        ->field('id,pid,name,title,url,status,weigh')
        ->order('pid asc, weigh desc, id asc')
        ->select();

    if (!$rules){
        println('未查询到任何菜单权限节点 (ismenu=1)');
        exit(0);
    }

    // 构建树
    $byPid = [];
    foreach ($rules as $r){
        $byPid[$r['pid']][] = $r;
    }

    $total = count($rules);
    println("📊 菜单权限节点总数: {$total}");
    println(str_repeat('=', 60));

    $tops = isset($byPid[0]) ? $byPid[0] : [];
    foreach ($tops as $top){
        $url = trim($top['url'] ?? '') ?: ('/admin/' . $top['name']);
        println(sprintf("├─ [%d] %s (%s) | url=%s | status=%s", $top['id'], $top['title'], $top['name'], $url, $top['status']));

        $subs = isset($byPid[$top['id']]) ? $byPid[$top['id']] : [];
        foreach ($subs as $sub){
            $surl = trim($sub['url'] ?? '') ?: ('/admin/' . $sub['name']);
            println(sprintf("│   ├─ [%d] %s (%s) | url=%s | status=%s", $sub['id'], $sub['title'], $sub['name'], $surl, $sub['status']));
        }
    }

    println(str_repeat('=', 60));
    println('✅ 输出完成：以上为所有与左侧菜单相关的权限节点');
} catch (\Exception $e){
    println('执行失败：' . $e->getMessage());
}