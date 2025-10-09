<?php
// 单点调试：模拟 DeviceModel 查询，并捕获/打印异常栈
// 运行：php scripts/api_debug_device_info.php DEV_TEST_001

error_reporting(E_ALL);
ini_set('display_errors', 1);

function out($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
}

$identifier = $argv[1] ?? getenv('DEVICE_ID') ?? 'DEV_TEST_001';
$debug = [
    'identifier' => $identifier,
    'ok' => false,
    'error' => null,
    'trace' => null,
    'device' => null,
];

try {
    // 以轻量方式引导（不运行路由），主动加载 .env 并设置数据库配置
    if (!defined('APP_PATH')) {
        define('APP_PATH', __DIR__ . '/../application/');
    }
    require_once __DIR__ . '/../thinkphp/base.php';
    // 尝试解析本地 .env 文件，填充常用 DB_* 环境变量
    $envFile = __DIR__ . '/../.env';
    if (is_file($envFile)) {
        foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || strpos($line, '#') === 0) { continue; }
            $parts = explode('=', $line, 2);
            if (count($parts) === 2) {
                $k = trim($parts[0]);
                $v = trim($parts[1]);
                $v = trim($v, "\"' ");
                putenv("$k=$v");
                $_ENV[$k] = $v;
                $_SERVER[$k] = $v;
            }
        }
    }
    // 直接读取 application/database.php（含默认值），并注入到 Db 配置
    $dbConfig = include APP_PATH . 'database.php';
    \think\Config::set('database', $dbConfig);
    // 使用 Db 门面直接查询 device（自动应用表前缀）
    $device = \think\Db::name('device')->where('device_id', $identifier)->find();

    // 2) 若未找到，尝试 device_code（列可能不存在）
    if (!$device) {
        try {
            // 兼容可能存在的 device_code 列
            $device = \think\Db::name('device')->where('device_code', $identifier)->find();
        } catch (\Throwable $e) {
            // 忽略：用于定位是否因列不存在导致异常
        }
    }

    if ($device) {
        $debug['ok'] = true;
        $debug['device'] = [
            'device_id' => $device['device_id'] ?? null,
            'install_location' => $device['install_location'] ?? null,
            'merchant' => $device['merchant'] ?? null,
            'is_debug' => $device['is_debug'] ?? null,
            'createtime' => $device['createtime'] ?? null,
            'updatetime' => $device['updatetime'] ?? null,
        ];
    } else {
        $debug['error'] = '设备未找到';
    }
} catch (\Throwable $e) {
    $debug['error'] = $e->getMessage();
    $debug['trace'] = $e->getTraceAsString();
}

out($debug);