<?php
// 检查权限相关数据库表
define('APP_PATH', __DIR__ . '/application/');
require_once 'thinkphp/start.php';

use think\Db;

echo "=== 检查权限相关数据库表 ===\n\n";

try {
    // 1. 检查用户组表
    echo "1. 用户组表 (fa_auth_group):\n";
    $groups = Db::name('auth_group')->field('id, name, status, rules')->order('id')->select();
    foreach ($groups as $group) {
        echo "ID: {$group['id']}, 名称: {$group['name']}, 状态: {$group['status']}, 权限: " . 
             (strlen($group['rules']) > 50 ? substr($group['rules'], 0, 50) . '...' : $group['rules']) . "\n";
    }
    
    echo "\n2. 用户组关联表 (fa_auth_group_access):\n";
    $accesses = Db::name('auth_group_access')
        ->alias('aga')
        ->join('fa_admin a', 'aga.uid = a.id')
        ->join('fa_auth_group ag', 'aga.group_id = ag.id')
        ->field('aga.uid, a.username, a.nickname, aga.group_id, ag.name as group_name')
        ->order('aga.uid, aga.group_id')
        ->select();
    
    foreach ($accesses as $access) {
        echo "用户ID: {$access['uid']}, 用户名: {$access['username']}, 昵称: {$access['nickname']}, " .
             "组ID: {$access['group_id']}, 组名: {$access['group_name']}\n";
    }
    
    echo "\n3. 检查当前登录用户信息:\n";
    // 检查session中的用户信息
    if (session('admin.id')) {
        $adminId = session('admin.id');
        echo "Session中的用户ID: {$adminId}\n";
        
        $admin = Db::name('admin')->where('id', $adminId)->find();
        if ($admin) {
            echo "用户信息: ID={$admin['id']}, 用户名={$admin['username']}, 昵称={$admin['nickname']}, 状态={$admin['status']}\n";
            
            // 检查用户的组关联
            $userGroups = Db::name('auth_group_access')
                ->alias('aga')
                ->join('fa_auth_group ag', 'aga.group_id = ag.id')
                ->where('aga.uid', $adminId)
                ->field('ag.id, ag.name, ag.status')
                ->select();
            
            echo "用户所属组:\n";
            foreach ($userGroups as $group) {
                echo "  - 组ID: {$group['id']}, 组名: {$group['name']}, 状态: {$group['status']}\n";
            }
        }
    } else {
        echo "未找到登录用户信息\n";
    }
    
    echo "\n4. 检查权限规则表 (fa_auth_rule):\n";
    $rules = Db::name('auth_rule')
        ->where('name', 'like', '%prize%')
        ->field('id, name, title, type, status')
        ->order('id')
        ->select();
    
    foreach ($rules as $rule) {
        echo "规则ID: {$rule['id']}, 名称: {$rule['name']}, 标题: {$rule['title']}, 类型: {$rule['type']}, 状态: {$rule['status']}\n";
    }
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}