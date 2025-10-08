<?php
// 赋予超级管理员(组ID=1)全部权限规则
// 运行：php scripts/grant_superadmin_all.php

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;

function out($msg){ echo $msg . "\n"; }

try {
    // 收集所有正常状态的规则ID
    $ids = Db::table('fa_auth_rule')->where('status','normal')->column('id');
    $count = count($ids);
    $rules = $count ? implode(',', $ids) : '';
    out("可授权规则数量: {$count}");

    if ($rules === '') {
        out('无可授权规则，跳过');
    } else {
        Db::table('fa_auth_group')->where('id',1)->update(['rules'=>$rules]);
        // 确保管理员UID=1映射到组1
        $exists = Db::table('fa_auth_group_access')->where(['uid'=>1,'group_id'=>1])->find();
        if (!$exists) {
            Db::table('fa_auth_group_access')->insert(['uid'=>1,'group_id'=>1]);
        }
        out('✅ 已赋予超级管理员全部权限');
    }
} catch(\Exception $e) {
    out('执行失败：' . $e->getMessage());
}