<?php
// 仅更新指定六个菜单的URL为 /admin/<name>/index，并确保启用显示
// 运行：php scripts/update_six_menu_urls.php

define('APP_PATH', __DIR__ . '/../application/');
require __DIR__ . '/../thinkphp/base.php';

use think\Db;

function info($msg) { echo $msg . "\n"; }

try {
    $targets = [
        'general/config',
        'general/attachment',
        'general/profile',
        'user/user',
        'user/group',
        'user/rule',
    ];

    $updated = 0; $enabled = 0;
    foreach ($targets as $name) {
        $targetUrl = '/admin/' . $name . '/index';
        $exists = Db::table('fa_auth_rule')->where('name', $name)->count();
        if ($exists) {
            Db::table('fa_auth_rule')->where('name', $name)->update([
                'url' => $targetUrl,
                'ismenu' => 1,
                'status' => 'normal',
            ]);
            $updated++;
            info("更新URL: {$name} -> {$targetUrl}");
        } else {
            info("跳过(未找到): {$name}");
        }
        // 同步 index 动作节点（非必须，仅保证权限树完整）
        $indexNode = $name . '/index';
        $hasIndex = Db::table('fa_auth_rule')->where('name', $indexNode)->count();
        if (!$hasIndex) {
            Db::table('fa_auth_rule')->insert([
                'pid' => 0,
                'name' => $indexNode,
                'title' => $name . ' - index',
                'ismenu' => 0,
                'status' => 'normal',
            ]);
            info("补充动作节点: {$indexNode}");
        }
    }

    info("完成：已更新 {$updated} 条主菜单URL");
    info("提示：请执行 php think clear 清理缓存并在后台验证左侧菜单。");
} catch (\Exception $e) {
    info('执行失败：' . $e->getMessage());
}