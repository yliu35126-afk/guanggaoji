<?php
/**
 * 使用正确命名空间的API测试脚本
 * 基于搜索结果确认的正确命名空间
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

echo "=== 正确命名空间API测试 ===\n\n";

// 测试用例
$tests = [
    [
        'name' => '抽奖记录API',
        'class' => '\\app\\api\\controller\\Lottery',
        'method' => 'records'
    ],
    [
        'name' => '设备分润配置API',
        'class' => '\\app\\api\\controller\\Device',
        'method' => 'profitconfig'
    ],
    [
        'name' => '扫码API',
        'class' => '\\app\\api\\controller\\Lottery',
        'method' => 'scan'
    ]
];

foreach ($tests as $test) {
    echo "测试: {$test['name']}\n";
    echo "类名: {$test['class']}\n";
    echo "方法: {$test['method']}\n";
    
    try {
        // 检查类是否存在
        if (!class_exists($test['class'])) {
            echo "✗ 类不存在\n";
            
            // 尝试手动加载类文件
            $classPath = str_replace('\\', '/', $test['class']);
            $classPath = str_replace('app/', 'application/', $classPath);
            $classFile = __DIR__ . '/../' . $classPath . '.php';
            
            echo "尝试加载文件: $classFile\n";
            
            if (file_exists($classFile)) {
                echo "✓ 文件存在\n";
                require_once $classFile;
                
                if (class_exists($test['class'])) {
                    echo "✓ 类加载成功\n";
                } else {
                    echo "✗ 类加载失败\n";
                    echo str_repeat("-", 50) . "\n\n";
                    continue;
                }
            } else {
                echo "✗ 文件不存在\n";
                echo str_repeat("-", 50) . "\n\n";
                continue;
            }
        } else {
            echo "✓ 类已存在\n";
        }
        
        // 实例化控制器
        $controller = new $test['class']();
        echo "✓ 控制器实例化成功\n";
        
        // 检查方法是否存在
        if (!method_exists($controller, $test['method'])) {
            echo "✗ 方法不存在\n";
            echo str_repeat("-", 50) . "\n\n";
            continue;
        }
        
        echo "✓ 方法存在\n";
        
        // 设置请求参数
        if ($test['method'] === 'scan') {
            $_POST['code'] = 'TEST_CODE_123';
            $_SERVER['REQUEST_METHOD'] = 'POST';
        } else {
            $_SERVER['REQUEST_METHOD'] = 'GET';
        }
        
        // 调用方法
        ob_start();
        $result = $controller->{$test['method']}();
        $output = ob_get_clean();
        
        echo "✓ 方法调用成功\n";
        
        // 分析结果
        if ($result) {
            if (is_object($result) && method_exists($result, 'getContent')) {
                $content = $result->getContent();
                echo "响应内容: " . substr($content, 0, 200) . "...\n";
                
                $data = json_decode($content, true);
                if ($data && isset($data['code'])) {
                    echo "API响应码: {$data['code']}\n";
                    echo "API响应消息: {$data['msg']}\n";
                }
            } else {
                echo "返回值类型: " . gettype($result) . "\n";
                if (is_string($result)) {
                    echo "返回内容: " . substr($result, 0, 200) . "...\n";
                }
            }
        }
        
        if ($output) {
            echo "输出内容: " . substr($output, 0, 200) . "...\n";
        }
        
    } catch (Exception $e) {
        echo "✗ 异常: " . $e->getMessage() . "\n";
        echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
        echo "堆栈: " . substr($e->getTraceAsString(), 0, 300) . "...\n";
    } catch (Error $e) {
        echo "✗ 错误: " . $e->getMessage() . "\n";
        echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
    }
    
    echo str_repeat("-", 50) . "\n\n";
}

echo "=== 测试完成 ===\n";
?>