<?php
// Audit script: scan for residual defaults beyond DEV_TEST_DEFAULT + config_id=26 (0.01)
// Usage: php scripts/audit_default_residue.php

function loadEnv($baseDir) {
    $envFiles = [
        $baseDir . DIRECTORY_SEPARATOR . '.env',
        $baseDir . DIRECTORY_SEPARATOR . '.env.prod',
        $baseDir . DIRECTORY_SEPARATOR . '.env.example',
        $baseDir . DIRECTORY_SEPARATOR . '.env.prod.example',
    ];
    $env = [];
    foreach ($envFiles as $file) {
        if (!file_exists($file)) continue;
        $lines = file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        foreach ($lines as $line) {
            if (strpos(trim($line), '#') === 0) continue;
            $parts = explode('=', $line, 2);
            if (count($parts) === 2) {
                $key = trim($parts[0]);
                $val = trim($parts[1]);
                $val = trim($val, "\"' ");
                $env[$key] = $val;
            }
        }
        // Prefer real env over example
        if (strpos($file, '.example') === false) break;
    }
    return $env;
}

function connectPdo($env) {
    // Prefer ThinkPHP database.* keys, fallback to DB_*
    $host = $env['database.hostname'] ?? ($env['DB_HOST'] ?? '127.0.0.1');
    $port = $env['database.hostport'] ?? ($env['DB_PORT'] ?? '3306');
    $dbname = $env['database.database'] ?? ($env['DB_NAME'] ?? ($env['DB_DATABASE'] ?? 'beifenxianshang'));
    $user = $env['database.username'] ?? ($env['DB_USER'] ?? ($env['DB_USERNAME'] ?? 'beifenxianshang'));
    $pass = $env['database.password'] ?? ($env['DB_PASS'] ?? ($env['DB_PASSWORD'] ?? 'beifenxianshang'));
    $charset = $env['database.charset'] ?? ($env['DB_CHARSET'] ?? 'utf8mb4');
    $dsn = "mysql:host=$host;port=$port;dbname=$dbname;charset=$charset";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    return $pdo;
}

function jsonContains26($json) {
    if ($json === null || $json === '') return false;
    $decoded = json_decode($json, true);
    if (json_last_error() !== JSON_ERROR_NONE) return false;
    if (is_array($decoded)) {
        foreach ($decoded as $v) {
            if ((string)$v === '26' || (int)$v === 26) return true;
        }
    }
    return false;
}

function section($title) {
    echo "\n==== $title ====\n";
}

$baseDir = __DIR__ . DIRECTORY_SEPARATOR . '..';
$env = loadEnv($baseDir);
try {
    $pdo = connectPdo($env);
} catch (Exception $e) {
    fwrite(STDERR, "[ERROR] DB connect failed: " . $e->getMessage() . "\n");
    exit(2);
}

// 1) Devices with config_id=26 excluding DEV_TEST_DEFAULT
section('Devices bound to config_id=26 excluding DEV_TEST_DEFAULT');
$rows = $pdo->query("SELECT device_id, name, config_id, status FROM fa_device WHERE config_id=26 AND device_id<>'DEV_TEST_DEFAULT'")->fetchAll();
echo "count=" . count($rows) . "\n";
foreach ($rows as $r) {
    echo sprintf("- %s | name=%s | status=%s\n", $r['device_id'], $r['name'] ?? '', $r['status'] ?? '');
}

// 2) Devices whose profit_config_ids include 26 (JSON), excluding DEV_TEST_DEFAULT
section('Devices whose profit_config_ids include 26 (excluding DEV_TEST_DEFAULT)');
$rows2 = $pdo->query("SELECT device_id, name, profit_config_ids FROM fa_device WHERE profit_config_ids IS NOT NULL AND profit_config_ids<>''")->fetchAll();
$hits = [];
foreach ($rows2 as $r) {
    if ($r['device_id'] === 'DEV_TEST_DEFAULT') continue;
    if (jsonContains26($r['profit_config_ids'])) {
        $hits[] = $r;
    }
}
echo "count=" . count($hits) . "\n";
foreach ($hits as $r) {
    echo sprintf("- %s | name=%s | profit_config_ids=%s\n", $r['device_id'], $r['name'] ?? '', $r['profit_config_ids']);
}

