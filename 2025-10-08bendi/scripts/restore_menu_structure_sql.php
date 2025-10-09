<?php
// 按你提供的SQL方案恢复双层菜单结构（更安全：幂等执行、必要字段补全）
// 用法：php scripts/restore_menu_structure_sql.php

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);

// 读取数据库配置
$cfgPath = $root . '/application/database.php';
if (!file_exists($cfgPath)) { fwrite(STDERR, "找不到数据库配置: {$cfgPath}\n"); exit(1); }
// 兼容独立运行：提供 think\Env 的最小桩实现
// 若 ThinkPHP 未加载，提供兼容桩：think\Env
if (!class_exists('think\\Env')) {
    if (!class_exists('ThinkEnvShim')) {
        class ThinkEnvShim {
            public static function get($name, $default = null) {
                $key = str_replace('.', '_', $name);
                $val = getenv($key);
                return ($val !== false && $val !== '') ? $val : $default;
            }
        }
    }
    class_alias('ThinkEnvShim', 'think\\Env');
}
$db = include $cfgPath;

$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $db['hostname'], $db['hostport'] ?: 3306, $db['database'], $db['charset'] ?: 'utf8');
$username = $db['username'];
$password = $db['password'];
$prefix = isset($db['prefix']) ? $db['prefix'] : 'fa_';

try {
    $pdo = new PDO($dsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, '连接数据库失败：' . $e->getMessage() . "\n");
    exit(1);
}

$table = $prefix . 'auth_rule';
$GLOBALS['pdo'] = $pdo; $GLOBALS['table'] = $table;
$modules = ['dashboard','general','agent','auth','member','recommend','device','prize','order','profit','withdraw'];

function out($msg){ echo $msg . "\n"; }

// Step 1: 删除非白名单的菜单型顶级缓存（type='menu' 且 name 不在白名单）
// 若没有type字段，退化为 ismenu=1 且 pid=0 的名字白名单判断
$hasType = false;
try {
    $cols = $GLOBALS['pdo']->query("SHOW COLUMNS FROM {$GLOBALS['table']}")->fetchAll();
    foreach ($cols as $c) { if (strtolower($c['Field']) === 'type') { $hasType = true; break; } }
} catch (Throwable $e) {}

// 确保存在 ismenu 字段
try {
    $cols = $pdo->query("SHOW COLUMNS FROM {$table}")->fetchAll();
    $colNames = array_map(function($c){return strtolower($c['Field']);}, $cols);
    if (!in_array('ismenu', $colNames)) {
        $pdo->exec("ALTER TABLE {$table} ADD COLUMN ismenu TINYINT(1) NOT NULL DEFAULT 1 AFTER status");
        out("Step1.0 已添加 ismenu 字段");
    }
} catch (Throwable $e) { out('Step1.0 跳过：'.$e->getMessage()); }

// 删除所有菜单型记录（按照你的方案更彻底）
try {
    if ($hasType) {
        $affected = $pdo->exec("DELETE FROM {$table} WHERE type='menu'");
    } else {
        $affected = $pdo->exec("DELETE FROM {$table} WHERE ismenu=1");
    }
    out("Step1 删除菜单型记录：{$affected}");
} catch (Throwable $e) { out('Step1 删除失败：'.$e->getMessage()); }

// Step 2: 插入/更新顶层菜单（幂等）
$insertTop = $pdo->prepare("INSERT INTO {$table}(type,pid,name,title,icon,weigh,status,ismenu,menutype) VALUES(?,?,?,?,?,?,?,?,?)");
$updateTop = $pdo->prepare("UPDATE {$table} SET title=?, icon=?, weigh=?, status='normal', ismenu=1, menutype='addtabs' WHERE id=?");

