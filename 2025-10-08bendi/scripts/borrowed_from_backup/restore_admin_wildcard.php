<?php
// 将管理员组(ID=1)权限恢复为通配符 "*"，以立即恢复后台可访问性
// 用法：php scripts/restore_admin_wildcard.php [group_id]

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);

// 兼容 application/database.php 中的 think\Env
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
if (!is_array($dbConfig)) { fwrite(STDERR, "无法读取数据库配置文件 application/database.php\n"); exit(1); }
if (($dbConfig['type'] ?? 'mysql') !== 'mysql') { fwrite(STDERR, "当前仅支持 mysql 类型数据库\n"); exit(1); }

$host = $dbConfig['hostname'] ?? '127.0.0.1';
$port = trim($dbConfig['hostport'] ?? '');
$dbname = $dbConfig['database'] ?? '';
$user = $dbConfig['username'] ?? '';
$pass = $dbConfig['password'] ?? '';
$charset = $dbConfig['charset'] ?? 'utf8mb4';
if (!$dbname) { fwrite(STDERR, "数据库名未配置\n"); exit(1); }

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

$groupId = isset($argv[1]) ? (int)$argv[1] : 1;

// 将目标组权限设置为通配符，并确保状态为 normal
$stmt = $pdo->prepare("UPDATE fa_auth_group SET rules='*', status='normal' WHERE id=?");
$stmt->execute([$groupId]);
echo "已将用户组ID={$groupId} 的权限恢复为 '*' 并状态置为 normal\n";

// 提示当前用户组的规则结果
$stmt = $pdo->prepare("SELECT id,name,rules,status FROM fa_auth_group WHERE id=?");
$stmt->execute([$groupId]);
$g = $stmt->fetch();
if ($g) {
    echo "当前用户组：ID={$g['id']} 名称={$g['name']} 规则={$g['rules']} 状态={$g['status']}\n";
}

echo "完成\n";
?>