<?php
// Verify DB patch status using backend/.env
// Usage: php backend/scripts/check_patch.php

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

$mysqli = new mysqli($host, $user, $pass, $db, $port);
if ($mysqli->connect_errno) {
    fwrite(STDERR, sprintf("数据库连接失败 (%s): %s\n", $mysqli->connect_errno, $mysqli->connect_error));
    exit(4);
}
$mysqli->set_charset($charset);

function scalar($mysqli, $sql) {
    if (!$res = $mysqli->query($sql)) {
        return null;
    }
    $row = $res->fetch_row();
    $res->free();
    return $row ? $row[0] : null;
}

$data = [];
$data['database'] = $db;
$data['fa_order.openid'] = (int)scalar($mysqli, "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_order' AND COLUMN_NAME='openid'");
$data['fa_order.prize_id'] = (int)scalar($mysqli, "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_order' AND COLUMN_NAME='prize_id'");
$data['fa_order.prize_id_default'] = scalar($mysqli, "SELECT COLUMN_DEFAULT FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_order' AND COLUMN_NAME='prize_id'");
$data['fa_order.idx_openid_device'] = (int)scalar($mysqli, "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_order' AND INDEX_NAME='idx_openid_device'");

$data['fa_device.device_code'] = (int)scalar($mysqli, "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_device' AND COLUMN_NAME='device_code'");
$data['fa_device.device_id'] = (int)scalar($mysqli, "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_device' AND COLUMN_NAME='device_id'");
$data['fa_device.idx_device_code'] = (int)scalar($mysqli, "SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_device' AND INDEX_NAME='idx_device_code'");

$data['fa_admin.balance'] = (int)scalar($mysqli, "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_admin' AND COLUMN_NAME='balance'");
$data['fa_profit_record.exists'] = (int)scalar($mysqli, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_profit_record'");
$data['fa_config.exists'] = (int)scalar($mysqli, "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='".$mysqli->real_escape_string($db)."' AND TABLE_NAME='fa_config'");
$data['fa_prize.missing_profit_config'] = scalar($mysqli, "SELECT COUNT(*) FROM fa_prize WHERE profit_config_id IS NULL OR profit_config_id=0");

echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";

$mysqli->close();
?>