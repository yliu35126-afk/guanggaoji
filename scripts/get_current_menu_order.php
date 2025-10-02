<?php
// 获取当前后台显示的菜单排序情况
echo "开始连接数据库...\n";
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=tv923;charset=utf8mb4', 'tv923', '123456');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "数据库连接成功\n";
    
    // 查询当前显示的顶级菜单，按权重排序
    $stmt = $pdo->query('SELECT id, name, title, weigh, status FROM fa_auth_rule WHERE pid=0 AND ismenu=1 AND status=1 ORDER BY weigh DESC');
    $visibleTopMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "\n当前后台显示的顶级菜单排序（按weigh权重从高到低）：\n";
    echo "=======================================================\n";
    
    if(empty($visibleTopMenus)) {
        echo "没有找到显示状态的顶级菜单！\n";
    } else {
        $index = 1;
        foreach($visibleTopMenus as $menu) {
            echo "{$index}. 【{$menu['title']}】 - Name: {$menu['name']}, Weight: {$menu['weigh']}, ID: {$menu['id']}\n";
            $index++;
        }
    }
    
    // 查询所有顶级菜单（包括隐藏的）
    echo "\n所有顶级菜单（包括隐藏的）：\n";
    echo "===============================\n";
    $stmt = $pdo->query('SELECT id, name, title, weigh, status FROM fa_auth_rule WHERE pid=0 AND ismenu=1 ORDER BY weigh DESC');
    $allTopMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach($allTopMenus as $menu) {
        $status = $menu['status'] == 1 ? '显示' : '隐藏';
        echo "【{$menu['title']}】 - Weight: {$menu['weigh']}, Status: {$status}, ID: {$menu['id']}\n";
    }
    
    // 检查是否有"设备管理管理"这样的重复标题
    echo "\n检查重复标题问题：\n";
    echo "==================\n";
    foreach($allTopMenus as $menu) {
        if(strpos($menu['title'], '管理管理') !== false) {
            echo "发现重复标题：【{$menu['title']}】 - ID: {$menu['id']}, Name: {$menu['name']}\n";
        }
    }
    
} catch(Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
?>