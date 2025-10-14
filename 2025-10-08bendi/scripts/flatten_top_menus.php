<?php
// 将左侧导航从“双层(顶级+列表二级)”扁平化为“单层可直接点击”
// 规则：保留顶级菜单为 ismenu=1；将各模块的 /index 子项设置为 ismenu=0（隐藏为非菜单）
// 用法：php scripts/flatten_top_menus.php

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

// 顶级模块名称列表（与现有系统保持一致）
$modules = ['dashboard','general','agent','auth','member','recommend','device','prize','order','profit','withdraw'];

// 1) 确保每个顶级菜单存在且为 ismenu=1，可直接点击
$topUpdated = 0; $topCreated = 0;
foreach ($modules as $m) {
    $stmt = $pdo->prepare("SELECT id,weigh FROM {$table} WHERE name=? LIMIT 1");
    $stmt->execute([$m]);
    $row = $stmt->fetch();
    if ($row) {
        $pdo->prepare("UPDATE {$table} SET type='menu', pid=0, ismenu=1, status='normal', menutype='addtabs' WHERE id=?")->execute([(int)$row['id']]);
        $topUpdated++;
    } else {
        // 顶级不存在则创建
        $maxWeigh = (int)$pdo->query("SELECT COALESCE(MAX(weigh),0) FROM {$table} WHERE pid=0")->fetchColumn();
        $weigh = $maxWeigh + 10; // 放到前面
        $iconMap = [
            'dashboard'=>'fa fa-dashboard','general'=>'fa fa-cogs','agent'=>'fa fa-sitemap','auth'=>'fa fa-lock','member'=>'fa fa-user',
            'recommend'=>'fa fa-share-alt','device'=>'fa fa-desktop','prize'=>'fa fa-gift','order'=>'fa fa-list','profit'=>'fa fa-money','withdraw'=>'fa fa-bank'
        ];
        $titleMap = [
            'dashboard'=>'数据看板','general'=>'常规管理','agent'=>'代理管理','auth'=>'权限管理','member'=>'会员管理',
            'recommend'=>'推荐管理','device'=>'设备管理','prize'=>'奖品管理','order'=>'订单管理','profit'=>'分润管理','withdraw'=>'提现管理'
        ];
        $pdo->prepare("INSERT INTO {$table}(type,pid,name,title,icon,weigh,status,ismenu,menutype) VALUES('menu',0,?,?,?,?,?,'normal',1,'addtabs')")
            ->execute([$m, $titleMap[$m] ?? $m, $iconMap[$m] ?? 'fa fa-circle-o', $weigh, 'normal']);
        $topCreated++;
    }
}
out("Step1 顶级菜单：updated={$topUpdated}, created={$topCreated}");

// 2) 将所有模块的 /index 子项设置为 ismenu=0（隐藏），保留为非菜单规则供权限与路由使用
$subAffected = 0; $subs = [];
foreach ($modules as $m) {
    $subName = $m . '/index';
    $stmt = $pdo->prepare("SELECT id FROM {$table} WHERE name=? LIMIT 1");
    $stmt->execute([$subName]);
    $row = $stmt->fetch();
    if ($row) {
        $aff = $pdo->prepare("UPDATE {$table} SET ismenu=0, status='normal', menutype=NULL WHERE id=?")->execute([(int)$row['id']]);
        if ($aff) { $subAffected++; $subs[] = (int)$row['id']; }
    }
}
out("Step2 已隐藏的二级 index 菜单条目数：{$subAffected}");

// 3) 额外保障：如果某顶级仍检测到有子菜单（ismenu=1 的子项），提示但不中断
$childCount = (int)$pdo->query("SELECT COUNT(*) FROM {$table} WHERE ismenu=1 AND pid IN (SELECT id FROM {$table} WHERE pid=0)")->fetchColumn();
if ($childCount > 0) {
    out("Step3 警告：仍存在 ismenu=1 的二级菜单，请后续人工确认。count={$childCount}");
}

out("✅ 扁平化完成：请执行 php think clear 清缓存，并刷新后台，顶级菜单可直接点击，无需二次展开。");