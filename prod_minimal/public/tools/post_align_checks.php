<?php
// 数据库对齐后的关键校验项输出（可 CLI / HTTP 调用）
// 用法：php public/tools/post_align_checks.php --device_id=DEV_34F059C9F6D325DF

require dirname(__DIR__) . '/../thinkphp/base.php';
$dbConfigFile = dirname(__DIR__) . '/../application/database.php';
if (!file_exists($dbConfigFile)) { echo "[ERROR] database.php not found: {$dbConfigFile}\n"; exit(1);} 
$dbConfig = include $dbConfigFile;
\think\Db::setConfig($dbConfig);

function getArg($name, $default = null) {
    if (!empty($_SERVER['argv'])) {
        foreach ($_SERVER['argv'] as $arg) {
            if (strpos($arg, "--{$name}=") === 0) {
                return substr($arg, strlen("--{$name}="));
            }
        }
    }
    if (isset($_GET[$name])) return $_GET[$name];
    return $default;
}

$deviceId = getArg('device_id', 'DEV_34F059C9F6D325DF');

try {
    $dbName = $dbConfig['database'] ?? '';
    echo "[DB] 当前数据库：{$dbName}\n";

    // 检查 fa_prize 是否存在 deletetime 字段
    $colCheck = \think\Db::query("SHOW COLUMNS FROM fa_prize LIKE 'deletetime'");
    $hasDeletetime = !empty($colCheck);

    // 1) 奖品基础对齐：0.01 活动价且启用（以及可见性，如果支持）
    if ($hasDeletetime) {
        $sqlPrize = "SELECT 
            SUM(CASE WHEN activity_price=0.01 THEN 1 ELSE 0 END) AS price001_total,
            SUM(CASE WHEN activity_price=0.01 AND status=1 THEN 1 ELSE 0 END) AS price001_enabled,
            SUM(CASE WHEN activity_price=0.01 AND (deletetime IS NULL OR deletetime=0) THEN 1 ELSE 0 END) AS price001_not_deleted,
            SUM(CASE WHEN activity_price=0.01 AND status=1 AND (deletetime IS NULL OR deletetime=0) THEN 1 ELSE 0 END) AS price001_enabled_visible
            FROM fa_prize";
        $prizeStats = \think\Db::query($sqlPrize);
        $ps = $prizeStats[0] ?? [];
        echo "[PRIZE] 0.01 总数={$ps['price001_total']} 启用={$ps['price001_enabled']} 可见={$ps['price001_not_deleted']} 启用且可见={$ps['price001_enabled_visible']}\n";
    } else {
        $sqlPrize = "SELECT 
            SUM(CASE WHEN activity_price=0.01 THEN 1 ELSE 0 END) AS price001_total,
            SUM(CASE WHEN activity_price=0.01 AND status=1 THEN 1 ELSE 0 END) AS price001_enabled
            FROM fa_prize";
        $prizeStats = \think\Db::query($sqlPrize);
        $ps = $prizeStats[0] ?? [];
        echo "[PRIZE] 0.01 总数={$ps['price001_total']} 启用={$ps['price001_enabled']}（当前库无 deletetime 字段，忽略可见性统计）\n";
    }

    // 2) 设备绑定配置
    $dev = \think\Db::name('device')->where('device_id', $deviceId)->find();
    if ($dev) {
        echo "[DEVICE] {$deviceId} config_id=" . ($dev['config_id'] ?? 'NULL') . " status=" . ($dev['status'] ?? 'N/A') . "\n";
    } else {
        echo "[DEVICE] {$deviceId} 未找到\n";
    }

    // 3) 配置 26 存在性与可见性
    $pc26 = \think\Db::name('profit_config')->where('id', 26)->find();
    if ($pc26) {
        $deleted = $hasDeletetime && isset($pc26['deletetime']) && !empty($pc26['deletetime']);
        echo "[CONFIG] id=26 存在，状态=" . ($pc26['status'] ?? 'N/A') . " 删除标记=" . ($deleted ? 'YES' : 'NO') . " 金额=" . ($pc26['lottery_amount'] ?? 'N/A') . "\n";
    } else {
        echo "[CONFIG] id=26 不存在\n";
    }

    // 4) list_fenrun 关键过滤可能项提示（数据分布概览）
    $sqlSupplierMerchant = "SELECT 
        SUM(CASE WHEN supplier_id IS NULL OR supplier_id=0 THEN 1 ELSE 0 END) AS supplier_missing,
        SUM(CASE WHEN merchant_id IS NULL OR merchant_id=0 THEN 1 ELSE 0 END) AS merchant_missing,
        SUM(CASE WHEN supplier_id>0 THEN 1 ELSE 0 END) AS supplier_set,
        SUM(CASE WHEN merchant_id>0 THEN 1 ELSE 0 END) AS merchant_set
        FROM fa_prize WHERE activity_price=0.01";
    $sm = \think\Db::query($sqlSupplierMerchant);
    $sm0 = $sm[0] ?? [];
    echo "[PRIZE] 0.01 缺失 supplier={$sm0['supplier_missing']} merchant={$sm0['merchant_missing']} 已设置 supplier={$sm0['supplier_set']} merchant={$sm0['merchant_set']}\n";

    echo "\n[OK] 校验完成。\n";
} catch (\Throwable $e) {
    echo "[ERROR] 校验失败: " . $e->getMessage() . "\n";
    exit(1);
}