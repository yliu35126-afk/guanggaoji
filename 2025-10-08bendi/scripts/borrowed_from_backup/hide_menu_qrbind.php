<?php
// 隐藏后台左侧导航中的“微信绑定管理”菜单（匹配 title 或 name 包含 qrbind）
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

// 查找菜单：标题为“微信绑定管理”或 name 含有 'qrbind' 的菜单项（仅限 ismenu=1）
$stmt = $pdo->prepare("SELECT id, pid, name, title, ismenu, status FROM fa_auth_rule WHERE ismenu=1 AND (title LIKE :t OR name LIKE :n)");
$stmt->execute([
    ':t' => '%微信绑定%',
    ':n' => '%qrbind%'
]);
$rows = $stmt->fetchAll();

if (empty($rows)) {
    echo "未找到需要隐藏的菜单项（title 含‘微信绑定’或 name 含‘qrbind’）\n";
    exit(0);
}

$ids = array_map(function($r){ return (int)$r['id']; }, $rows);
$in = implode(',', array_map('intval', $ids));

// 隐藏这些菜单
$affected = $pdo->exec("UPDATE fa_auth_rule SET ismenu=0, status='hidden' WHERE id IN ({$in})");
echo "已隐藏菜单ID: " . json_encode($ids, JSON_UNESCAPED_UNICODE) . ", 受影响行数: {$affected}\n";

// 额外提示：如果这是顶级菜单（pid=0），它将在左侧导航消失；如果是子菜单，它将从其父菜单下移除
echo "完成\n";
?>