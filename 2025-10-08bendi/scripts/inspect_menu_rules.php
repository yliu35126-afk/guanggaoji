<?php
// 检查后台菜单规则表与授权情况，定位侧边栏为空问题
// 运行：php scripts/inspect_menu_rules.php

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;

function out($msg){ echo $msg . "\n"; }

try {
    $db = Db::getConfig();
    $dbName = isset($db['database']) ? $db['database'] : 'unknown';
    out('当前数据库: ' . $dbName);

    $total = Db::table('fa_auth_rule')->count();
    $menus = Db::table('fa_auth_rule')->where(['ismenu'=>1])->count();
    $normalMenus = Db::table('fa_auth_rule')->where(['ismenu'=>1,'status'=>'normal'])->count();
    out("规则总数: {$total}");
    out("菜单(ismenu=1)数量: {$menus}");
    out("正常状态菜单数量: {$normalMenus}");

    out("顶级菜单: ");
    $tops = Db::table('fa_auth_rule')->where(['pid'=>0,'ismenu'=>1])->order('id asc')->column('id,name,title,status');
    foreach ($tops as $id => $row){
        // 当column返回的是值数组时，不同版本会返回不同格式，这里兼容处理
        if (is_array($row)) {
            $name = $row['name'] ?? '';
            $title = $row['title'] ?? '';
            $status = $row['status'] ?? '';
        } else {
            $name = '';
            $title = $row;
            $status = '';
        }
        out("- ID={$id}, name={$name}, title={$title}, status={$status}");
    }

    out("示例子菜单(前10条): ");
    $subs = Db::table('fa_auth_rule')->where('pid','>',0)->where('ismenu',1)->limit(10)->order('id asc')->select();
    foreach ($subs as $v){
        out("- ID={$v['id']}, pid={$v['pid']}, name={$v['name']}, title={$v['title']}, status={$v['status']}");
    }

    $group = Db::table('fa_auth_group')->where('id',1)->find();
    $ruleCount = 0;
    if ($group && !empty($group['rules'])) {
        $ruleCount = count(array_filter(explode(',', $group['rules'])));
    }
    out("超级管理员(组ID=1)已授权规则数: {$ruleCount}");

    out("✅ 检查完成");
} catch(\Exception $e) {
    out('执行失败：' . $e->getMessage());
}