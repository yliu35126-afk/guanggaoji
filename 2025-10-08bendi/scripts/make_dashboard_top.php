<?php
// 将“数据看板”顶置到左侧导航栏最顶部，并保证可见
// 用法：php scripts/make_dashboard_top.php
error_reporting(E_ALL);
ini_set('display_errors','1');
$root = dirname(__DIR__);
$cfg = $root . '/application/database.php';
if (!file_exists($cfg)) { fwrite(STDERR, "找不到数据库配置: {$cfg}\n"); exit(1); }
// 兼容 Env
if (!class_exists('think\\Env')) {
    if (!class_exists('ThinkEnvShim')) {
        class ThinkEnvShim { public static function get($name,$default=null){ $key=str_replace('.', '_', $name); $val=getenv($key); return ($val!==false && $val!=='') ? $val : $default; } }
    }
    class_alias('ThinkEnvShim','think\\Env');
}
$db = include $cfg;
$dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=%s', $db['hostname'], $db['hostport']?:3306, $db['database'], $db['charset']?:'utf8');
$pdo = new PDO($dsn, $db['username'], $db['password'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$prefix = isset($db['prefix']) ? $db['prefix'] : 'fa_';
$table = $prefix.'auth_rule';

function logx($m){ echo $m."\n"; }

// 计算一个比当前最大权重更高的值
$maxWeigh = (int)$pdo->query("SELECT COALESCE(MAX(weigh),0) AS mw FROM {$table} WHERE pid=0")->fetchColumn();
$targetWeigh = $maxWeigh + 100; // 顶置

// 顶层 dashboard
$stmt = $pdo->prepare("SELECT id FROM {$table} WHERE name='dashboard' LIMIT 1");
$stmt->execute();
$row = $stmt->fetch();
if ($row) {
    $id = (int)$row['id'];
    $u = $pdo->prepare("UPDATE {$table} SET type='menu', pid=0, title='数据看板', icon='fa fa-dashboard', status='normal', ismenu=1, menutype='addtabs', weigh=? WHERE id=?");
    $u->execute([$targetWeigh, $id]);
    logx("✅ 顶级菜单已更新为顶置: id={$id}, weigh={$targetWeigh}");
} else {
    $ins = $pdo->prepare("INSERT INTO {$table}(type,pid,name,title,icon,weigh,status,ismenu,menutype) VALUES('menu',0,'dashboard','数据看板','fa fa-dashboard',?, 'normal',1,'addtabs')");
    $ins->execute([$targetWeigh]);
    $id = (int)$pdo->lastInsertId();
    logx("✅ 顶级菜单已创建: id={$id}, weigh={$targetWeigh}");
}

// 二级 dashboard/index（保持可见）
$sub = $pdo->prepare("SELECT id FROM {$table} WHERE name='dashboard/index' LIMIT 1");
$sub->execute();
$srow = $sub->fetch();
if ($srow) {
    $pdo->prepare("UPDATE {$table} SET pid=?, title='数据看板', icon='fa fa-dashboard', status='normal', ismenu=1, menutype='addtabs', weigh=100 WHERE id=?")->execute([$id, (int)$srow['id']]);
    logx("✅ 子菜单已更新: id={$srow['id']}");
} else {
    $pdo->prepare("INSERT INTO {$table}(type,pid,name,title,icon,weigh,status,ismenu,menutype) VALUES('menu',?, 'dashboard/index','数据看板','fa fa-dashboard',100,'normal',1,'addtabs')")->execute([$id]);
    logx("✅ 子菜单已创建");
}

logx("🎉 完成：请刷新后台，左侧最顶部应为‘数据看板’。");