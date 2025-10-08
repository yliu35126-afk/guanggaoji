<?php
// 读取当前 fa_auth_rule 菜单与动作命名分布，帮助统一命名
// 用法：php scripts/inspect_rules_db.php

error_reporting(E_ALL);
ini_set('display_errors', '1');

function parseEnv($path)
{
    $env = [];
    if (!is_file($path)) {
        return $env;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $parts = preg_split('/\s*=\s*/', $line, 2);
        if (count($parts) === 2) {
            $env[$parts[0]] = $parts[1];
        }
    }
    return $env;
}

$repoRoot = dirname(__DIR__);
$envPath = $repoRoot . DIRECTORY_SEPARATOR . '.env';
$env = parseEnv($envPath);

$host = $env['hostname'] ?? '127.0.0.1';
$user = $env['username'] ?? 'root';
$pass = $env['password'] ?? '';
$db   = $env['database'] ?? '';
$port = isset($env['hostport']) ? (int)$env['hostport'] : 3306;
$charset = $env['charset'] ?? 'utf8mb4';

$host = getenv('DB_HOST') ?: $host;
$user = getenv('DB_USER') ?: $user;
$pass = getenv('DB_PASS') ?: $pass;
$db   = getenv('DB_NAME') ?: $db;
$port = getenv('DB_PORT') ? (int)getenv('DB_PORT') : $port;

$mysqli = new mysqli($host, $user, $pass, $db, $port);
if ($mysqli->connect_errno) {
    fwrite(STDERR, sprintf("数据库连接失败 (%s): %s\n", $mysqli->connect_errno, $mysqli->connect_error));
    exit(4);
}
$mysqli->set_charset($charset);

function queryAll($mysqli, $sql) {
    $rows = [];
    if ($res = $mysqli->query($sql)) {
        while ($row = $res->fetch_assoc()) {
            $rows[] = $row;
        }
        $res->free();
    }
    return $rows;
}
function scalar($mysqli, $sql) {
    if (!$res = $mysqli->query($sql)) {
        return null;
    }
    $row = $res->fetch_row();
    $res->free();
    return $row ? $row[0] : null;
}

$data = [];
$data['database'] = $db;

// 统计 ismenu=1 的菜单节点
$menus = queryAll($mysqli, "SELECT id,pid,name,title,status,weigh FROM fa_auth_rule WHERE ismenu=1 ORDER BY weigh DESC, id ASC");
$data['menu_count'] = count($menus);
$data['menus'] = $menus;

// 统计常见命名的数量
$checkNames = [
    'agent', 'agent/agent',
    'user', 'user/user',
    'prize', 'prize/prize',
    'general/config', 'general/profile', 'general/attachment',
    'auth/admin', 'auth/group', 'auth/rule'
];
$freq = [];
foreach ($checkNames as $n) {
    $nEsc = $mysqli->real_escape_string($n);
    $freq[$n] = (int)scalar($mysqli, "SELECT COUNT(*) FROM fa_auth_rule WHERE name='{$nEsc}'");
}
$data['name_frequency'] = $freq;

// 列出动作节点示例
$actions = queryAll($mysqli, "SELECT id,name,title,status FROM fa_auth_rule WHERE ismenu=0 AND (name LIKE 'agent%' OR name LIKE 'user%' OR name LIKE 'prize%' OR name LIKE 'general/%' OR name LIKE 'auth/%') ORDER BY id ASC LIMIT 50");
$data['action_samples'] = $actions;

// 组与权限（观察是否有通配符 *）
$groups = queryAll($mysqli, "SELECT id,name,rules,status FROM fa_auth_group ORDER BY id ASC");
$data['groups'] = $groups;

// 管理员与组映射（只取前10条以便观察）
$access = queryAll($mysqli, "SELECT uid,group_id FROM fa_auth_group_access ORDER BY uid ASC, group_id ASC LIMIT 20");
$data['group_access_samples'] = $access;

// 管理员列表（前10条，核对uid含义）
$admins = queryAll($mysqli, "SELECT id,username,status FROM fa_admin ORDER BY id ASC LIMIT 10");
$data['admin_samples'] = $admins;

// 直接检查超级管理员（假设uid=1）映射与组1规则
$admin1Groups = queryAll($mysqli, "SELECT group_id FROM fa_auth_group_access WHERE uid=1 ORDER BY group_id ASC");
$data['admin1_group_ids'] = $admin1Groups;
$group1 = queryAll($mysqli, "SELECT id,name,rules,status FROM fa_auth_group WHERE id=1");
$data['group1'] = $group1;

// 是否存在被禁用的菜单节点
$disabledMenus = queryAll($mysqli, "SELECT id,name,title,status FROM fa_auth_rule WHERE ismenu=1 AND status<>'normal' ORDER BY id ASC LIMIT 50");
$data['disabled_menus'] = $disabledMenus;

echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";

$mysqli->close();
?>