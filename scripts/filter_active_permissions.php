<?php
/**
 * 过滤权限规则，只显示当前活跃菜单相关的权限
 */

// 数据库配置
$config = [
    'hostname' => '127.0.0.1',
    'database' => 'tv923',
    'username' => 'root',
    'password' => '123456',
    'charset' => 'utf8mb4'
];

try {
    echo "开始连接数据库...\n";
    $pdo = new PDO(
        "mysql:host={$config['hostname']};dbname={$config['database']};charset={$config['charset']}", 
        $config['username'], 
        $config['password']
    );
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "数据库连接成功\n\n";

    // 获取当前活跃的顶级菜单
    echo "获取当前活跃的顶级菜单：\n";
    echo "==========================================\n";
    $stmt = $pdo->query("
        SELECT id, name, title, status 
        FROM fa_auth_rule 
        WHERE pid = 0 AND ismenu = 1 AND status = 'normal'
        ORDER BY weigh DESC
    ");
    $activeTopMenus = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $activeMenuIds = [];
    foreach ($activeTopMenus as $menu) {
        echo "ID: {$menu['id']}, Name: {$menu['name']}, Title: {$menu['title']}\n";
        $activeMenuIds[] = $menu['id'];
    }
    
    // 获取这些顶级菜单的所有子菜单和权限
    echo "\n获取活跃菜单的子菜单和权限：\n";
    echo "==========================================\n";
    
    $allActiveIds = $activeMenuIds;
    
    // 递归获取所有子节点
    function getChildrenIds($pdo, $parentIds) {
        if (empty($parentIds)) return [];
        
        $placeholders = str_repeat('?,', count($parentIds) - 1) . '?';
        $stmt = $pdo->prepare("
            SELECT id, name, title, ismenu, status 
            FROM fa_auth_rule 
            WHERE pid IN ($placeholders) AND status = 'normal'
            ORDER BY weigh DESC, id ASC
        ");
        $stmt->execute($parentIds);
        $children = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $childIds = [];
        foreach ($children as $child) {
            $type = $child['ismenu'] ? '[菜单]' : '[权限]';
            echo "  {$type} ID: {$child['id']}, Name: {$child['name']}, Title: {$child['title']}\n";
            $childIds[] = $child['id'];
        }
        
        if (!empty($childIds)) {
            $grandChildIds = getChildrenIds($pdo, $childIds);
            $childIds = array_merge($childIds, $grandChildIds);
        }
        
        return $childIds;
    }
    
    $childrenIds = getChildrenIds($pdo, $activeMenuIds);
    $allActiveIds = array_merge($allActiveIds, $childrenIds);
    
    echo "\n活跃权限规则统计：\n";
    echo "==========================================\n";
    echo "活跃顶级菜单数量: " . count($activeMenuIds) . "\n";
    echo "活跃子权限数量: " . count($childrenIds) . "\n";
    echo "总活跃权限数量: " . count($allActiveIds) . "\n";
    
    // 检查隐藏的权限规则
    echo "\n检查隐藏的权限规则：\n";
    echo "==========================================\n";
    $stmt = $pdo->query("
        SELECT id, name, title, ismenu, status 
        FROM fa_auth_rule 
        WHERE status != 'normal'
        ORDER BY ismenu DESC, id ASC
    ");
    $hiddenRules = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    if (empty($hiddenRules)) {
        echo "没有发现隐藏的权限规则\n";
    } else {
        foreach ($hiddenRules as $rule) {
            $type = $rule['ismenu'] ? '[菜单]' : '[权限]';
            echo "{$type}[{$rule['status']}] ID: {$rule['id']}, Name: {$rule['name']}, Title: {$rule['title']}\n";
        }
    }
    
    // 建议的权限过滤方案
    echo "\n建议的权限过滤方案：\n";
    echo "==========================================\n";
    echo "1. 在角色组权限树生成时，只显示 status='normal' 的权限规则\n";
    echo "2. 过滤掉孤立的权限节点（父菜单被隐藏的子权限）\n";
    echo "3. 保持权限树的层级结构完整性\n";
    
    // 生成活跃权限ID列表（用于代码修改参考）
    echo "\n活跃权限ID列表（前20个）：\n";
    echo "==========================================\n";
    $activeIdsList = array_slice($allActiveIds, 0, 20);
    echo implode(', ', $activeIdsList) . "\n";
    if (count($allActiveIds) > 20) {
        echo "... 还有 " . (count($allActiveIds) - 20) . " 个权限ID\n";
    }

} catch (PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage() . "\n";
    exit(1);
}