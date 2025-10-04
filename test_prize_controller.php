<?php
// 测试Prize控制器响应
define('APP_PATH', __DIR__ . '/application/');

// 加载框架引导文件
require __DIR__ . '/thinkphp/base.php';

// 加载公共函数文件（包含__()函数）
require __DIR__ . '/application/common.php';

// 绑定到admin模块
\think\Route::bind('admin');

// 设置数据库配置
\think\Config::set('database', [
    'type'            => 'mysql',
    'hostname'        => '127.0.0.1',
    'database'        => 'tv923',
    'username'        => 'tv923',
    'password'        => '123456',
    'hostport'        => '3306',
    'charset'         => 'utf8mb4',
    'prefix'          => 'fa_',
]);

use think\Request;
use think\Db;

// 模拟AJAX请求参数
$_GET = [
    'sort' => 'id',
    'order' => 'desc',
    'offset' => '0',
    'limit' => '10',
    'filter' => '{}',
    'op' => '{}'
];

// 模拟AJAX请求头
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';
$_SERVER['HTTP_ACCEPT'] = 'application/json, text/javascript, */*; q=0.01';

// 模拟session数据 - 设置为管理员
session_start();
$_SESSION['admin'] = [
    'id' => 1,
    'username' => 'admin',
    'nickname' => '管理员',
    'groups' => 'admin'
];

try {
    echo "=== 测试Prize控制器 ===\n";
    
    // 直接测试PrizeService
    require_once APP_PATH . 'admin/model/Prize.php';
    require_once APP_PATH . 'admin/model/Admin.php';
    require_once APP_PATH . 'admin/model/Profitconfig.php';
    require_once APP_PATH . 'common/library/PermissionService.php';
    require_once APP_PATH . 'common/library/PrizeService.php';
    
    $prizeService = new \app\common\library\PrizeService();
    
    $params = [
        'sort' => 'id',
        'order' => 'desc',
        'offset' => 0,
        'limit' => 10,
        'filter' => [],
        'op' => []
    ];
    
    echo "调用PrizeService::getPrizeList...\n";
    $result = $prizeService->getPrizeList($params, 1);
    
    echo "PrizeService返回结果:\n";
    echo "Code: " . ($result['code'] ?? 'null') . "\n";
    echo "Message: " . ($result['msg'] ?? 'null') . "\n";
    echo "Total: " . ($result['data']['total'] ?? 'null') . "\n";
    echo "Rows count: " . (isset($result['data']['rows']) ? count($result['data']['rows']) : 'null') . "\n";
    
    if (isset($result['data']['rows']) && count($result['data']['rows']) > 0) {
        echo "\n前3个奖品:\n";
        for ($i = 0; $i < min(3, count($result['data']['rows'])); $i++) {
            $prize = $result['data']['rows'][$i];
            echo "ID: " . ($prize['id'] ?? 'null') . 
                 ", 名称: " . ($prize['prize_name'] ?? 'null') . 
                 ", 状态: " . ($prize['status'] ?? 'null') . "\n";
        }
    }
    
    echo "\n=== JSON响应格式 ===\n";
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
}