<?php
// 专用后台入口文件，仅用于后台登录与管理
// 绑定模块为 admin，确保 /gWRGDVqZTd.php/index/login 指向后台登录
define('APP_PATH', __DIR__ . '/../application/');
define('BIND_MODULE', 'admin');

// 若未安装则跳转安装页面（与 index.php 保持一致）
if (!is_file(APP_PATH . 'admin/command/Install/install.lock')) {
    header("location:./install.php");
    exit;
}

// 加载框架引导文件
require __DIR__ . '/../thinkphp/start.php';
