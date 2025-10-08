<?php
// Simple MySQL patch runner using mysqli and backend/.env
// Usage: php backend/scripts/run_sql_patch.php [path_to_sql]

error_reporting(E_ALL);
ini_set('display_errors', '1');

function parseEnv($path)
{
    $env = [];
    if (!is_file($path)) {
        return $env;
    }
    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        // support formats: key = value, key=value
        $parts = preg_split('/\s*=\s*/', $line, 2);
        if (count($parts) === 2) {
            $env[$parts[0]] = $parts[1];
        }
    }
    return $env;
}

$repoRoot = dirname(__DIR__);
$envPath = $repoRoot . DIRECTORY_SEPARATOR . '.env';
$env = parseEnv($envPath);

$host = $env['hostname'] ?? '127.0.0.1';
$user = $env['username'] ?? 'root';
$pass = $env['password'] ?? '';
$db   = $env['database'] ?? '';
$port = isset($env['hostport']) ? (int)$env['hostport'] : 3306;
$charset = $env['charset'] ?? 'utf8mb4';

// Allow overriding via env vars
$host = getenv('DB_HOST') ?: $host;
$user = getenv('DB_USER') ?: $user;
$pass = getenv('DB_PASS') ?: $pass;
$db   = getenv('DB_NAME') ?: $db;
$port = getenv('DB_PORT') ? (int)getenv('DB_PORT') : $port;

$sqlFile = $argv[1] ?? ($repoRoot . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'patch_schema_price_pool_ws.sql');
if (!is_file($sqlFile)) {
    fwrite(STDERR, "SQL 文件不存在: {$sqlFile}\n");
    exit(2);
}

$sql = file_get_contents($sqlFile);
if ($sql === false || $sql === '') {
    fwrite(STDERR, "SQL 文件读取失败或为空: {$sqlFile}\n");
    exit(3);
}

// Connect
$mysqli = new mysqli($host, $user, $pass, $db, $port);
if ($mysqli->connect_errno) {
    fwrite(STDERR, sprintf("数据库连接失败 (%s): %s\n", $mysqli->connect_errno, $mysqli->connect_error));
    exit(4);
}
$mysqli->set_charset($charset);

// Enable multiple statements
if (!$mysqli->multi_query($sql)) {
    fwrite(STDERR, sprintf("执行失败 (errno=%d): %s\n", $mysqli->errno, $mysqli->error));
    $mysqli->close();
    exit(5);
}

// Drain all results to ensure full execution
do {
    if ($result = $mysqli->store_result()) {
        // we don't need the actual rows
        $result->free();
    }
    if ($mysqli->errno) {
        fwrite(STDERR, sprintf("执行过程中出错 (errno=%d): %s\n", $mysqli->errno, $mysqli->error));
        $mysqli->close();
        exit(6);
    }
} while ($mysqli->more_results() && $mysqli->next_result());

echo "✅ 补丁执行完成。数据库: {$db}\n";
echo "📄 SQL文件: {$sqlFile}\n";

$mysqli->close();
exit(0);
?>