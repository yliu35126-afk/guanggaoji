<?php
header('Content-Type: text/html; charset=utf-8');

try {
    // 直接配置数据库连接参数（使用默认配置值）
    $dbConfig = [
        'hostname' => '127.0.0.1',
        'database' => 'tv923',
        'username' => 'root',
        'password' => '123456',
        'hostport' => '3306',
        'charset' => 'utf8mb4'
    ];
    
    echo "=== 数据库连接测试 ===\n";
    echo "数据库主机: " . $dbConfig['hostname'] . "\n";
    echo "数据库名称: " . $dbConfig['database'] . "\n";
    echo "用户名: " . $dbConfig['username'] . "\n";
    echo "字符集: " . $dbConfig['charset'] . "\n";
    echo "端口: " . $dbConfig['hostport'] . "\n\n";
    
    // 创建PDO连接
    $dsn = "mysql:host={$dbConfig['hostname']};port={$dbConfig['hostport']};dbname={$dbConfig['database']};charset={$dbConfig['charset']}";
    $pdo = new PDO($dsn, $dbConfig['username'], $dbConfig['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "✅ 数据库连接成功！\n\n";
    
    // 检查核心表是否存在
    $tables = ['fa_user', 'fa_device', 'fa_order', 'fa_prize'];
    echo "=== 核心表检查 ===\n";
    
    foreach ($tables as $table) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM information_schema.tables WHERE table_schema = ? AND table_name = ?");
        $stmt->execute([$dbConfig['database'], $table]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result['count'] > 0) {
            // 获取表记录数
            $countStmt = $pdo->prepare("SELECT COUNT(*) as records FROM `$table`");
            $countStmt->execute();
            $recordCount = $countStmt->fetch(PDO::FETCH_ASSOC);
            echo "✅ $table 表存在，记录数: " . $recordCount['records'] . "\n";
        } else {
            echo "❌ $table 表不存在\n";
        }
    }
    
    echo "\n=== 字符集检查 ===\n";
    $stmt = $pdo->query("SELECT @@character_set_database as charset, @@collation_database as collation");
    $charset = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "数据库字符集: " . $charset['charset'] . "\n";
    echo "数据库排序规则: " . $charset['collation'] . "\n";
    
    if ($charset['charset'] === 'utf8mb4') {
        echo "✅ 字符集配置正确\n";
    } else {
        echo "⚠️ 建议使用utf8mb4字符集\n";
    }
    
} catch (Exception $e) {
    echo "❌ 数据库连接失败: " . $e->getMessage() . "\n";
}
?>