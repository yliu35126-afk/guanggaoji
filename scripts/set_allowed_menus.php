<?php
// 仅保留指定的顶级菜单（左侧导航），其他隐藏
error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);

// 为 application/database.php 中的 think\Env 提供兜底实现（优先读取系统环境变量）
if (!class_exists('EnvStub')) {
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
}
if (!class_exists('think\\Env')) {
    class_alias('EnvStub', 'think\\Env');
}

$dbConfig = include $root . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'database.php';
if (!is_array($dbConfig)) {
    fwrite(STDERR, "无法读取数据库配置文件 application/database.php\n");
    exit(1);
}
if (($dbConfig['type'] ?? 'mysql') !== 'mysql') {
    fwrite(STDERR, "当前仅支持 mysql 类型数据库\n");
    exit(1);
}

$host = $dbConfig['hostname'] ?? '127.0.0.1';
$port = trim($dbConfig['hostport'] ?? '');
$dbname = $dbConfig['database'] ?? '';
$user = $dbConfig['username'] ?? '';
$pass = $dbConfig['password'] ?? '';
$charset = $dbConfig['charset'] ?? 'utf8mb4';

if (!$dbname) {
    fwrite(STDERR, "数据库名未配置\n");
    exit(1);
}

$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
if ($port !== '') { $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}"; }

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

// 允许显示的顶级菜单（标题）
$allowedTitles = [
    '常规管理', '代理管理', '推荐管理', '权限管理', '会员管理',
    '设备管理', '奖品管理', '订单管理', '分润配置', '分润明细', '提现管理',
];

// 允许显示的顶级菜单（英文name，用于兜底匹配）
$allowedNames = [
    'agent', 'referral', 'auth', 'user', 'device', 'prize', 'order', 'profitconfig', 'withdraw', 'report', 'profitrecord'
];

// 查询所有顶级菜单
$stmt = $pdo->prepare("SELECT id, name, title FROM fa_auth_rule WHERE ismenu=1 AND pid=0");
$stmt->execute();
$rows = $stmt->fetchAll();

$keepIds = [];
$hideIds = [];

foreach ($rows as $r) {
    $title = trim($r['title'] ?? '');
    $name  = trim($r['name'] ?? '');
    // 顶级 name 可能含路径，取最前段
    $top = $name;
    if (strpos($top, '/') !== false) {
        $top = explode('/', $top)[0];
    }

    if (in_array($title, $allowedTitles, true) || in_array($top, $allowedNames, true)) {
        $keepIds[] = (int)$r['id'];
    } else {
        $hideIds[] = (int)$r['id'];
    }
}

// 执行隐藏与保留
if (!empty($hideIds)) {
    $in = implode(',', array_map('intval', $hideIds));
    $pdo->exec("UPDATE fa_auth_rule SET ismenu=0 WHERE id IN ({$in})");
}
if (!empty($keepIds)) {
    $in = implode(',', array_map('intval', $keepIds));
    $pdo->exec("UPDATE fa_auth_rule SET ismenu=1, status='normal' WHERE id IN ({$in})");
}

echo "隐藏菜单ID: " . json_encode($hideIds, JSON_UNESCAPED_UNICODE) . "\n";
echo "保留菜单ID: " . json_encode($keepIds, JSON_UNESCAPED_UNICODE) . "\n";
echo "完成\n";