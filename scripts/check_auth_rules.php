<?php
// 检查权限规则数据的完整性和层级关系
echo "开始连接数据库...\n";
try {
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=tv923;charset=utf8mb4', 'tv923', '123456');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "数据库连接成功\n";
    
    // 查询所有权限规则
    $stmt = $pdo->query("SELECT id, pid, name, title, ismenu, status, weigh FROM fa_auth_rule ORDER BY pid, weigh DESC, id ASC");
    $rules = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "\n权限规则统计：\n";
    echo "==========================================\n";
    echo "总权限规则数量: " . count($rules) . "\n";
    
    // 统计菜单和非菜单规则
    $menuRules = array_filter($rules, function($rule) { return $rule['ismenu'] == 1; });
    $nonMenuRules = array_filter($rules, function($rule) { return $rule['ismenu'] == 0; });
    
    echo "菜单规则数量: " . count($menuRules) . "\n";
    echo "非菜单规则数量: " . count($nonMenuRules) . "\n";
    
    // 统计状态
    $normalRules = array_filter($rules, function($rule) { return $rule['status'] == 'normal'; });
    $hiddenRules = array_filter($rules, function($rule) { return $rule['status'] == 'hidden' || $rule['status'] == ''; });
    
    echo "正常状态规则: " . count($normalRules) . "\n";
    echo "隐藏状态规则: " . count($hiddenRules) . "\n";
    
    // 检查顶级菜单
    echo "\n顶级菜单规则 (pid=0, ismenu=1)：\n";
    echo "==========================================\n";
    $topMenus = array_filter($rules, function($rule) { 
        return $rule['pid'] == 0 && $rule['ismenu'] == 1; 
    });
    
    foreach($topMenus as $menu) {
        $status = $menu['status'] == 'normal' ? '正常' : '隐藏';
        echo "ID: {$menu['id']}, Name: {$menu['name']}, Title: {$menu['title']}, Weight: {$menu['weigh']}, Status: {$status}\n";
    }
    
    // 检查子菜单
    echo "\n子菜单规则 (pid>0, ismenu=1)：\n";
    echo "==========================================\n";
    $subMenus = array_filter($rules, function($rule) { 
        return $rule['pid'] > 0 && $rule['ismenu'] == 1; 
    });
    
    foreach($subMenus as $menu) {
        $status = $menu['status'] == 'normal' ? '正常' : '隐藏';
        echo "ID: {$menu['id']}, PID: {$menu['pid']}, Name: {$menu['name']}, Title: {$menu['title']}, Weight: {$menu['weigh']}, Status: {$status}\n";
    }
    
    // 检查权限节点（非菜单）
    echo "\n权限节点 (ismenu=0)：\n";
    echo "==========================================\n";
    $permissionNodes = array_filter($rules, function($rule) { 
        return $rule['ismenu'] == 0; 
    });
    
    foreach($permissionNodes as $node) {
        $status = $node['status'] == 'normal' ? '正常' : '隐藏';
        echo "ID: {$node['id']}, PID: {$node['pid']}, Name: {$node['name']}, Title: {$node['title']}, Status: {$status}\n";
    }
    
    // 检查孤儿节点（父节点不存在的子节点）
    echo "\n检查孤儿节点：\n";
    echo "==========================================\n";
    $allIds = array_column($rules, 'id');
    $orphanNodes = [];
    
    foreach($rules as $rule) {
        if($rule['pid'] > 0 && !in_array($rule['pid'], $allIds)) {
            $orphanNodes[] = $rule;
        }
    }
    
    if(empty($orphanNodes)) {
        echo "没有发现孤儿节点\n";
    } else {
        echo "发现孤儿节点：\n";
        foreach($orphanNodes as $node) {
            echo "ID: {$node['id']}, PID: {$node['pid']}, Name: {$node['name']}, Title: {$node['title']}\n";
        }
    }
    
    // 检查权限树的完整性
    echo "\n权限树结构检查：\n";
    echo "==========================================\n";
    
    // 构建树形结构
    $tree = [];
    $nodeMap = [];
    
    // 先建立节点映射
    foreach($rules as $rule) {
        $nodeMap[$rule['id']] = $rule;
        $nodeMap[$rule['id']]['children'] = [];
    }
    
    // 构建树形结构
    foreach($rules as $rule) {
        if($rule['pid'] == 0) {
            $tree[] = &$nodeMap[$rule['id']];
        } else {
            if(isset($nodeMap[$rule['pid']])) {
                $nodeMap[$rule['pid']]['children'][] = &$nodeMap[$rule['id']];
            }
        }
    }
    
    // 显示树形结构
    function displayTree($nodes, $level = 0) {
        foreach($nodes as $node) {
            $indent = str_repeat('  ', $level);
            $menuType = $node['ismenu'] == 1 ? '[菜单]' : '[权限]';
            $status = $node['status'] == 'normal' ? '[正常]' : '[隐藏]';
            echo "{$indent}{$menuType}{$status} {$node['title']} (ID:{$node['id']}, Name:{$node['name']})\n";
            
            if(!empty($node['children'])) {
                displayTree($node['children'], $level + 1);
            }
        }
    }
    
    displayTree($tree);
    
} catch(Exception $e) {
    echo "错误: " . $e->getMessage() . "\n";
}
?>