<?php
/**
 * FastAdmin管理员密码验证脚本
 * 使用正确的加密算法：md5(md5(password) + salt)
 */

// 数据库配置
$host = '127.0.0.1';
$username = 'tv923';
$password = '123456';
$database = 'tv923';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$database;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "=== FastAdmin管理员密码验证 ===\n\n";
    
    // 获取A666666用户信息
    $stmt = $pdo->prepare("SELECT id, username, nickname, password, salt, status FROM fa_admin WHERE username = ?");
    $stmt->execute(['A666666']);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$admin) {
        echo "❌ 用户 A666666 不存在\n";
        exit;
    }
    
    echo "用户信息:\n";
    echo "ID: {$admin['id']}\n";
    echo "用户名: {$admin['username']}\n";
    echo "昵称: {$admin['nickname']}\n";
    echo "状态: {$admin['status']}\n";
    echo "密码哈希: {$admin['password']}\n";
    echo "盐值: {$admin['salt']}\n\n";
    
    // FastAdmin的密码加密函数
    function getEncryptPassword($password, $salt = '') {
        return md5(md5($password) . $salt);
    }
    
    // 常见密码列表
    $passwords = [
        'A666666',
        '666666',
        'A12345678',
        '123456',
        'admin',
        'password',
        'Admin123',
        'admin123',
        '12345678',
        'a666666',
        'A666666123',
        '666666a',
        'A666',
        '888888',
        '000000',
        'qwerty',
        'abc123',
        'Admin666',
        'admin666',
        '123456789',
        'password123',
        'fastadmin',
        'FastAdmin',
        'FASTADMIN',
        '111111',
        '222222',
        '333333',
        '444444',
        '555555',
        '777777',
        '999999',
        'abcdef',
        'ABCDEF',
        '123abc',
        'abc123',
        'test123',
        'Test123',
        'TEST123'
    ];
    
    echo "开始验证密码...\n\n";
    
    $found = false;
    foreach ($passwords as $testPassword) {
        $encrypted = getEncryptPassword($testPassword, $admin['salt']);
        
        if ($encrypted === $admin['password']) {
            echo "✅ 找到正确密码！\n";
            echo "密码: $testPassword\n";
            echo "加密后: $encrypted\n";
            $found = true;
            break;
        } else {
            echo "❌ $testPassword -> $encrypted\n";
        }
    }
    
    if (!$found) {
        echo "\n❌ 未找到匹配的密码\n";
        echo "建议：\n";
        echo "1. 使用密码重置脚本重置密码\n";
        echo "2. 检查是否有其他管理员账号\n";
        echo "3. 联系系统管理员\n\n";
        
        // 检查其他管理员账号
        echo "=== 其他管理员账号 ===\n";
        $stmt = $pdo->prepare("SELECT id, username, nickname, status FROM fa_admin WHERE status = 'normal' ORDER BY id");
        $stmt->execute();
        $admins = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($admins as $otherAdmin) {
            echo "ID: {$otherAdmin['id']}, 用户名: {$otherAdmin['username']}, 昵称: {$otherAdmin['nickname']}\n";
        }
    }
    
} catch (PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage() . "\n";
}
?>