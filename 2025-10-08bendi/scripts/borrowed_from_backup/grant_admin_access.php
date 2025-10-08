<?php
// 为指定后台账号授予管理员权限（加入管理员相关用户组）
// 用法：php scripts/grant_admin_access.php [username]

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);

// 兼容 think\Env：优先读取系统环境变量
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

// 读取用户名参数，默认 A666666
$username = $argv[1] ?? 'A666666';

// 查询用户
$stmt = $pdo->prepare("SELECT id, username, nickname, status FROM fa_admin WHERE username = ? LIMIT 1");
$stmt->execute([$username]);
$userRow = $stmt->fetch();
if (!$userRow) { fwrite(STDERR, "用户 {$username} 不存在\n"); exit(1); }
echo "用户：ID={$userRow['id']}，用户名={$userRow['username']}，昵称={$userRow['nickname']}，状态={$userRow['status']}\n";

// 检查两个常见管理员组：1=Admin group，17=管理员（若存在）
$groups = $pdo->query("SELECT id, name, rules FROM fa_auth_group WHERE id IN (1,17)")->fetchAll();
foreach ($groups as $g) {
    $r = $g['rules'] ?? '';
    echo "检测到用户组：ID={$g['id']}，名称={$g['name']}，规则示例=" . (strlen($r)>80?substr($r,0,80).'...':$r) . "\n";
}

// 需要授予的组ID集合（存在才添加）
$targetGroupIds = [];
foreach ($groups as $g) { $targetGroupIds[] = (int)$g['id']; }
// 兜底：如果数据库中没有ID=1/17，则不做报错，仅提示
if (empty($targetGroupIds)) {
    echo "未发现可用的管理员组(1或17)，请先创建管理员用户组\n";
    exit(0);
}

// 为用户添加组关联（避免重复）
foreach ($targetGroupIds as $gid) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM fa_auth_group_access WHERE uid = ? AND group_id = ?");
    $stmt->execute([(int)$userRow['id'], $gid]);
    $exists = (int)$stmt->fetchColumn() > 0;
    if ($exists) {
        echo "已存在关联：uid={$userRow['id']} -> group_id={$gid}\n";
    } else {
        $pdo->prepare("INSERT INTO fa_auth_group_access(uid, group_id) VALUES(?, ?)")
            ->execute([(int)$userRow['id'], $gid]);
        echo "新增关联：uid={$userRow['id']} -> group_id={$gid}\n";
    }
}

// 输出最终该用户的所有组
$stmt = $pdo->prepare("SELECT aga.group_id, ag.name FROM fa_auth_group_access aga JOIN fa_auth_group ag ON aga.group_id=ag.id WHERE aga.uid=? ORDER BY aga.group_id");
$stmt->execute([(int)$userRow['id']]);
$finalGroups = $stmt->fetchAll();
echo "当前用户所属组：" . json_encode($finalGroups, JSON_UNESCAPED_UNICODE) . "\n";

echo "完成\n";
exit(0);
?>