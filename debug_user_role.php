<?php
// 设置应用目录
define('APP_PATH', __DIR__ . '/application/');

// 加载框架引导文件
require __DIR__ . '/thinkphp/start.php';

// 检查用户A666666的角色
$userId = 'A666666';

// 查询用户信息
$user = \think\Db::name('admin')->where('username', $userId)->find();
if (!$user) {
    echo "用户 {$userId} 不存在\n";
    exit;
}

echo "=== 用户信息 ===\n";
echo "ID: {$user['id']}\n";
echo "用户名: {$user['username']}\n";
echo "昵称: {$user['nickname']}\n";
echo "状态: {$user['status']}\n\n";

// 检查用户组
$groups = \think\Db::name('auth_group_access')->where('uid', $user['id'])->select();
echo "=== 用户组信息 ===\n";
foreach ($groups as $group) {
    $groupInfo = \think\Db::name('auth_group')->where('id', $group['group_id'])->find();
    echo "组ID: {$group['group_id']}, 组名: {$groupInfo['name']}\n";
}

// 使用PermissionService检查角色
echo "\n=== 角色检查 ===\n";
$isAdmin = \app\common\library\PermissionService::isAdmin($user['id']);
$isSupplier = \app\common\library\PermissionService::isSupplier($user['id']);
$isMerchant = \app\common\library\PermissionService::isMerchant($user['id']);

echo "是否管理员: " . ($isAdmin ? '是' : '否') . "\n";
echo "是否供应商: " . ($isSupplier ? '是' : '否') . "\n";
echo "是否商家: " . ($isMerchant ? '是' : '否') . "\n";

// 检查奖品数据权限
echo "\n=== 奖品数据权限测试 ===\n";
$prizeService = new \app\common\library\PrizeService();

// 模拟不同的查询参数
$testParams = [
    ['merchant_only' => 1],
    ['supplier_only' => 1],
    []
];

foreach ($testParams as $index => $params) {
    echo "\n--- 测试参数 " . ($index + 1) . ": " . json_encode($params) . " ---\n";
    try {
        $result = $prizeService->getPrizeList($params, $user['id']);
        echo "查询成功，返回 {$result['total']} 条记录\n";
        if ($result['total'] > 0) {
            echo "前3条记录:\n";
            foreach (array_slice($result['rows'], 0, 3) as $prize) {
                echo "  - ID: {$prize['id']}, 名称: {$prize['prize_name']}, 供应商ID: {$prize['supplier_user_id']}, 商家ID: {$prize['merchant_user_id']}\n";
            }
        }
    } catch (\Exception $e) {
        echo "查询失败: " . $e->getMessage() . "\n";
    }
}