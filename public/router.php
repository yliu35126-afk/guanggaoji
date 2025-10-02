<?php
// +----------------------------------------------------------------------
// | ThinkPHP [ WE CAN DO IT JUST THINK ]
// +----------------------------------------------------------------------
// | Copyright (c) 2006~2016 http://thinkphp.cn All rights reserved.
// +----------------------------------------------------------------------
// | Licensed ( http://www.apache.org/licenses/LICENSE-2.0 )
// +----------------------------------------------------------------------
// | Author: liu21st <liu21st@gmail.com>
// +----------------------------------------------------------------------
// $Id$

// 静态资源文件直接交给内置服务器处理
if (is_file($_SERVER["DOCUMENT_ROOT"] . $_SERVER["SCRIPT_NAME"])) {
    return false;
}

$uri = isset($_SERVER['REQUEST_URI']) ? $_SERVER['REQUEST_URI'] : '';
$path = parse_url($uri, PHP_URL_PATH) ?: '';

// 以 /admin 开头的请求统一走 gWRGDVqZTd.php（后台入口）
if (preg_match('#^/admin\b#i', $path)) {
    $_SERVER["SCRIPT_FILENAME"] = __DIR__ . '/gWRGDVqZTd.php';
    require __DIR__ . '/gWRGDVqZTd.php';
    return;
}

// 其他请求保持默认 index.php 入口
$_SERVER["SCRIPT_FILENAME"] = __DIR__ . '/index.php';
require __DIR__ . "/index.php";
