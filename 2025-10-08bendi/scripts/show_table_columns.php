<?php
// 显示指定表的列结构：php scripts/show_table_columns.php fa_device
if (!class_exists('think\\Env')) {
    class EnvStub { public static function get($k, $d=null){ return $d; } }
    class_alias('EnvStub', 'think\\Env');
}
$root = dirname(__DIR__);
$dbConfig = include $root . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'database.php';
if (!is_array($dbConfig)) { fwrite(STDERR, "无法读取数据库配置\n"); exit(1); }
if (($dbConfig['type'] ?? 'mysql') !== 'mysql') { fwrite(STDERR, "仅支持 mysql\n"); exit(1); }

$host = $dbConfig['hostname'] ?? '127.0.0.1';
$port = (int)($dbConfig['hostport'] ?? 3306);
$dbname = $dbConfig['database'] ?? '';
$user = $dbConfig['username'] ?? '';
$pass = $dbConfig['password'] ?? '';
$charset = $dbConfig['charset'] ?? 'utf8mb4';
$dsn = $port ? "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}" : "mysql:host={$host};dbname={$dbname};charset={$charset}";
$table = $argv[1] ?? '';
if (!$table) { fwrite(STDERR, "用法：php scripts/show_table_columns.php <table>\n"); exit(2); }

$pdo = new PDO($dsn, $user, $pass, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
$stmt = $pdo->query("SHOW COLUMNS FROM `{$table}`");
$rows = $stmt->fetchAll();
foreach ($rows as $r) {
    echo sprintf("%-24s %-16s %s\n", $r['Field'], $r['Type'], ($r['Null']==='NO'?'NOT NULL':'NULL'));
}