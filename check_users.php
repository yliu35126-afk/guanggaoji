<?php
define('APP_PATH', __DIR__ . '/application/');
define('RUNTIME_PATH', __DIR__ . '/runtime/');
require __DIR__ . '/thinkphp/start.php';

use think\Db;

try {
    echo "=== 检查fa_user表中的微信用户数据 ===" . PHP_EOL;
    
    // 查询所有用户数量
    $totalUsers = Db::name('user')->count();
    echo "总用户数: " . $totalUsers . PHP_EOL;
    
    // 查询有openid的用户数量
    $wechatUsers = Db::name('user')
        ->where('openid', 'neq', '')
        ->where('openid', 'not null')
        ->count();
    echo "微信用户数: " . $wechatUsers . PHP_EOL;
    
    // 查询前5个微信用户
    $users = Db::name('user')
        ->field('id, openid, nickname, avatar, createtime')
        ->where('openid', 'neq', '')
        ->where('openid', 'not null')
        ->limit(5)
        ->select();
    
    echo "前5个微信用户:" . PHP_EOL;
    foreach($users as $user) {
        echo "ID: " . $user['id'] . 
             ", OpenID: " . substr($user['openid'], 0, 10) . "..." . 
             ", Nickname: " . $user['nickname'] . 
             ", CreateTime: " . date('Y-m-d H:i:s', $user['createtime']) . PHP_EOL;
    }
    
    // 检查fa_admin表的openid字段
    echo PHP_EOL . "=== 检查fa_admin表的openid字段 ===" . PHP_EOL;
    $adminWithOpenid = Db::name('admin')
        ->where('openid', 'neq', '')
        ->where('openid', 'not null')
        ->field('id, username, nickname, openid')
        ->select();
    
    echo "已绑定微信的管理员数: " . count($adminWithOpenid) . PHP_EOL;
    foreach($adminWithOpenid as $admin) {
        echo "Admin ID: " . $admin['id'] . 
             ", Username: " . $admin['username'] . 
             ", OpenID: " . substr($admin['openid'], 0, 10) . "..." . PHP_EOL;
    }
    
} catch(Exception $e) {
    echo "错误: " . $e->getMessage() . PHP_EOL;
    echo "错误详情: " . $e->getTraceAsString() . PHP_EOL;
}