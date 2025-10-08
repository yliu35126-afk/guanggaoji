<?php
// 修复设备分润配置问题
header('Content-Type: text/plain; charset=utf-8');

try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=202510042239;charset=utf8mb4', '202510042239', '202510042239');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    $deviceId = 'DEV_D10CC325258AF761';
    $configId = 5;
    
    echo "🔧 修复设备配置: {$deviceId}\n";
    
    // 1. 检查设备是否存在
    $stmt = $pdo->prepare('SELECT device_id, profit_config_ids FROM fa_device WHERE device_id = ?');
    $stmt->execute([$deviceId]);
    $device = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$device) {
        echo "❌ 设备不存在，需要先注册设备\n";
        
        // 创建设备记录
        $insertStmt = $pdo->prepare('INSERT INTO fa_device (device_id, profit_config_ids, createtime, updatetime) VALUES (?, ?, ?, ?)');
        $currentTime = time();
        $configIdsJson = json_encode([$configId]);
        $insertStmt->execute([$deviceId, $configIdsJson, $currentTime, $currentTime]);
        
        echo "✅ 设备创建成功，已绑定分润配置ID: {$configId}\n";
    } else {
        echo "✅ 设备存在\n";
        echo "当前分润配置: " . ($device['profit_config_ids'] ?: 'null') . "\n";
        
        // 2. 检查是否已绑定配置ID 5
        $currentConfigs = [];
        if (!empty($device['profit_config_ids'])) {
            $currentConfigs = json_decode($device['profit_config_ids'], true) ?: [];
        }
        
        if (!in_array($configId, $currentConfigs)) {
            $currentConfigs[] = $configId;
            $newConfigJson = json_encode($currentConfigs);
            
            $updateStmt = $pdo->prepare('UPDATE fa_device SET profit_config_ids = ?, updatetime = ? WHERE device_id = ?');
            $updateStmt->execute([$newConfigJson, time(), $deviceId]);
            
            echo "✅ 已添加分润配置ID: {$configId}\n";
            echo "新的配置: {$newConfigJson}\n";
        } else {
            echo "✅ 配置ID {$configId} 已存在\n";
        }
    }
    
    // 3. 验证分润配置是否存在
    $configStmt = $pdo->prepare('SELECT id, config_name, lottery_amount, status FROM fa_profit_config WHERE id = ?');
    $configStmt->execute([$configId]);
    $config = $configStmt->fetch(PDO::FETCH_ASSOC);
    
    if ($config) {
        echo "✅ 分润配置存在: " . json_encode($config, JSON_UNESCAPED_UNICODE) . "\n";
    } else {
        echo "❌ 分润配置ID {$configId} 不存在\n";
    }
    
} catch (PDOException $e) {
    echo "❌ 数据库错误: " . $e->getMessage() . "\n";
    exit(1);
}
?>