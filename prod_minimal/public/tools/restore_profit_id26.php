<?php
/**
 * 一次性修复脚本：恢复ID=26的分润配置
 * 执行后可删除此文件
 */

try {
    // 直接使用MySQL连接
    $host = 'localhost';
    $dbname = '202510042239';
    $username = '202510042239';
    $password = '202510042239';
    $charset = 'utf8mb4';
    
    $dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    
    echo "数据库连接成功\n";
    
    // 检查ID=26是否已存在（包含软删除记录）
    $stmt = $pdo->prepare("SELECT * FROM fa_profit_config WHERE id = 26 LIMIT 1");
    $stmt->execute();
    $exists = $stmt->fetch();
    
    if ($exists) {
        $now = time();
        $wasSoftDeleted = isset($exists['deletetime']) && !empty($exists['deletetime']);
        if ($wasSoftDeleted) {
            // 软删除恢复
            $sql = "UPDATE fa_profit_config SET deletetime = NULL, status = 1, lottery_amount = 0.01, updatetime = :updatetime WHERE id = 26";
            $stmt = $pdo->prepare($sql);
            $stmt->execute([':updatetime' => $now]);
            echo "ID=26记录存在但被软删除，已恢复显示\n";
        } else {
            // 已存在且未被软删除，确保启用状态
            if (isset($exists['status']) && (int)$exists['status'] !== 1) {
                $sql = "UPDATE fa_profit_config SET status = 1, lottery_amount = 0.01, updatetime = :updatetime WHERE id = 26";
                $stmt = $pdo->prepare($sql);
                $stmt->execute([':updatetime' => $now]);
                echo "ID=26已存在，已重置为启用状态\n";
            } else {
                echo "ID=26已存在，状态正常，无需插入\n";
            }
        }
        // 展示当前记录
        $stmt = $pdo->prepare("SELECT id, config_name, lottery_amount, status, deletetime FROM fa_profit_config WHERE id = 26 LIMIT 1");
        $stmt->execute();
        $row = $stmt->fetch();
        echo "当前记录：\n";
        echo "ID: " . ($row['id'] ?? 'N/A') . "\n";
        echo "配置名称: " . ($row['config_name'] ?? 'N/A') . "\n";
        echo "抽奖金额: " . ($row['lottery_amount'] ?? 'N/A') . "\n";
        echo "状态: " . ($row['status'] ?? 'N/A') . "\n";
        echo "删除时间: " . (($row['deletetime'] ?? '') ? $row['deletetime'] : 'NULL') . "\n";
    } else {
        // 插入新记录
        $now = time();
        $configData = json_encode([
            'isDefault' => false,
            'roles' => [],
            'prizes' => [
                'supplier' => ['data' => []],
                'merchant' => ['data' => []],
            ],
        ], JSON_UNESCAPED_UNICODE);
        
        $sql = "INSERT INTO fa_profit_config (id, config_name, lottery_amount, config_data, status, createtime, updatetime) 
                VALUES (26, '系统演示模板', 0.01, :config_data, 1, :createtime, :updatetime)";
        
        $stmt = $pdo->prepare($sql);
        $result = $stmt->execute([
            ':config_data' => $configData,
            ':createtime' => $now,
            ':updatetime' => $now
        ]);
        
        if ($result) {
            echo "ID=26插入成功\n";
            echo "插入数据：\n";
            echo "ID: 26\n";
            echo "配置名称: 系统演示模板\n";
            echo "抽奖金额: 0.01\n";
            echo "状态: 1\n";
            echo "创建时间: " . date('Y-m-d H:i:s', $now) . "\n";
        } else {
            echo "ID=26插入失败\n";
        }
    }
    
} catch (PDOException $e) {
    echo "数据库操作失败: " . $e->getMessage() . "\n";
} catch (\Throwable $e) {
    echo "操作失败: " . $e->getMessage() . "\n";
    echo "错误文件: " . $e->getFile() . "\n";
    echo "错误行号: " . $e->getLine() . "\n";
}