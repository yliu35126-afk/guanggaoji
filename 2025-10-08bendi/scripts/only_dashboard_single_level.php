<?php
// 仅处理“数据看板”菜单为单层可直接点击，不改动其它菜单
// 用法：php scripts/only_dashboard_single_level.php
error_reporting(E_ALL);
ini_set('display_errors','1');
$root = dirname(__DIR__);
$cfg = $root . '/application/database.php';
if (!file_exists($cfg)) { fwrite(STDERR, "找不到数据库配置: {$cfg}\n"); exit(1); }
// Env 兼容桩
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

function out($m){ echo $m."\n"; }

// 读取 dashboard 顶级
$stmt = $pdo->prepare("SELECT id FROM {$table} WHERE name='dashboard' LIMIT 1");
$stmt->execute();
$row = $stmt->fetch();
if (!$row) { fwrite(STDERR, "未找到顶级菜单: dashboard\n"); exit(1); }
$dashId = (int)$row['id'];

// 设置顶级为可点击菜单并顶置
$maxWeigh = (int)$pdo->query("SELECT COALESCE(MAX(weigh),0) FROM {$table} WHERE pid=0")->fetchColumn();
$targetWeigh = $maxWeigh + 50;
$u = $pdo->prepare("UPDATE {$table} SET pid=0, ismenu=1, status='normal', menutype='addtabs', title='数据看板', icon='fa fa-dashboard', weigh=? WHERE id=?");
$u->execute([$targetWeigh, $dashId]);
out("Step1 顶级‘数据看板’更新: id={$dashId}, weigh={$targetWeigh}");

// 隐藏所有 dashboard 的二级菜单（例如 dashboard/index），但保留为非菜单权限
$aff = $pdo->prepare("UPDATE {$table} SET ismenu=0, status='normal', menutype=NULL WHERE pid=? OR name LIKE 'dashboard/%'")->execute([$dashId]);
out("Step2 隐藏二级菜单: affected=" . ($aff ? $pdo->query("SELECT ROW_COUNT()")->fetchColumn() : 0));

out("✅ 完成：请执行 php think clear 清缓存，刷新后台后‘数据看板’应为单层可直接点击。");