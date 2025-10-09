<?php
// 将所有角色组权限设置为通配符"*"并置为normal状态
// 用法：php scripts/set_all_groups_wildcard.php

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);

// 兜底 Env，以便复用 application/database.php 配置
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
if (!class_exists('think\Env')) {
    class_alias('EnvStub', 'think\Env');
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

try {
    $affected = $pdo->exec("UPDATE fa_auth_group SET rules='*', status='normal'");
    echo "已将所有用户组权限设置为'*'，并状态置为normal。受影响行数：" . (int)$affected . "\n";
} catch (Throwable $e) {
    fwrite(STDERR, "更新用户组权限失败：" . $e->getMessage() . "\n");
    exit(1);
}

// 打印前10个用户组以确认效果
try {
    $stmt = $pdo->query("SELECT id,name,rules,status FROM fa_auth_group ORDER BY id ASC LIMIT 10");
    $rows = $stmt->fetchAll();
    foreach ($rows as $g) {
        echo "ID={$g['id']} 名称={$g['name']} 规则={$g['rules']} 状态={$g['status']}\n";
    }
} catch (Throwable $e) {
    echo "WARN 读取用户组信息失败：" . $e->getMessage() . "\n";
}

exit(0);
?>