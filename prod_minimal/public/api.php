<?php 
// +---------------------------------------------------------------------- 
// | API直连入口文件 
// +---------------------------------------------------------------------- 
// | 用于直接访问API接口，避免Nginx反向代理配置问题 
// +---------------------------------------------------------------------- 

// 设置跨域隔离头部，解决SharedArrayBuffer警告 
header('Cross-Origin-Embedder-Policy: require-corp'); 
header('Cross-Origin-Opener-Policy: same-origin'); 

// 定义应用目录 
if (!defined('APP_PATH')) {
    define('APP_PATH', __DIR__ . '/../application/');
} 

// 绑定到API模块 
define('BIND_MODULE', 'api'); 

// 判断是否安装 
if (!is_file(APP_PATH . 'admin/command/Install/install.lock')) { 
    header("location:./install.php"); 
    exit; 
} 

// 加载框架引导文件 
require __DIR__ . '/../thinkphp/start.php';