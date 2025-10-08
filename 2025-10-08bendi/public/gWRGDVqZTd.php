<?php

// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006-2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------
// [ 后台入口文件 ]
// 使用此文件可以达到隐藏admin模块的效果
// 为了你的安全，强烈不建议将此文件名修改成admin.php
// 定义应用目录
define('APP_PATH', __DIR__ . '/../application/');

// 记录后台入口请求参数与PATHINFO，便于排查不可访问问题
try {
    $dir = __DIR__ . '/../runtime/log/' . date('Ym');
    if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
    $log = $dir . '/' . date('d') . '.log';
    $line = sprintf("[ %s ] %s %s ENTER gWRGDVqZTd.php s=%s path=%s qs=%s\n",
        date('c'), $_SERVER['REMOTE_ADDR'] ?? '-', $_SERVER['REQUEST_METHOD'] ?? 'GET',
        isset($_GET['s']) ? $_GET['s'] : '', $_SERVER['REQUEST_URI'] ?? '', $_SERVER['QUERY_STRING'] ?? ''
    );
    @file_put_contents($log, "---------------------------------------------------------------\n" . $line, FILE_APPEND);
} catch (\Throwable $e) { /* ignore */ }

// 判断是否安装
if (!is_file(APP_PATH . 'admin/command/Install/install.lock')) {
    header("location:./install.php");
    exit;
}

// 加载框架引导文件
require __DIR__ . '/../thinkphp/base.php';

// 绑定到admin模块
\think\Route::bind('admin');

// 启用路由（允许使用 application/route.php 的兼容映射）
// \think\App::route(false);

// 设置根url
\think\Url::root('');

// 执行应用
\think\App::run()->send();
