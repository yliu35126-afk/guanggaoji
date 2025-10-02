<?php
// 从备份 SQL 文件恢复表 fa_auth_rule（结构与数据）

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

$sqlFile = $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . '2025-09-29.sql';
if (!file_exists($sqlFile)) {
    fwrite(STDERR, "备份 SQL 文件不存在：{$sqlFile}\n");
    exit(1);
}

// 从备份中提取 fa_auth_rule 的 CREATE TABLE 与 INSERT 语句
function extractAuthRuleStatements(string $path): array {
    $fh = fopen($path, 'r');
    if (!$fh) { throw new RuntimeException("无法打开 SQL 文件: {$path}"); }

    $createSql = '';
    $insertSqls = [];
    $collectCreate = false;
    $collectInsert = false;
    $buffer = '';

    while (($line = fgets($fh)) !== false) {
        $trim = trim($line);
        if ($trim === '' || strpos($trim, '--') === 0) { continue; }

        if (!$collectCreate && preg_match('/^CREATE\s+TABLE\s+`fa_auth_rule`/i', $line)) {
            $collectCreate = true;
            $buffer = $line;
            continue;
        }
        if ($collectCreate) {
            $buffer .= $line;
            if (strpos($line, ';') !== false) {
                $createSql = $buffer;
                $collectCreate = false;
                $buffer = '';
                continue;
            }
            continue;
        }

        if (!$collectInsert && preg_match('/^INSERT\s+INTO\s+`fa_auth_rule`/i', $line)) {
            $collectInsert = true;
            $buffer = $line;
            continue;
        }
        if ($collectInsert) {
            $buffer .= $line;
            if (strpos($line, ';') !== false) {
                $insertSqls[] = $buffer;
                $collectInsert = false;
                $buffer = '';
                continue;
            }
            continue;
        }
    }
    fclose($fh);

    return [$createSql, $insertSqls];
}

[$createSql, $insertSqls] = extractAuthRuleStatements($sqlFile);
if (!$createSql) {
    fwrite(STDERR, "未在备份文件中找到 fa_auth_rule 的 CREATE TABLE 语句\n");
    exit(1);
}
if (!$insertSqls) {
    echo "警告：未找到 fa_auth_rule 的 INSERT 语句，可能是空表备份或数据在其它文件\n";
}

// 关闭外键、清理并重建表结构
try {
    $pdo->exec("SET FOREIGN_KEY_CHECKS=0");
    $pdo->exec("DROP TABLE IF EXISTS `fa_auth_rule`");
    $pdo->exec($createSql);
    echo "已重建表结构：fa_auth_rule\n";
} catch (Throwable $e) {
    fwrite(STDERR, "重建表结构失败：" . $e->getMessage() . "\n");
    exit(1);
}

// 批量插入数据（可能较大，一条条执行）
$inserted = 0;
foreach ($insertSqls as $stmt) {
    try {
        $pdo->exec($stmt);
        $inserted++;
    } catch (Throwable $e) {
        // 某些备份工具可能带有 LOCK/UNLOCK 片段，这里只打印警告
        echo "WARN 插入失败：" . $e->getMessage() . " | SQL片段: " . substr($stmt, 0, 100) . "...\n";
    }
}

// 统计行数
try {
    $count = (int)$pdo->query("SELECT COUNT(*) AS c FROM `fa_auth_rule`")->fetchColumn();
    echo "导入完成，fa_auth_rule 当前记录数：{$count} （执行插入语句数：{$inserted}）\n";
} catch (Throwable $e) {
    echo "WARN 统计失败：" . $e->getMessage() . "\n";
}

exit(0);