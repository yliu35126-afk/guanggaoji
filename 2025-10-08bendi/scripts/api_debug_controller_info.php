<?php
// 控制器级单点调试：直接调用 \app\api\controller\Device::info()
// 运行：php scripts/api_debug_controller_info.php DEV_TEST_001

error_reporting(E_ALL);
ini_set('display_errors', 1);

function out($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
}

$deviceId = $argv[1] ?? getenv('DEVICE_ID') ?? 'DEV_TEST_001';
$debug = [
    'device_id' => $deviceId,
    'ok' => false,
    'error' => null,
    'trace' => null,
    'response' => null,
];

try {
    // 轻量引导：加载基础框架与数据库配置
    if (!defined('APP_PATH')) {
        define('APP_PATH', __DIR__ . '/../application/');
    }
    // 仅加载基础，不运行路由；手动引入控制器文件避免 CLI 路由干扰
    require_once __DIR__ . '/../thinkphp/base.php';
    // 初始化应用（注册命名空间、加载额外文件、开启自动加载）
    \think\App::initCommon();
    // 加载 TP5 全局助手函数（含 request() 等）
    require_once __DIR__ . '/../thinkphp/helper.php';
    // 先加载基础控制器依赖，避免 extends 未定义导致的致命错误
    require_once APP_PATH . 'common/controller/Api.php';
    // 加载全局函数（包含 check_cors_request 等）
    require_once APP_PATH . 'common.php';
    // 确保 Auth 类可用，避免初始化阶段找不到类
    require_once APP_PATH . 'common/library/Auth.php';
    require_once APP_PATH . 'api/controller/Device.php';

    // 注入数据库配置（CLI 环境不加载 .env 时兜底）
    try {
        $cfgPath = APP_PATH . 'database.php';
        if (file_exists($cfgPath)) {
            $dbCfg = include $cfgPath;
            if (is_array($dbCfg)) { \think\Config::set('database', $dbCfg); }
        }
    } catch (\Throwable $e) { /* ignore */ }

    // 设定请求上下文：模块/控制器/动作，确保免登录白名单匹配
    $req = \think\Request::instance();
    $req->module('api')->controller('Device')->action('info');

    // 模拟 POST 请求参数（多数控制器以 input('device_id') 获取）
    $_POST['device_id'] = $deviceId;
    $_REQUEST['device_id'] = $deviceId;

    // 实例化控制器并直接调用 info()
    $controller = new \app\api\controller\Device();
    $result = $controller->info();

    // 兼容多种返回类型
    if ($result instanceof \think\Response) {
        $content = $result->getContent();
        $debug['response'] = json_decode($content, true) ?: $content;
    } elseif (is_array($result) || is_object($result)) {
        $debug['response'] = json_decode(json_encode($result, JSON_UNESCAPED_UNICODE), true);
    } else {
        $debug['response'] = $result;
    }

    $debug['ok'] = true;
} catch (\Throwable $e) {
    $debug['error'] = $e->getMessage();
    $debug['trace'] = $e->getTraceAsString();
}

out($debug);