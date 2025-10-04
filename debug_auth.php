<?php
// 调试权限问题
$host = '127.0.0.1';
$port = 3306;
$dbname = 'tv923';
$username = 'tv923';
$password = '123456';

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== 检查奖品相关权限规则 ===\n\n";
    
    // 1. 查看所有奖品相关的权限规则
    $stmt = $pdo->prepare("SELECT id, name, title, type, status, pid FROM fa_auth_rule WHERE name LIKE '%prize%' OR title LIKE '%奖品%' ORDER BY id");
    $stmt->execute();
    $rules = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "现有奖品相关权限规则:\n";
    foreach ($rules as $rule) {
        echo "ID: {$rule['id']}, 名称: {$rule['name']}, 标题: {$rule['title']}, 父级: {$rule['pid']}, 状态: {$rule['status']}\n";
    }
    
    echo "\n=== 检查用户A666666的权限 ===\n";
    
    // 2. 检查用户的组权限
    $stmt = $pdo->prepare("
        SELECT ag.id, ag.name, ag.rules 
        FROM fa_auth_group_access aga 
        JOIN fa_auth_group ag ON aga.group_id = ag.id 
        WHERE aga.uid = 16
    ");
    $stmt->execute();
    $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($groups as $group) {
        echo "用户组: {$group['name']} (ID: {$group['id']})\n";
        echo "权限规则: {$group['rules']}\n";
        
        if ($group['rules'] != '*') {
            $ruleIds = explode(',', $group['rules']);
            echo "具体权限:\n";
            foreach ($rules as $rule) {
                if (in_array($rule['id'], $ruleIds)) {
                    echo "  ✓ {$rule['name']} - {$rule['title']}\n";
                }
            }
        } else {
            echo "  ✓ 超级管理员权限\n";
        }
        echo "\n";
    }
    
    echo "=== 检查可能缺失的权限规则 ===\n";
    
    // 3. 检查是否缺少特定的权限规则
    $expectedRules = [
        'prize/myprizes' => '我的奖品',
        'prize/supplier_prizes' => '供应商奖品',
        'prize/merchant_prizes' => '商家奖品'
    ];
    
    foreach ($expectedRules as $ruleName => $ruleTitle) {
        $found = false;
        foreach ($rules as $rule) {
            if ($rule['name'] == $ruleName) {
                $found = true;
                echo "✓ 找到权限规则: {$ruleName} - {$ruleTitle}\n";
                break;
            }
        }
        if (!$found) {
            echo "✗ 缺失权限规则: {$ruleName} - {$ruleTitle}\n";
        }
    }
    
} catch (PDOException $e) {
    echo "数据库连接错误: " . $e->getMessage() . "\n";
}
?>