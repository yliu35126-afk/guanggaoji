<?php

namespace app\admin\controller;

use app\common\controller\Backend;

/**
 * 测试控制器
 */
class Test extends Backend
{
    protected $noNeedLogin = ['session'];
    protected $noNeedRight = ['session'];

    public function session()
    {
        header('Content-Type: text/plain; charset=utf-8');
        
        echo "=== 管理员会话状态检查 ===\n";
        echo "Session ID: " . session_id() . "\n";
        echo "Session 数据:\n";
        print_r($_SESSION);

        echo "\n=== Cookie 信息 ===\n";
        print_r($_COOKIE);

        echo "\n=== 检查是否已登录 ===\n";
        if (isset($_SESSION['admin'])) {
            echo "管理员已登录\n";
            echo "管理员信息:\n";
            print_r($_SESSION['admin']);
        } else {
            echo "管理员未登录\n";
        }

        echo "\n=== 检查权限信息 ===\n";
        if (isset($_SESSION['admin']['rules'])) {
            echo "权限规则:\n";
            print_r($_SESSION['admin']['rules']);
        } else {
            echo "未找到权限规则信息\n";
        }
        
        echo "\n=== Auth 对象信息 ===\n";
        if (class_exists('\fast\Auth')) {
            $auth = \fast\Auth::instance();
            echo "Auth ID: " . $auth->id . "\n";
            echo "Auth Username: " . $auth->username . "\n";
            echo "Auth Rules: " . implode(',', $auth->getRuleList()) . "\n";
        }
        
        exit;
    }
}