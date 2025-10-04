<?php
/**
 * Arrange backend menu order and set Chinese titles for top-level menus.
 * - Updates fa_auth_rule (pid=0) entries: title, weigh, ismenu, status
 * - Hides any other top-level menus not in desired list
 *
 * Run: php scripts/arrange_menu_order_and_titles.php
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

// Env stub for ThinkPHP config
if (!class_exists('think\\Env')) {
    class EnvStub {
        public static function get($key, $default = null) {
            $v = getenv($key);
            if ($v === false || $v === '') {
                $altKey = strtoupper(str_replace('.', '_', $key));
                $v = getenv($altKey);
            }
            return ($v === false || $v === '') ? $default : $v;
        }
    }
    class_alias('EnvStub', 'think\\Env');
}

$root = dirname(__DIR__);
$dbConfig = include $root . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'database.php';
if (!is_array($dbConfig)) {
    fwrite(STDERR, "无法读取数据库配置文件 application/database.php\n");
    exit(1);
}
$type = $dbConfig['type'] ?? 'mysql';
if ($type !== 'mysql') {
    fwrite(STDERR, "当前仅支持 mysql 类型数据库\n");
    exit(1);
}

$host = $dbConfig['hostname'] ?? '127.0.0.1';
$port = trim($dbConfig['hostport'] ?? '');
$dbname = $dbConfig['database'] ?? '';
$user = $dbConfig['username'] ?? '';
$pass = $dbConfig['password'] ?? '';
$charset = $dbConfig['charset'] ?? 'utf8mb4';
$prefix = $dbConfig['prefix'] ?? '';

if (!$dbname) { fwrite(STDERR, "数据库名未配置\n"); exit(1); }
$dsn = $port !== '' ? "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}" : "mysql:host={$host};dbname={$dbname};charset={$charset}";

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "连接数据库成功：host={$host}" . ($port!==''?",port={$port}":'') . ", dbname={$dbname}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "数据库连接失败：" . $e->getMessage() . "\n");
    exit(1);
}

// Chinese title mapping for common top-level names
$titleMap = [
    'dashboard' => '常规管理',
    'index'     => '常规管理',
    'general'   => '常规管理',
    'routine'   => '常规管理',
    'agent'     => '代理管理',
    'referral'  => '推荐管理',
    'auth'      => '权限管理',
    'user'      => '会员管理',
    'device'    => '设备管理',
    'prize'     => '奖品管理',
    'order'     => '订单管理',
    'profitconfig' => '分润配置',
    'profit'    => '分润配置',
    'profitrecord' => '分润明细',
    'report'    => '分润明细',
    'withdraw'  => '提现管理',
    'addon'     => '插件管理',
    'ajax'      => '数据接口',
];

$table = ($prefix ?: '') . 'auth_rule';

// Load current top-level menus
$stmt = $pdo->query("SELECT id,name,title,ismenu,weigh FROM {$table} WHERE pid=0");
$all = $stmt->fetchAll();

// Helper to get top segment of name
$topOf = function ($name) {
    $top = trim($name);
    if (strpos($top, '/') !== false) { $top = explode('/', $top)[0]; }
    return $top;
};

// Compute child counts and update Chinese titles first
// Desired explicit order per your screenshot; prefer those with children
$desired = [
    ['candidates' => ['general','dashboard','index','routine'], 'title' => '常规管理', 'weigh' => 1000],
    ['candidates' => ['agent'],     'title' => '代理管理',   'weigh' => 990],
    ['candidates' => ['referral'],  'title' => '推荐管理',   'weigh' => 980],
    ['candidates' => ['auth'],      'title' => '权限管理',   'weigh' => 970],
    ['candidates' => ['user'],      'title' => '会员管理',   'weigh' => 960],
    ['candidates' => ['device'],    'title' => '设备管理',   'weigh' => 950],
    ['candidates' => ['prize'],     'title' => '奖品管理',   'weigh' => 940],
    ['candidates' => ['order'],     'title' => '订单管理',   'weigh' => 930],
    ['candidates' => ['profitconfig','profit'], 'title' => '分润配置', 'weigh' => 920],
    ['candidates' => ['profitrecord','report'], 'title' => '分润明细', 'weigh' => 910],
    ['candidates' => ['withdraw'],  'title' => '提现管理',   'weigh' => 900],
];

// Precompute child counts for preference
$childCounts = [];
foreach ($all as $row) {
    $id = (int)$row['id'];
    $stmtChild = $pdo->prepare("SELECT COUNT(*) AS c FROM {$table} WHERE pid=? AND ismenu=1");
    $stmtChild->execute([$id]);
    $childCounts[$id] = (int)($stmtChild->fetch()['c'] ?? 0);
}

$keptIds = [];
$updates = 0;
foreach ($desired as $item) {
    $matches = [];
    foreach ($all as $row) {
        $top = $topOf($row['name'] ?? '');
        if (in_array($top, $item['candidates'], true)) {
            $matches[] = $row;
        }
    }
    if (!empty($matches)) {
        // prefer one with children
        usort($matches, function($a,$b) use ($childCounts){
            return ($childCounts[(int)$b['id']] ?? 0) <=> ($childCounts[(int)$a['id']] ?? 0);
        });
        $found = $matches[0];
        $keptIds[] = (int)$found['id'];
        $newTitle = $item['title'];
        if (($found['title'] ?? '') !== $newTitle) { $updates++; }
        $pdo->prepare("UPDATE {$table} SET title=?, ismenu=1, status='normal', weigh=? WHERE id=?")
            ->execute([$newTitle, $item['weigh'], (int)$found['id']]);
        echo "更新: id={$found['id']} name={$found['name']} => title='{$newTitle}', weigh={$item['weigh']}\n";
    } else {
        echo "未找到匹配的顶级菜单: " . implode('/', $item['candidates']) . "，请确认是否已创建\n";
    }
}

// Hide other top-level menus not in desired list
if (!empty($keptIds)) {
    $inKept = implode(',', array_map('intval', $keptIds));
    $pdo->exec("UPDATE {$table} SET ismenu=0 WHERE pid=0 AND id NOT IN ({$inKept})");
}

echo "共更新 {$updates} 个顶级菜单；保留ID：" . json_encode($keptIds, JSON_UNESCAPED_UNICODE) . "\n";

// Update Referral child menu titles to Chinese
try {
    $table = ($prefix ?: '') . 'auth_rule';
    $stmt = $pdo->prepare("SELECT id,name,title FROM {$table} WHERE name LIKE 'referral/%' AND pid<>0");
    $stmt->execute();
    $children = $stmt->fetchAll();
    if (!empty($children)) {
        $map = [
            'referral/index'      => '推荐关系',
            'referral/reward'     => '推荐奖励',
            'referral/statistics' => '推荐统计',
            'referral/stats'      => '推荐统计',
            'referral/config'     => '推荐配置',
        ];
        foreach ($children as $child) {
            $name = $child['name'];
            $id = (int)$child['id'];
            $newTitle = $map[$name] ?? null;
            if ($newTitle && ($child['title'] ?? '') !== $newTitle) {
                $pdo->prepare("UPDATE {$table} SET title=?, ismenu=1, status='normal' WHERE id=?")
                    ->execute([$newTitle, $id]);
                echo "更新子菜单: id={$id} name={$name} => title='{$newTitle}'\n";
            }
        }
    } else {
        echo "未检测到 referral 模块子菜单，跳过子菜单中文化\n";
    }
} catch (Throwable $e) {
    fwrite(STDERR, "子菜单更新失败：" . $e->getMessage() . "\n");
}
echo "完成\n";