$icons = [
    'dashboard' => 'fa fa-dashboard',
    'general'   => 'fa fa-cogs',
    'agent'     => 'fa fa-sitemap',
    'auth'      => 'fa fa-lock',
    'member'    => 'fa fa-user',
    'recommend' => 'fa fa-share-alt',
    'device'    => 'fa fa-desktop',
    'prize'     => 'fa fa-gift',
    'order'     => 'fa fa-list',
    'profit'    => 'fa fa-money',
    'withdraw'  => 'fa fa-bank',
];
$titles = [
    'dashboard' => '数据看板',
    'general'   => '常规管理',
    'agent'     => '代理管理',
    'auth'      => '权限管理',
    'member'    => '会员管理',
    'recommend' => '推荐管理',
    'device'    => '设备管理',
    'prize'     => '奖品管理',
    'order'     => '订单管理',
    'profit'    => '分润管理',
    'withdraw'  => '提现管理',
];

// 顶层菜单：存在则更新为顶层，不存在则插入（避免 name 唯一约束冲突）
$weigh = 999;
$createdTop = 0; $updatedTop = 0;
foreach ($modules as $m) {
    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE name=? LIMIT 1");
    $stmt->execute([$m]);
    $row = $stmt->fetch();
    if ($row) {
        $updatedTop += $pdo->prepare("UPDATE {$table} SET type='menu', pid=0, title=?, icon=?, weigh=?, status='normal', ismenu=1, menutype='addtabs' WHERE id=?")
            ->execute([$titles[$m], $icons[$m], $weigh, (int)$row['id']]) ? 1 : 0;
    } else {
        $insertTop->execute(['menu', 0, $m, $titles[$m], $icons[$m], $weigh, 'normal', 1, 'addtabs']);
        $createdTop++;
    }
    $weigh--;
}
out("Step2 顶级菜单：created={$createdTop}, updated={$updatedTop}");

// Step 3: 为每个顶层插入一个标准二级菜单 index（幂等）
$fetchTop = $pdo->query("SELECT id,name FROM {$table} WHERE pid=0 AND (status='normal' OR status IS NULL) ORDER BY weigh DESC");
$tops = $fetchTop->fetchAll();
$createdSub = 0; $updatedSub = 0;
foreach ($tops as $t) {
    $subName = $t['name'] . '/index';
    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE pid=? AND name=? LIMIT 1");
    $stmt->execute([(int)$t['id'], $subName]);
    $exist = $stmt->fetch();
    if ($exist) {
        $updatedSub += $pdo->prepare("UPDATE {$table} SET title='列表', icon='fa fa-list', ismenu=1, status='normal', menutype='addtabs', weigh=100 WHERE id=?")
            ->execute([(int)$exist['id']]) ? 1 : 0;
    } else {
        $pdo->prepare("INSERT INTO {$table}(type,pid,name,title,icon,weigh,status,ismenu,menutype) VALUES(?,?,?,?,?,?,?,?,?)")
            ->execute(['menu', (int)$t['id'], $subName, '列表', 'fa fa-list', 100, 'normal', 1, 'addtabs']);
        $createdSub++;
    }
}
out("Step3 二级菜单 index：created={$createdSub}, updated={$updatedSub}");

// 可选：为指定角色（默认：校色）写入全部规则ID
$groupName = '校色';
if (PHP_SAPI === 'cli') {
    foreach ($argv as $arg) {
        if (strpos($arg, '--group-name=') === 0) { $groupName = substr($arg, strlen('--group-name=')); }
    }
}
try {
    $ids = $pdo->query("SELECT id FROM {$table} WHERE status='normal' ORDER BY id ASC")->fetchAll();
    $idStr = implode(',', array_map(function($r){return (string)$r['id'];}, $ids));
    if ($idStr !== '') {
        $gtable = $prefix . 'auth_group';
        $stmt = $pdo->prepare("UPDATE {$gtable} SET rules=? WHERE name=?");
        $aff = $stmt->execute([$idStr, $groupName]) ? $stmt->rowCount() : 0;
        out("Step4 角色 '{$groupName}' 规则更新：affected={$aff}");
    } else {
        out("Step4 跳过：没有可用规则ID");
    }
} catch (Throwable $e) { out('Step4 失败：' . $e->getMessage()); }

out("✅ 完成：请执行 php think cache:clear 清缓存，并刷新页面核对两层结构。");
exit(0);
?>