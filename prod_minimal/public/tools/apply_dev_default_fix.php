<?php
// 修复 DEV_TEST_DEFAULT 设备绑定及奖品配置用于前端兜底展示
// 访问方式（HTTP）：http://127.0.0.1:8000/tools/apply_dev_default_fix.php
// 访问方式（CLI）：php public/tools/apply_dev_default_fix.php

require dirname(__DIR__) . '/../thinkphp/base.php';
$dbConfigFile = dirname(__DIR__) . '/../application/database.php';
if (!file_exists($dbConfigFile)) { echo "[ERROR] database.php not found: {$dbConfigFile}\n"; exit(1);} 
$dbConfig = include $dbConfigFile;
\think\Db::setConfig($dbConfig);

function hasColumn($table, $column){
    try {
        $rows = \think\Db::query("SHOW COLUMNS FROM {$table} LIKE '{$column}'");
        return !empty($rows);
    } catch (\Throwable $e) { return false; }
}

try {
    echo "[DB] 当前库：" . ($dbConfig['database'] ?? '') . "\n";

    // 1) 设备绑定供应商与默认配置
    $canUpdateDevice = hasColumn('fa_device', 'jiangpin_gongyingshang_ids') && hasColumn('fa_device', 'config_id') && hasColumn('fa_device', 'device_id');
    if ($canUpdateDevice) {
        $aff = \think\Db::execute("UPDATE fa_device SET jiangpin_gongyingshang_ids='[1]', config_id=26 WHERE device_id='DEV_TEST_DEFAULT'");
        echo "[DEVICE] 绑定结果：affected={$aff}\n";
    } else {
        echo "[WARN] fa_device 缺少必要字段，跳过设备绑定更新\n";
    }
    $dev = \think\Db::name('device')->where('device_id','DEV_TEST_DEFAULT')->find();
    if ($dev) {
        echo "[DEVICE] DEV_TEST_DEFAULT config_id=" . ($dev['config_id'] ?? 'NULL') . " 供应商IDs=" . ($dev['jiangpin_gongyingshang_ids'] ?? 'NULL') . "\n";
    } else {
        echo "[WARN] DEV_TEST_DEFAULT 设备不存在\n";
    }

    // 2) 修复奖品信息：为活动价=0.01的奖品补齐供应商并启用
    $canUpdatePrize = hasColumn('fa_prize','supplier_id') && hasColumn('fa_prize','activity_price') && hasColumn('fa_prize','status');
    if ($canUpdatePrize) {
        // 仅为缺失供应商的 0.01 奖品设置 supplier_id=1 并启用
        $aff2 = \think\Db::execute("UPDATE fa_prize SET supplier_id=1, status=1 WHERE activity_price=0.01 AND (supplier_id IS NULL OR supplier_id=0)");
        echo "[PRIZE] 更新结果：affected={$aff2}\n";
    } else {
        echo "[WARN] fa_prize 缺少必要字段（supplier_id/activity_price/status），跳过奖品更新\n";
    }
    $count001 = \think\Db::name('prize')->where('activity_price',0.01)->count();
    $count001Ready = \think\Db::name('prize')->where('activity_price',0.01)->where('supplier_id',1)->where('status',1)->count();
    echo "[PRIZE] 活动价=0.01 总数={$count001} 供应商=1且启用={$count001Ready}\n";

    echo "\n[OK] 修复脚本执行完成。";
} catch (\Throwable $e) {
    echo "[ERROR] 修复失败: " . $e->getMessage() . "\n";
    exit(1);
}