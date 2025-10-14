<?php
// 自动生成统一字符集/排序规则迁移文件：将所有表统一为 utf8 / utf8_general_ci
// 用法：php scripts/generate_charset_migration.php

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);

// 兼容 application/database.php 中的 think\Env
if (!class_exists('EnvShim')) {
    class EnvShim {
        public static function get($name, $default = null) { return getenv($name) ?: $default; }
    }
}
if (!class_exists('think\\Env')) { class_alias('EnvShim', 'think\\Env'); }

$configPath = $root . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'database.php';
if (!file_exists($configPath)) { fwrite(STDERR, "找不到数据库配置文件: {$configPath}\n" ); exit(1); }
$dbConfig = include $configPath;
if (!isset($dbConfig['hostname'])) { $dbConfig = $dbConfig['connections']['mysql'] ?? $dbConfig; }

$host = $dbConfig['hostname'] ?? '127.0.0.1';
$port = (int)($dbConfig['hostport'] ?? 3306);
$dbname = $dbConfig['database'] ?? '';
$user = $dbConfig['username'] ?? '';
$pass = $dbConfig['password'] ?? '';
$charsetCfg = $dbConfig['charset'] ?? 'utf8';

if (!$dbname) { fwrite(STDERR, "数据库名未配置\n" ); exit(1); }

$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charsetCfg);
try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "连接数据库成功：host={$host},port={$port},dbname={$dbname}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "数据库连接失败：" . $e->getMessage() . "\n");
    exit(1);
}

// 目标字符集与排序规则（按用户天条：统一 utf8 / utf8_general_ci）
$TARGET_CHARSET = 'utf8';
$TARGET_COLLATION = 'utf8_general_ci';

// 查询需要修正的表（信息架构）
$sql = "SELECT t.TABLE_NAME, t.TABLE_COLLATION, c.CHARACTER_SET_NAME AS CHARSET
        FROM information_schema.TABLES AS t
        LEFT JOIN information_schema.COLLATIONS AS c ON t.TABLE_COLLATION = c.COLLATION_NAME
        WHERE t.TABLE_SCHEMA = DATABASE()
        ORDER BY t.TABLE_NAME";
$rows = $pdo->query($sql)->fetchAll();
$bad = [];
foreach ($rows as $r) {
    $tbl = $r['TABLE_NAME'];
    $coll = strtolower($r['TABLE_COLLATION'] ?? '');
    $char = strtolower($r['CHARSET'] ?? '');
    if ($char !== strtolower($TARGET_CHARSET) || $coll !== strtolower($TARGET_COLLATION)) {
        $bad[] = $tbl;
    }
}

if (empty($bad)) {
    echo "所有表已是 {$TARGET_CHARSET}/{$TARGET_COLLATION}，无需生成迁移。\n";
    exit(0);
}

// 生成迁移文件
$dir = $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations';
if (!is_dir($dir)) { @mkdir($dir, 0777, true); }
$ts = date('Ymd_His');
$filename = $dir . DIRECTORY_SEPARATOR . $ts . '_fix_all_tables_charset_to_utf8.sql';

$lines = [];
$lines[] = "-- 统一数据库与所有表的字符集/排序规则到 {$TARGET_CHARSET}/{$TARGET_COLLATION}";
$lines[] = "-- 生成时间: {$ts}";
$lines[] = "SET NAMES {$TARGET_CHARSET};";
$lines[] = "ALTER DATABASE `{$dbname}` CHARACTER SET {$TARGET_CHARSET} COLLATE {$TARGET_COLLATION};";
$lines[] = "";
foreach ($bad as $tbl) {
    $lines[] = sprintf("-- 修正表: %s", $tbl);
    // 使用 CONVERT 将所有字符型列统一转换
    $lines[] = sprintf("ALTER TABLE `%s` CONVERT TO CHARACTER SET %s COLLATE %s;", $tbl, $TARGET_CHARSET, $TARGET_COLLATION);
}
$content = implode("\n", $lines) . "\n";
file_put_contents($filename, $content);

echo "已生成迁移文件：{$filename}\n";
// 同时打印需修正的表清单
echo "需修正表数量: " . count($bad) . "\n";
echo json_encode([ 'fix_tables' => $bad ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . "\n";

exit(0);