<?php
// 测试数据库连接和查询设备数据
$host = '127.0.0.1';
$dbname = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "数据库连接成功！\n\n";
    
    // 查询设备表前5条记录
    echo "=== fa_device 表前5条记录 ===\n";
    $stmt = $pdo->query("SELECT id, device_id, merchant FROM fa_device LIMIT 5");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "ID: {$row['id']}, Device ID: {$row['device_id']}, Merchant: {$row['merchant']}\n";
    }
    
    echo "\n=== fa_profit_config 表结构 ===\n";
    $stmt = $pdo->query("DESCRIBE fa_profit_config");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "Field: {$row['Field']}, Type: {$row['Type']}\n";
    }
    
    echo "\n=== fa_profit_config 表前5条记录 ===\n";
    $stmt = $pdo->query("SELECT * FROM fa_profit_config LIMIT 5");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        echo "Record: " . json_encode($row, JSON_UNESCAPED_UNICODE) . "\n";
    }
    
} catch (PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage() . "\n";
}
?>