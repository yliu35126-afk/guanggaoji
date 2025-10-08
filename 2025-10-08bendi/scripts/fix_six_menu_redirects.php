<?php
// 修复六个常用菜单的URL，确保跳转到对应控制器的 index 方法
// 运行：php scripts/fix_six_menu_redirects.php

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;

function logx($msg){ echo $msg . "\n"; }

$targets = [
    'general/config'     => '/admin/general/config/index',
    'general/attachment' => '/admin/general/attachment/index',
    'general/profile'    => '/admin/general/profile/index',
    'user/user'          => '/admin/user/user/index',
    'user/group'         => '/admin/user/group/index',
    'user/rule'          => '/admin/user/rule/index',
];

try {
    $list = Db::table('fa_auth_rule')->where('ismenu',1)->field('id,name,url,status')->select();
    $updated = 0;
    foreach ($list as $row){
        $name = trim($row['name']);
        if (isset($targets[$name])){
            $want = $targets[$name];
            if (trim($row['url'] ?? '') !== $want){
                Db::table('fa_auth_rule')->where('id',$row['id'])->update(['url'=>$want,'status'=>'normal']);
                $updated++;
                logx("修复URL: {$name} => {$want}");
            }
        }
    }
    logx("✅ 完成，已修复条目: {$updated}");
    logx("请执行: php think clear 清理缓存");
} catch(\Exception $e){
    logx('执行失败：' . $e->getMessage());
}