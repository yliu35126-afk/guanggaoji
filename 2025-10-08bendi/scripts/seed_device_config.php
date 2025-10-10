<?php
// 绑定设备的分润配置并设置为调试设备
require __DIR__ . '/../thinkphp/base.php';

use think\Db;

try {
    $deviceId = '1';
    $configIds = [5];

    $device = Db::name('device')->where('device_id', $deviceId)->find();
    if (!$device) {
        // 如果设备不存在，直接创建
        Db::name('device')->insert([
            'device_id' => $deviceId,
            'profit_config_ids' => json_encode($configIds, JSON_UNESCAPED_UNICODE),
            'is_debug' => 1,
            'createtime' => time(),
            'updatetime' => time(),
        ]);
        echo "Inserted device with debug and config_ids=[5]\n";
    } else {
        // 更新为调试设备并绑定分润配置
        Db::name('device')->where('device_id', $deviceId)->update([
            'profit_config_ids' => json_encode($configIds, JSON_UNESCAPED_UNICODE),
            'is_debug' => 1,
            'updatetime' => time(),
        ]);
        echo "Updated device to debug with config_ids=[5]\n";
    }

    echo "Done.\n";
} catch (\Exception $e) {
    echo "Error: " . $e->getMessage() . "\n";
}