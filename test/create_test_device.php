<?php
/**
 * 创建测试设备数据
 * 解决集成测试中"设备不存在"的问题
 */

// 引入ThinkPHP框架
require_once __DIR__ . '/../think';

use think\Db;

try {
    echo "开始创建测试设备数据...\n";
    
    // 检查测试设备是否已存在
    $existingDevice = Db::name('device')->where('device_id', 'TEST001')->find();
    
    if ($existingDevice) {
        echo "测试设备 TEST001 已存在，更新设备信息...\n";
        
        // 更新设备信息
        $updateData = [
            'device_name' => '测试设备001',
            'install_location' => '测试地点',
            'merchant' => 'test_owner',
            'lottery_amount' => 1.00,
            'profit_config_ids' => '1,2,3',
            'status' => 1,
            'updatetime' => time()
        ];
        
        $result = Db::name('device')->where('device_id', 'TEST001')->update($updateData);
        
        if ($result) {
            echo "✓ 测试设备更新成功\n";
        } else {
            echo "✗ 测试设备更新失败\n";
        }
    } else {
        echo "创建新的测试设备 TEST001...\n";
        
        // 创建新设备
        $deviceData = [
            'device_id' => 'TEST001',
            'device_name' => '测试设备001',
            'install_location' => '测试地点',
            'merchant' => 'test_owner',
            'lottery_amount' => 1.00,
            'profit_config_ids' => '1,2,3',
            'qr_code' => 'https://example.com/qr/TEST001',
            'status' => 1,
            'createtime' => time(),
            'updatetime' => time()
        ];
        
        $result = Db::name('device')->insert($deviceData);
        
        if ($result) {
            echo "✓ 测试设备创建成功\n";
        } else {
            echo "✗ 测试设备创建失败\n";
        }
    }
    
    // 验证设备是否存在
    $device = Db::name('device')->where('device_id', 'TEST001')->find();
    if ($device) {
        echo "✓ 验证成功：测试设备 TEST001 已存在\n";
        echo "设备信息：\n";
        echo "- 设备ID: " . $device['device_id'] . "\n";
        echo "- 设备名称: " . $device['device_name'] . "\n";
        echo "- 安装位置: " . $device['install_location'] . "\n";
        echo "- 分润配置: " . $device['profit_config_ids'] . "\n";
        echo "- 状态: " . ($device['status'] == 1 ? '启用' : '禁用') . "\n";
    } else {
        echo "✗ 验证失败：测试设备不存在\n";
    }
    
    echo "\n测试设备数据创建完成！\n";
    
} catch (Exception $e) {
    echo "错误：" . $e->getMessage() . "\n";
    echo "请检查数据库连接和表结构\n";
}