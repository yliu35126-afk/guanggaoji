<?php
// 扫描 application/admin/controller 下的各模块控制器
// 为每个控制器补齐标准动作权限节点：index/add/edit/del/multi
// 节点命名：group/controller/action；父级挂到对应顶级菜单(group)下
// 运行：php scripts/expand_nodes_for_all_controllers.php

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

$baseDir = realpath(__DIR__ . '/../application/admin/controller');
if (!$baseDir || !is_dir($baseDir)){
    exit("控制器目录不存在: " . ($baseDir ?: 'unknown') . PHP_EOL);
}

// 获取顶级菜单映射：name -> id, title
$menuMap = [];
$rsMenus = $db->query("SELECT id,name,title FROM fa_auth_rule WHERE pid=0 AND ismenu=1");
while ($m = $rsMenus->fetch_assoc()){
    $menuMap[strtolower($m['name'])] = ['id' => (int)$m['id'], 'title' => $m['title']];
}
if (!$menuMap){
    exit("未找到任何顶级菜单，无法挂载权限节点\n");
}

$actions = [
    'index' => '查看',
    'add'   => '添加',
    'edit'  => '编辑',
    'del'   => '删除',
    'multi' => '批量操作',
];

function addRuleIfMissing($db, $pid, $name, $title){
    $check = $db->query("SELECT id FROM fa_auth_rule WHERE name='" . $db->real_escape_string($name) . "' LIMIT 1");
    if ($check && $check->num_rows > 0){
        return false;
    }
    $sql = sprintf(
        "INSERT INTO fa_auth_rule (pid,name,title,ismenu,status,weigh) VALUES (%d,'%s','%s',0,'normal',0)",
        $pid,
        $db->real_escape_string($name),
        $db->real_escape_string($title)
    );
    $db->query($sql);
    echo "✅ 添加节点: {$name} ({$title})\n";
    return true;
}

// 遍历 group 目录
$groups = scandir($baseDir);
foreach ($groups as $g){
    if ($g === '.' || $g === '..') continue;
    $groupPath = $baseDir . DIRECTORY_SEPARATOR . $g;
    if (!is_dir($groupPath)) continue;
    $group = strtolower($g);
    if (!isset($menuMap[$group])){
        // 没有对应顶级菜单则跳过，避免产生孤儿节点
        continue;
    }
    $pid = $menuMap[$group]['id'];
    $files = scandir($groupPath);
    foreach ($files as $f){
        if ($f === '.' || $f === '..') continue;
        if (substr($f, -4) !== '.php') continue;
        $controller = strtolower(basename($f, '.php'));
        // 跳过基类或特殊控制器
        if (in_array($controller, ['common', 'ajax'])) continue;
        foreach ($actions as $act => $cn){
            $name = $group . '/' . $controller . '/' . $act; // group/controller/action
            $title = $menuMap[$group]['title'] . '-' . ucfirst($controller) . '-' . $cn;
            addRuleIfMissing($db, $pid, $name, $title);
        }
    }
}

// 超级管理员授权
$db->query("UPDATE fa_auth_group SET rules='*' WHERE id=1");
echo "🎯 控制器扫描与权限节点扩展完成，超级管理员已恢复全权限\n";
$db->close();