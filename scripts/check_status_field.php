<?php
// 检查status字段的数据类型和当前值
echo "开始连接数据库...\n";
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=tv923;charset=utf8mb4', 'tv923', '123456');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "数据库连接成功\n";
    
    // 检查表结构
    $stmt = $pdo->query('DESCRIBE fa_auth_rule');
    $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "\nfa_auth_rule表的status字段信息：\n";
    foreach($columns as $col) {
        if($col['Field'] == 'status') {
            echo "字段名: {$col['Field']}\n";
            echo "数据类型: {$col['Type']}\n";
            echo "是否为空: {$col['Null']}\n";
            echo "默认值: {$col['Default']}\n";
            break;
        }
    }
    
    // 检查当前status值
    $stmt = $pdo->query('SELECT DISTINCT status FROM fa_auth_rule WHERE pid=0 AND ismenu=1');
    $statuses = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "\n当前顶级菜单的status值: " . implode(', ', $statuses) . "\n";
    
    // 查看具体的菜单状态
    $stmt = $pdo->query('SELECT id, name, title, status FROM fa_auth_rule WHERE pid=0 AND ismenu=1 ORDER BY weigh DESC');
    $menus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "\n具体菜单状态：\n";
    foreach($menus as $menu) {
        echo "ID: {$menu['id']}, Title: {$menu['title']}, Status: '{$menu['status']}'\n";
    }
    
} catch(Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
?>