<?php
// 取消 admin 与“打工人”角色的绑定，并确保保留超级管理员绑定
// 用法：php scripts/fix_admin_group_binding.php

$env = parse_ini_file(__DIR__ . '/../.env', true);

function tryConnect($host, $user, $pass, $db, $port){
    $conn = @new mysqli($host, $user, $pass, $db, $port);
    if ($conn && !$conn->connect_error){
        $conn->set_charset('utf8mb4');
        return $conn;
    }
    return null;
}

$cfgHost = $env['DATABASE']['hostname'] ?? '127.0.0.1';
$cfgUser = $env['DATABASE']['username'] ?? 'root';
$cfgPass = $env['DATABASE']['password'] ?? '';
$cfgDb   = $env['DATABASE']['database'] ?? '202510042239';
$cfgPort = $env['DATABASE']['hostport'] ?? 3306;

$db = tryConnect($cfgHost, $cfgUser, $cfgPass, $cfgDb, $cfgPort);
if (!$db){
    $db = tryConnect('127.0.0.1', '202510042239', '202510042239', '202510042239', 3306);
}
if (!$db){
    exit("数据库连接失败: " . mysqli_connect_error() . PHP_EOL);
}

// 查找 admin 用户ID
$uid = 0;
$stmt = $db->prepare("SELECT id FROM fa_admin WHERE username='admin' LIMIT 1");
$stmt->execute();
$res = $stmt->get_result();
if ($row = $res->fetch_assoc()) { $uid = (int)$row['id']; }
$stmt->close();

if ($uid === 0){
    // 兜底用邮箱
    $stmt = $db->prepare("SELECT id FROM fa_admin WHERE email='admin@admin.com' LIMIT 1");
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) { $uid = (int)$row['id']; }
    $stmt->close();
}

if ($uid === 0){
    exit("未找到管理员账号 admin/admin@admin.com\n");
}

// 查找“打工人”组ID
$gWorkerId = 0;
$stmt = $db->prepare("SELECT id FROM fa_auth_group WHERE name='打工人' LIMIT 1");
$stmt->execute();
$res = $stmt->get_result();
if ($gr = $res->fetch_assoc()) { $gWorkerId = (int)$gr['id']; }
$stmt->close();

if ($gWorkerId){
    // 删除 admin 与“打工人”的绑定
    $stmt = $db->prepare("DELETE FROM fa_auth_group_access WHERE uid=? AND group_id=?");
    $stmt->bind_param('ii', $uid, $gWorkerId);
    $stmt->execute();
    echo "🧹 已移除绑定：admin(uid={$uid}) ←→ 打工人(group_id={$gWorkerId}), 影响行数=" . $stmt->affected_rows . "\n";
    $stmt->close();
} else {
    echo "提示：未找到名为“打工人”的角色组，跳过删除\n";
}

// 确保仅保留超级管理员绑定（组ID=1）
$superId = 1;
// 确保存在绑定到1
$stmt = $db->prepare("SELECT 1 FROM fa_auth_group_access WHERE uid=? AND group_id=? LIMIT 1");
$stmt->bind_param('ii', $uid, $superId);
$stmt->execute();
$hasSuper = $stmt->get_result()->num_rows > 0;
$stmt->close();
if (!$hasSuper){
    $stmt = $db->prepare("INSERT INTO fa_auth_group_access (uid,group_id) VALUES (?,?)");
    $stmt->bind_param('ii', $uid, $superId);
    $stmt->execute();
    echo "➕ 已为 admin(uid={$uid}) 补充超级管理员绑定(group_id=1)\n";
    $stmt->close();
}

// 可选：移除除1之外的其他绑定，避免权限串联
$stmt = $db->prepare("DELETE FROM fa_auth_group_access WHERE uid=? AND group_id<>1");
$stmt->bind_param('i', $uid);
$stmt->execute();
echo "🔒 已清理 admin(uid={$uid}) 非超级管理员的其他绑定，影响行数=" . $stmt->affected_rows . "\n";
$stmt->close();

echo "✅ 完成。请刷新后台管理员列表核对角色绑定。\n";
$db->close();