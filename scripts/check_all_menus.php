<?php
// 查询所有菜单项，识别英文菜单和重复标题问题
echo "开始连接数据库...\n";
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=tv923;charset=utf8mb4', 'tv923', '123456');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "数据库连接成功\n";
    
    $stmt = $pdo->query('SELECT id, name, title, pid, ismenu, status, weigh FROM fa_auth_rule WHERE ismenu=1 ORDER BY pid, weigh DESC');
    $menus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "所有菜单项：\n";
    echo "===========================================\n";
    
    $topMenus = [];
    $subMenus = [];
    
    foreach($menus as $menu) {
        if($menu['pid'] == 0) {
            $topMenus[] = $menu;
        } else {
            $subMenus[] = $menu;
        }
    }
    
    echo "顶级菜单：\n";
    foreach($topMenus as $menu) {
        $status = $menu['status'] == 1 ? '显示' : '隐藏';
        echo "ID: {$menu['id']}, Name: {$menu['name']}, Title: {$menu['title']}, Weight: {$menu['weigh']}, Status: {$status}\n";
    }
    
    echo "\n子级菜单：\n";
    foreach($subMenus as $menu) {
        $status = $menu['status'] == 1 ? '显示' : '隐藏';
        echo "ID: {$menu['id']}, Name: {$menu['name']}, Title: {$menu['title']}, PID: {$menu['pid']}, Weight: {$menu['weigh']}, Status: {$status}\n";
    }
    
    // 检查英文标题
    echo "\n检查英文标题：\n";
    foreach($menus as $menu) {
        if(preg_match('/^[a-zA-Z\s]+$/', $menu['title'])) {
            echo "发现英文标题 - ID: {$menu['id']}, Name: {$menu['name']}, Title: {$menu['title']}\n";
        }
    }
    
    // 检查重复或异常标题
    echo "\n检查异常标题：\n";
    foreach($menus as $menu) {
        if(strpos($menu['title'], '管理管理') !== false) {
            echo "发现重复标题 - ID: {$menu['id']}, Name: {$menu['name']}, Title: {$menu['title']}\n";
        }
    }
    
} catch(Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
?>