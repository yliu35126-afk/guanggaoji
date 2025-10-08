<?php
// 简单测试router
echo "SIMPLE ROUTER CALLED\n";
echo "REQUEST_URI: " . $_SERVER['REQUEST_URI'] . "\n";
echo "SCRIPT_NAME: " . $_SERVER['SCRIPT_NAME'] . "\n";

// 静态资源文件直接交给内置服务器处理
if (is_file($_SERVER["DOCUMENT_ROOT"] . $_SERVER["SCRIPT_NAME"])) {
    echo "STATIC FILE DETECTED\n";
    return false;
}

$uri = $_SERVER['REQUEST_URI'];
$path = parse_url($uri, PHP_URL_PATH);

echo "PATH: $path\n";

// 如果是 /general/config，强制跳转到后台
if (strpos($path, '/general') === 0) {
    echo "GENERAL PATH DETECTED, REDIRECTING TO BACKEND\n";
    $_GET['s'] = 'admin' . $path;
    $_SERVER['QUERY_STRING'] = 's=' . $_GET['s'];
    $_SERVER["SCRIPT_FILENAME"] = __DIR__ . '/gWRGDVqZTd.php';
    require __DIR__ . '/gWRGDVqZTd.php';
    return;
}

echo "FALLBACK TO INDEX.PHP\n";
$_SERVER["SCRIPT_FILENAME"] = __DIR__ . '/index.php';
require __DIR__ . "/index.php";