// 3) Profit configs where lottery_amount=0.01 but id!=26
section('Profit configs with lottery_amount=0.01, id!=26');
$rows3 = $pdo->query("SELECT id, lottery_amount FROM fa_profit_config WHERE lottery_amount='0.01' AND id<>26")->fetchAll();
echo "count=" . count($rows3) . "\n";
foreach ($rows3 as $r) {
    echo sprintf("- id=%d | amount=%s\n", $r['id'], $r['lottery_amount'] ?? '');
}

// 4) Prizes where activity_price=0.01 but profit_config_id!=26 (likely residual defaults)
section('Prizes with activity_price=0.01 and profit_config_id!=26');
$rows4 = $pdo->query("SELECT id, prize_name, profit_config_id, activity_price, status FROM fa_prize WHERE activity_price='0.01' AND (profit_config_id IS NULL OR profit_config_id<>26) LIMIT 50")->fetchAll();
$count4 = $pdo->query("SELECT COUNT(*) AS c FROM fa_prize WHERE activity_price='0.01' AND (profit_config_id IS NULL OR profit_config_id<>26)")->fetch()['c'] ?? 0;
$cnt4 = (int)$count4;
echo "count=$cnt4 (showing up to 50)\n";
foreach ($rows4 as $r) {
    echo sprintf("- id=%d | name=%s | profit_cfg=%s | status=%s\n", $r['id'], $r['prize_name'] ?? '', $r['profit_config_id'] ?? 'NULL', $r['status'] ?? '');
}

// 5) Prizes in profit_config_id=26 but activity_price!=0.01 (inconsistent default pool pricing)
section('Prizes in profit_config_id=26 but activity_price!=0.01');
$count5 = $pdo->query("SELECT COUNT(*) AS c FROM fa_prize WHERE profit_config_id=26 AND activity_price<>'0.01'")->fetch()['c'] ?? 0;
$cnt5 = (int)$count5;
echo "count=$cnt5\n";
$rows5 = $pdo->query("SELECT id, prize_name, activity_price, status FROM fa_prize WHERE profit_config_id=26 AND activity_price<>'0.01' LIMIT 50")->fetchAll();
foreach ($rows5 as $r) {
    echo sprintf("- id=%d | name=%s | price=%s | status=%s\n", $r['id'], $r['prize_name'] ?? '', $r['activity_price'] ?? '', $r['status'] ?? '');
}

// 6) Optional: Orders or bindings referencing config_id=26 from non-default device (lightweight check)
section('Orders referencing config_id=26 from non-default device (last 50)');
try {
    $rows6 = $pdo->query("SELECT id, device_id, config_id, amount FROM fa_order WHERE config_id=26 AND device_id<>'DEV_TEST_DEFAULT' ORDER BY id DESC LIMIT 50")->fetchAll();
    echo "count=" . count($rows6) . "\n";
    foreach ($rows6 as $r) {
        echo sprintf("- order=%d | device=%s | amount=%s\n", $r['id'], $r['device_id'] ?? '', $r['amount'] ?? '');
    }
} catch (Exception $e) {
    echo "[warn] fa_order table not available or schema differs: " . $e->getMessage() . "\n";
}

// Summary
section('Summary');
echo "devices_cfg26_excluding_default=" . count($rows) . "\n";
echo "devices_profit_config_contains_26=" . count($hits) . "\n";
echo "profit_configs_price_001_not_26=" . count($rows3) . "\n";
echo "prizes_price_001_not_cfg26=" . $cnt4 . "\n";
echo "prizes_cfg26_not_price_001=" . $cnt5 . "\n";

echo "\nAudit completed.\n";