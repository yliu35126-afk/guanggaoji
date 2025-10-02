<?php
/**
 * 测试角色组权限树接口返回数据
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

    // 模拟roletree接口的逻辑
    echo "模拟roletree接口调用：\n";
    echo "==========================================\n";
    
    // 获取角色组信息
    $pid = 0; // 父级角色组ID，0表示顶级
    $id = null; // 当前编辑的角色组ID，null表示新增
    
    echo "参数: pid={$pid}, id=" . ($id ? $id : 'null') . "\n\n";
    
    // 获取父级角色组
    $parentGroupModel = null;
    if ($pid > 0) {
        $stmt = $pdo->prepare("SELECT * FROM fa_auth_group WHERE id = ?");
        $stmt->execute([$pid]);
        $parentGroupModel = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        // 如果pid=0，创建一个虚拟的超级管理员组
        $parentGroupModel = [
            'id' => 0,
            'rules' => '*'
        ];
    }
    
    if (!$parentGroupModel) {
        echo "错误：找不到父级角色组\n";
        exit(1);
    }
    
    echo "父级角色组信息：\n";
    echo "ID: {$parentGroupModel['id']}\n";
    echo "Rules: {$parentGroupModel['rules']}\n\n";
    
    // 获取当前角色组
    $currentGroupModel = null;
    if ($id) {
        $stmt = $pdo->prepare("SELECT * FROM fa_auth_group WHERE id = ?");
        $stmt->execute([$id]);
        $currentGroupModel = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    // 获取所有正常状态的权限规则
    echo "获取权限规则列表：\n";
    echo "==========================================\n";
    $stmt = $pdo->query("
        SELECT id, pid, name, title, ismenu, status 
        FROM fa_auth_rule 
        WHERE status = 'normal' 
        ORDER BY weigh DESC, id ASC
    ");
    $ruleList = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "总权限规则数量: " . count($ruleList) . "\n";
    
    // 获取父级权限规则
    $parentRuleList = [];
    if ($parentGroupModel['rules'] === '*') {
        $parentRuleList = $ruleList;
        echo "父级拥有所有权限（超级管理员）\n";
    } else {
        $parentRuleIds = explode(',', $parentGroupModel['rules']);
        foreach ($ruleList as $rule) {
            if (in_array($rule['id'], $parentRuleIds)) {
                $parentRuleList[] = $rule;
            }
        }
        echo "父级权限规则数量: " . count($parentRuleList) . "\n";
    }
    
    // 构建权限树结构
    echo "\n构建权限树结构：\n";
    echo "==========================================\n";
    
    // 简化的树结构构建
    function buildTree($rules, $pid = 0) {
        $tree = [];
        foreach ($rules as $rule) {
            if ($rule['pid'] == $pid) {
                $children = buildTree($rules, $rule['id']);
                if (!empty($children)) {
                    $rule['children'] = $children;
                }
                $tree[] = $rule;
            }
        }
        return $tree;
    }
    
    $treeData = buildTree($parentRuleList);
    
    // 转换为jstree格式
    function convertToJsTree($nodes, $currentRuleIds = []) {
        $jsTreeData = [];
        foreach ($nodes as $node) {
            $hasChildren = isset($node['children']) && !empty($node['children']);
            $selected = in_array($node['id'], $currentRuleIds) && !$hasChildren;
            
            $jsTreeNode = [
                'id' => $node['id'],
                'parent' => $node['pid'] ? $node['pid'] : '#',
                'text' => $node['title'],
                'type' => 'menu',
                'state' => ['selected' => $selected]
            ];
            
            $jsTreeData[] = $jsTreeNode;
            
            if ($hasChildren) {
                $childNodes = convertToJsTree($node['children'], $currentRuleIds);
                $jsTreeData = array_merge($jsTreeData, $childNodes);
            }
        }
        return $jsTreeData;
    }
    
    $currentRuleIds = $currentGroupModel ? explode(',', $currentGroupModel['rules']) : [];
    $jsTreeData = convertToJsTree($treeData, $currentRuleIds);
    
    echo "生成的jstree数据节点数量: " . count($jsTreeData) . "\n\n";
    
    // 显示前10个节点作为示例
    echo "前10个权限树节点：\n";
    echo "==========================================\n";
    foreach (array_slice($jsTreeData, 0, 10) as $i => $node) {
        $selected = $node['state']['selected'] ? '[已选中]' : '[未选中]';
        echo ($i + 1) . ". {$selected} ID:{$node['id']}, Parent:{$node['parent']}, Text:{$node['text']}\n";
    }
    
    if (count($jsTreeData) > 10) {
        echo "... 还有 " . (count($jsTreeData) - 10) . " 个节点\n";
    }
    
    // 检查是否有数据
    if (empty($jsTreeData)) {
        echo "\n⚠️  警告：权限树数据为空！\n";
        echo "可能的原因：\n";
        echo "1. 没有正常状态的权限规则\n";
        echo "2. 父级角色组没有任何权限\n";
        echo "3. 权限规则的层级关系有问题\n";
    } else {
        echo "\n✅ 权限树数据生成成功\n";
    }
    
    // 输出JSON格式（用于调试）
    echo "\n完整JSON数据（前5个节点）：\n";
    echo "==========================================\n";
    echo json_encode(array_slice($jsTreeData, 0, 5), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";

} catch (PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage() . "\n";
    exit(1);
} catch (Exception $e) {
    echo "执行错误: " . $e->getMessage() . "\n";
    exit(1);
}