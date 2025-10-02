<?php
// 显示被隐藏的顶级菜单
echo "开始连接数据库...\n";
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=tv923;charset=utf8mb4', 'tv923', '123456');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "数据库连接成功\n";
    
    // 显示所有被隐藏的顶级菜单 - status字段是varchar类型，'normal'表示显示
    $stmt = $pdo->prepare("UPDATE fa_auth_rule SET status = 'normal' WHERE pid = 0 AND ismenu = 1 AND (status = 'hidden' OR status = '' OR status IS NULL)");
    $result = $stmt->execute();
    
    if($result) {
        $affectedRows = $stmt->rowCount();
        echo "成功显示了 {$affectedRows} 个隐藏的顶级菜单\n";
        
        // 查询更新后的菜单状态
        $stmt = $pdo->query("SELECT id, name, title, weigh, status FROM fa_auth_rule WHERE pid=0 AND ismenu=1 ORDER BY weigh DESC");
        $menus = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo "\n更新后的顶级菜单状态：\n";
        echo "========================\n";
        $index = 1;
        foreach($menus as $menu) {
            $status = $menu['status'] == 'normal' ? '显示' : '隐藏';
            echo "{$index}. 【{$menu['title']}】 - Weight: {$menu['weigh']}, Status: {$status}, ID: {$menu['id']}\n";
            $index++;
        }
    } else {
        echo "更新菜单状态失败\n";
    }
    
} catch(Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
?>