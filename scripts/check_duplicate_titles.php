<?php
// 检查重复标题问题
echo "开始连接数据库...\n";
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=tv923;charset=utf8mb4', 'tv923', '123456');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "数据库连接成功\n";
    
    // 检查是否有"管理管理"这样的重复标题
    $stmt = $pdo->query('SELECT id, name, title FROM fa_auth_rule WHERE title LIKE "%管理管理%" AND ismenu=1');
    $duplicates = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "\n检查重复标题问题：\n";
    if(empty($duplicates)) {
        echo "没有发现重复标题问题\n";
    } else {
        echo "发现以下重复标题：\n";
        foreach($duplicates as $menu) {
            echo "ID: {$menu['id']}, Name: {$menu['name']}, Title: {$menu['title']}\n";
        }
    }
    
    // 显示当前的最终菜单排序
    echo "\n当前后台菜单的最终排序：\n";
    echo "==========================\n";
    $stmt = $pdo->query("SELECT id, name, title, weigh FROM fa_auth_rule WHERE pid=0 AND ismenu=1 AND status='normal' ORDER BY weigh DESC");
    $topMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $index = 1;
    foreach($topMenus as $menu) {
        echo "{$index}. 【{$menu['title']}】 - Weight: {$menu['weigh']}, Name: {$menu['name']}\n";
        $index++;
    }
    
} catch(Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
?>