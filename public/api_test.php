<?php
/**
 * 最简单的API测试 - 直接模拟API响应
 */

header('Content-Type: application/json; charset=utf-8');

// 模拟设备分润配置API响应
$device_id = $_GET['device_id'] ?? 'DEV_107E8AF6ABC78E5B';

$response = [
    'code' => 1,
    'msg' => '获取成功',
    'time' => time(),
    'data' => [
        'device_id' => $device_id,
        'lottery_amounts' => [0.01, 29.90, 39.90, 49.90, 59.90]
    ]
];

echo json_encode($response, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
?>