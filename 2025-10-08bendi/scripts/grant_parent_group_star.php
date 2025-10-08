<?php
// 为指定父级角色组赋予全部权限（rules='*'），修复权限树不显示问题
// 用法：php scripts/grant_parent_group_star.php "L区县代理"

$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

function out($msg){ echo $msg . "\n"; }

$groupName = isset($argv[1]) ? $argv[1] : '';
if ($groupName === '') {
    out('请提供组名称，例如：php scripts/grant_parent_group_star.php "L区县代理"');
    exit(1);
}

$db = new mysqli($host, $username, $password, $database, $port);
if ($db->connect_error) { die('数据库连接失败: ' . $db->connect_error); }
$db->set_charset('utf8mb4');

// 找到组
$stmt = $db->prepare("SELECT id, name, pid, rules FROM fa_auth_group WHERE name=? LIMIT 1");
$stmt->bind_param('s', $groupName);
$stmt->execute();
$res = $stmt->get_result();
$group = $res->fetch_assoc();
if (!$group) { out('未找到指定名称的角色组: ' . $groupName); exit(1); }

out('目标组: ID='.$group['id'].' 名称='.$group['name'].' PID='.$group['pid'].' 当前rules='.($group['rules'] === '' ? '[EMPTY]' : $group['rules']));

// 更新为全权限
$stmt2 = $db->prepare("UPDATE fa_auth_group SET rules='*' WHERE id=?");
$stmt2->bind_param('i', $group['id']);
$stmt2->execute();
out('已更新 rules="*"，受影响行数: '.$stmt2->affected_rows);

$stmt2->close();
$stmt->close();
$db->close();
out('完成，请刷新角色编辑页并重新选择父级以重载权限树。');