<?php
// 检查奖品数据
try {
    $pdo = new PDO(
        "mysql:host=127.0.0.1;dbname=tv923;charset=utf8mb4", 
        'tv923', 
        '123456'
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    // 检查总数
    $stmt = $pdo->query('SELECT COUNT(*) FROM fa_prize');
    $total = $stmt->fetchColumn();
    echo "fa_prize表总记录数: $total\n";
    
    // 检查前5条记录
    $stmt = $pdo->query('SELECT id, prize_name, supplier_user_id, merchant_user_id, status FROM fa_prize LIMIT 5');
    $prizes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "前5条记录:\n";
    foreach ($prizes as $prize) {
        echo "ID: {$prize['id']}, 名称: {$prize['prize_name']}, 供应商ID: {$prize['supplier_user_id']}, 商家ID: {$prize['merchant_user_id']}, 状态: {$prize['status']}\n";
    }
    
    // 检查状态分布
    $stmt = $pdo->query('SELECT status, COUNT(*) as count FROM fa_prize GROUP BY status');
    $statusCounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "状态分布:\n";
    foreach ($statusCounts as $status) {
        echo "状态 {$status['status']}: {$status['count']} 条记录\n";
    }
    
    // 检查用户权限相关的数据
    $stmt = $pdo->query('SELECT supplier_user_id, merchant_user_id, COUNT(*) as count FROM fa_prize GROUP BY supplier_user_id, merchant_user_id');
    $userCounts = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "用户分布:\n";
    foreach ($userCounts as $user) {
        echo "供应商ID: {$user['supplier_user_id']}, 商家ID: {$user['merchant_user_id']}, 数量: {$user['count']}\n";
    }
    
} catch (Exception $e) {
    echo "数据库连接错误: " . $e->getMessage() . "\n";
}