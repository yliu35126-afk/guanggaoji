<?php
/**
 * ThinkPHP API直接测试脚本
 * 绕过Web服务器直接测试API功能
 */

// 设置应用目录
define('APP_PATH', __DIR__ . '/../application/');

// 模拟HTTP请求环境
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/lottery/records';
$_SERVER['HTTP_HOST'] = 'localhost';
$_SERVER['SERVER_NAME'] = 'localhost';
$_SERVER['SERVER_PORT'] = '80';
$_SERVER['HTTPS'] = '';

// 加载框架引导文件
require __DIR__ . '/../thinkphp/base.php';

echo "=== ThinkPHP API直接测试 ===\n\n";

// 测试用例
$tests = [
    [
        'name' => '抽奖记录API',
        'module' => 'api',
        'controller' => 'lottery',
        'action' => 'records',
        'method' => 'GET'
    ],
    [
        'name' => '设备分润配置API',
        'module' => 'api',
        'controller' => 'device',
        'action' => 'profitconfig',
        'method' => 'GET'
    ],
    [
        'name' => '扫码API',
        'module' => 'api',
        'controller' => 'lottery',
        'action' => 'scan',
        'method' => 'POST'
    ]
];

foreach ($tests as $test) {
    echo "测试: {$test['name']}\n";
    echo "模块: {$test['module']}, 控制器: {$test['controller']}, 方法: {$test['action']}\n";
    
    try {
        // 重置请求环境
        $_GET = [];
        $_POST = [];
        $_REQUEST = [];
        
        // 设置请求参数
        $_SERVER['REQUEST_METHOD'] = $test['method'];
        $_GET['m'] = $test['module'];
        $_GET['c'] = $test['controller'];
        $_GET['a'] = $test['action'];
        
        if ($test['method'] === 'POST') {
            $_POST['code'] = 'TEST_CODE_123';
        }
        
        // 构建控制器类名
        $controllerClass = "\\app\\{$test['module']}\\controller\\" . ucfirst($test['controller']);
        
        echo "控制器类: $controllerClass\n";
        
        // 检查控制器类是否存在
        if (!class_exists($controllerClass)) {
            echo "✗ 控制器类不存在\n";
            echo str_repeat("-", 50) . "\n\n";
            continue;
        }
        
        // 实例化控制器
        $controller = new $controllerClass();
        
        // 检查方法是否存在
        if (!method_exists($controller, $test['action'])) {
            echo "✗ 方法不存在\n";
            echo str_repeat("-", 50) . "\n\n";
            continue;
        }
        
        // 调用方法
        ob_start();
        $result = $controller->{$test['action']}();
        $output = ob_get_clean();
        
        echo "✓ 方法调用成功\n";
        
        if ($result) {
            if (is_object($result) && method_exists($result, 'getContent')) {
                $content = $result->getContent();
                $data = json_decode($content, true);
                if ($data) {
                    echo "响应码: {$data['code']}\n";
                    echo "响应消息: {$data['msg']}\n";
                } else {
                    echo "响应内容: " . substr($content, 0, 200) . "...\n";
                }
            } else {
                echo "返回值类型: " . gettype($result) . "\n";
            }
        }
        
        if ($output) {
            echo "输出内容: " . substr($output, 0, 200) . "...\n";
        }
        
    } catch (Exception $e) {
        echo "✗ 异常: " . $e->getMessage() . "\n";
        echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
    } catch (Error $e) {
        echo "✗ 错误: " . $e->getMessage() . "\n";
        echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
    }
    
    echo str_repeat("-", 50) . "\n\n";
}

echo "=== 测试完成 ===\n";
?>