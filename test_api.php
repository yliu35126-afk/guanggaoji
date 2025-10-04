<?php
// 测试奖品API接口
session_start();

// 模拟登录状态 - 使用管理员账户
$_SESSION['admin'] = [
    'id' => 1,
    'username' => 'admin',
    'nickname' => '管理员',
    'group_id' => 1
];

// 设置请求头模拟AJAX请求
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_SERVER['HTTP_ACCEPT'] = 'application/json';
$_SERVER['REQUEST_METHOD'] = 'GET';

// 模拟请求参数
$_GET = [
    'sort' => 'id',
    'order' => 'desc',
    'offset' => 0,
    'limit' => 10,
    'filter' => '{}',
    'op' => '{}'
];

// 包含必要的文件
define('APP_PATH', __DIR__ . '/application/');
define('ROOT_PATH', __DIR__ . '/');
define('EXTEND_PATH', __DIR__ . '/extend/');
define('VENDOR_PATH', __DIR__ . '/vendor/');
define('RUNTIME_PATH', __DIR__ . '/runtime/');
define('LOG_PATH', RUNTIME_PATH . 'log/');
define('CACHE_PATH', RUNTIME_PATH . 'cache/');
define('TEMP_PATH', RUNTIME_PATH . 'temp/');
define('CONF_PATH', __DIR__ . '/conf/');
define('CONF_EXT', '.php');
define('ENV_PREFIX', 'PHP_');
define('IS_CLI', false);
define('IS_WIN', strstr(PHP_OS, 'WIN') ? 1 : 0);

// 加载框架引导文件
require __DIR__ . '/thinkphp/start.php';