<?php
// 修复菜单URL：确保所有 ismenu=1 的菜单都有以 /admin 前缀的URL
// 运行：php scripts/fix_menu_urls.php

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;

function info($msg) { echo $msg . "\n"; }

try {
    $count = Db::table('fa_auth_rule')->where(['ismenu' => 1])->count();
    info("发现菜单项数量: {$count}");

    // 为没有设置url的菜单设置为 /admin/<name>
    $list = Db::table('fa_auth_rule')
        ->where(['ismenu' => 1])
        ->field('id,name,url,status')
        ->order('id asc')
        ->select();

    $updated = 0;
    foreach ($list as $item) {
        $name = trim($item['name']);
        $url  = trim($item['url'] ?? '');
        if ($name === '') continue;

        $target = '/admin/' . $name;
        if ($url === '' || $url !== $target) {
            Db::table('fa_auth_rule')->where('id', $item['id'])->update(['url' => $target]);
            $updated++;
            info("更新URL: id={$item['id']} name={$name} => {$target}");
        }

        // 确保状态正常
        if (($item['status'] ?? 'normal') !== 'normal') {
            Db::table('fa_auth_rule')->where('id', $item['id'])->update(['status' => 'normal']);
        }
    }

    info("完成。已更新URL数量: {$updated}");
    info("提示：请执行 php think clear 清理缓存，并在后台左侧菜单重试。");
} catch (\Exception $e) {
    info('执行失败：' . $e->getMessage());
}