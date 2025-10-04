<?php
// 直接连接数据库检查用户权限
$host = '127.0.0.1';
$port = 3306;
$dbname = 'tv923';
$username = 'tv923';
$password = '123456';

try {
    $pdo = new PDO("mysql:host=$host;port=$port;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== 检查用户A666666的权限配置 ===\n\n";
    
    // 1. 查找用户信息
    $stmt = $pdo->prepare("SELECT id, username, nickname, status FROM fa_admin WHERE username = ?");
    $stmt->execute(['A666666']);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$user) {
        echo "用户A666666不存在\n";
        exit;
    }
    
    echo "用户信息:\n";
    echo "ID: {$user['id']}, 用户名: {$user['username']}, 昵称: {$user['nickname']}, 状态: {$user['status']}\n\n";
    
    // 2. 查找用户所属的组
    $stmt = $pdo->prepare("
        SELECT aga.group_id, ag.name as group_name, ag.status, ag.rules 
        FROM fa_auth_group_access aga 
        JOIN fa_auth_group ag ON aga.group_id = ag.id 
        WHERE aga.uid = ?
    ");
    $stmt->execute([$user['id']]);
    $groups = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "用户所属组:\n";
    foreach ($groups as $group) {
        echo "组ID: {$group['group_id']}, 组名: {$group['group_name']}, 状态: {$group['status']}\n";
        echo "权限规则: " . (strlen($group['rules']) > 100 ? substr($group['rules'], 0, 100) . '...' : $group['rules']) . "\n\n";
    }
    
    // 3. 检查奖品管理相关的权限规则
    $stmt = $pdo->prepare("SELECT id, name, title, type, status FROM fa_auth_rule WHERE name LIKE '%prize%' ORDER BY id");
    $stmt->execute();
    $prizeRules = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "奖品相关权限规则:\n";
    foreach ($prizeRules as $rule) {
        echo "规则ID: {$rule['id']}, 名称: {$rule['name']}, 标题: {$rule['title']}, 状态: {$rule['status']}\n";
    }
    
    // 4. 检查用户是否有奖品管理权限
    echo "\n检查用户权限:\n";
    foreach ($groups as $group) {
        if ($group['rules'] == '*') {
            echo "用户具有超级管理员权限 (组: {$group['group_name']})\n";
        } else {
            $rules = explode(',', $group['rules']);
            $hasPrizePermission = false;
            foreach ($prizeRules as $prizeRule) {
                if (in_array($prizeRule['id'], $rules)) {
                    echo "用户具有权限: {$prizeRule['name']} (组: {$group['group_name']})\n";
                    $hasPrizePermission = true;
                }
            }
            if (!$hasPrizePermission) {
                echo "用户在组 {$group['group_name']} 中没有奖品管理权限\n";
            }
        }
    }
    
} catch (PDOException $e) {
    echo "数据库连接错误: " . $e->getMessage() . "\n";
}
?>