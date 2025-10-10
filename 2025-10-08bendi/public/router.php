<?php
// PHP 内置服务器路由脚本：支持静态文件、index.php 以及自定义入口 gWRGDVqZTd.php 的 PATH_INFO

$uri = urldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
$file = __DIR__ . $uri;

// 兼容 /api/ 路由：将 /api/... 转发到 api.php 并设置 PATH_INFO
if (preg_match('#^/api(/.*)?$#i', $uri, $m)) {
    $_SERVER['SCRIPT_NAME'] = '/api.php';
    $_SERVER['PHP_SELF'] = '/api.php';
    $_SERVER['PATH_INFO'] = isset($m[1]) ? $m[1] : '';
    require __DIR__ . '/api.php';
    return true;
}

// 如果是形如 /xxx.php/xxx 的路径，尝试执行对应入口文件并设置 PATH_INFO
if (preg_match('#^/(\w+\.php)(/.*)?$#', $uri, $m)) {
    $script = __DIR__ . '/' . $m[1];
    if (is_file($script)) {
        // 设置必要的服务端变量，模拟直接访问入口文件的行为
        $_SERVER['SCRIPT_NAME'] = '/' . $m[1];
        $_SERVER['PHP_SELF'] = '/' . $m[1];
        $_SERVER['PATH_INFO'] = isset($m[2]) ? $m[2] : '';
        require $script;
        return true;
    }
}

// 如果请求的是已存在的静态文件，交给内置服务器处理（包含 .php 文件）
if ($uri !== '/' && is_file($file)) {
    return false;
}

// 其余情况走默认入口 index.php（ThinkPHP）
require __DIR__ . '/index.php';
