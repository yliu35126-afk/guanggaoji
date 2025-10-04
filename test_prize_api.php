<?php
// 测试Prize API响应
define('APP_PATH', __DIR__ . '/application/');

// 加载框架引导文件
require __DIR__ . '/thinkphp/base.php';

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

// 模拟请求参数
$_GET = [
    'sort' => 'id',
    'order' => 'desc',
    'offset' => '0',
    'limit' => '10',
    'filter' => '{}',
    'op' => '{}'
];

// 模拟POST请求（AJAX）
$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['HTTP_X_REQUESTED_WITH'] = 'XMLHttpRequest';

// 模拟session数据 - 设置为管理员
session_start();
$_SESSION['admin'] = [
    'id' => 1,
    'username' => 'admin',
    'nickname' => '管理员',
    'groups' => 'admin'
];

try {
    // 直接测试数据库查询
    echo "=== 直接数据库查询测试 ===\n";
    $count = Db::name('prize')->count();
    echo "数据库中奖品总数: $count\n";
    
    $prizes = Db::name('prize')->limit(5)->select();
    echo "前5个奖品:\n";
    foreach ($prizes as $prize) {
        echo "ID: {$prize['id']}, 名称: {$prize['prize_name']}, 状态: {$prize['status']}\n";
    }
    
    echo "\n=== 测试PrizeService ===\n";
    
    // 手动加载模型
    require_once APP_PATH . 'admin/model/Prize.php';
    require_once APP_PATH . 'admin/model/Admin.php';
    require_once APP_PATH . 'admin/model/Profitconfig.php';
    
    // 加载服务类
    require_once APP_PATH . 'common/library/PermissionService.php';
    require_once APP_PATH . 'common/library/PrizeService.php';
    
    $prizeService = new \app\common\library\PrizeService();
    
    // 模拟请求参数
    $params = [
        'sort' => 'id',
        'order' => 'desc',
        'offset' => 0,
        'limit' => 10,
        'filter' => [],
        'op' => []
    ];
    
    $result = $prizeService->getPrizeList($params, 1); // 传递管理员用户ID
    
    echo "PrizeService返回结果:\n";
    echo json_encode($result, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";
    
} catch (Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
    echo "文件: " . $e->getFile() . ":" . $e->getLine() . "\n";
    echo "堆栈: " . $e->getTraceAsString() . "\n";
}