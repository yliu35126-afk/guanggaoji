<?php
// 将所有英文菜单标题替换为对应的中文标题
echo "开始连接数据库...\n";
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=202510042239;charset=utf8mb4', '202510042239', '202510042239');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "数据库连接成功\n";
    
    // 英文到中文的映射
    $englishToChinese = [
        'Config' => '系统配置',
        'Attachment' => '附件管理',
        'Profile' => '个人资料',
        'Admin' => '管理员管理',
        'Admin log' => '管理员日志',
        'Group' => '角色组',
        'Rule' => '菜单规则',
        'User' => '会员管理',
        'User group' => '会员分组',
        'User rule' => '会员规则'
    ];
    
    echo "\n开始更新英文菜单标题...\n";
    $updatedCount = 0;
    
    foreach($englishToChinese as $english => $chinese) {
        $stmt = $pdo->prepare("UPDATE fa_auth_rule SET title = ? WHERE title = ? AND ismenu = 1");
        $result = $stmt->execute([$chinese, $english]);
        
        if($result && $stmt->rowCount() > 0) {
            echo "更新: '{$english}' -> '{$chinese}' (影响 {$stmt->rowCount()} 条记录)\n";
            $updatedCount += $stmt->rowCount();
        }
    }
    
    echo "\n总共更新了 {$updatedCount} 个菜单标题\n";
    
    // 检查是否还有英文标题
    echo "\n检查剩余的英文标题：\n";
    $stmt = $pdo->query("SELECT id, name, title FROM fa_auth_rule WHERE ismenu=1 AND title REGEXP '^[a-zA-Z ]+$'");
    $englishMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if(empty($englishMenus)) {
        echo "没有发现剩余的英文标题\n";
    } else {
        echo "发现以下英文标题需要手动处理：\n";
        foreach($englishMenus as $menu) {
            echo "ID: {$menu['id']}, Name: {$menu['name']}, Title: {$menu['title']}\n";
        }
    }
    
    // 显示更新后的所有菜单
    echo "\n更新后的所有菜单：\n";
    echo "==================\n";
    $stmt = $pdo->query("SELECT id, name, title, pid FROM fa_auth_rule WHERE ismenu=1 ORDER BY pid, weigh DESC");
    $allMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach($allMenus as $menu) {
        $level = $menu['pid'] == 0 ? '顶级' : '子级';
        echo "{$level}: 【{$menu['title']}】 - Name: {$menu['name']}, ID: {$menu['id']}\n";
    }
    
} catch(Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
?>