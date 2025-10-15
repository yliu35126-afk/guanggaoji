<?php
// 使用框架数据库配置，恢复或重建 profit_config 表中ID=26的系统演示模板

// 加载ThinkPHP基础文件并设置数据库配置
require dirname(__DIR__) . '/../thinkphp/base.php';

// 读取应用数据库配置
$dbConfigFile = dirname(__DIR__) . '/../application/database.php';
if (!file_exists($dbConfigFile)) {
    echo "[ERROR] database.php not found: {$dbConfigFile}\n";
    exit(1);
}
$dbConfig = include $dbConfigFile;
\think\Db::setConfig($dbConfig);

try {
    $exists = \think\Db::name('profit_config')->where('id', 26)->find();
    if ($exists) {
        $deletetime = isset($exists['deletetime']) ? $exists['deletetime'] : null;
        if (!empty($deletetime)) {
            // 软删除：清空deletetime并启用，并校正默认金额
            \think\Db::name('profit_config')->where('id', 26)->update([
                'deletetime' => null,
                'status' => 1,
                'lottery_amount' => 0.01,
            ]);
            echo "[OK] Soft-deleted record restored: id=26\n";
        } else {
            echo "[OK] Record id=26 already exists and is visible.\n";
        }
    } else {
        // 不存在则重建一个最小演示模板
        $data = [
            'id' => 26,
            'config_name' => '系统演示模板',
            'lottery_amount' => 0.01,
            'config_data' => json_encode([
                'roles' => [],
                'prizes' => [
                    'supplier' => ['data' => []],
                    'merchant' => ['data' => []],
                ],
            ], JSON_UNESCAPED_UNICODE),
            'status' => 1,
        ];
        \think\Db::name('profit_config')->insert($data);
        echo "[OK] Record id=26 created with minimal defaults.\n";
    }
} catch (\Throwable $e) {
    echo "[ERROR] " . $e->getMessage() . "\n";
    exit(2);
}

exit(0);
?>