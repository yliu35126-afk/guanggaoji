<?php
// Cleanup script: remove default 26 bindings from devices (excluding DEV_TEST_DEFAULT)
// - Unset config_id=26 on non-default devices
// - Remove 26 from profit_config_ids JSON / CSV
// Usage: php scripts/cleanup_remove_default26.php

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
        if (strpos($file, '.example') === false) break;
    }
    return $env;
}

function connectPdo($env) {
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

function section($title) { echo "\n==== $title ====\n"; }

$baseDir = __DIR__ . DIRECTORY_SEPARATOR . '..';
$env = loadEnv($baseDir);
$pdo = connectPdo($env);

section('Stage 1: Unset config_id=26 on non-default devices');
$selectStmt = $pdo->query("SELECT device_id, config_id FROM fa_device WHERE config_id=26 AND device_id<>'DEV_TEST_DEFAULT'");
$devices = $selectStmt->fetchAll();
echo "target_count=" . count($devices) . "\n";
$unsetNullStmt = $pdo->prepare("UPDATE fa_device SET config_id=NULL WHERE device_id=? AND config_id=26");
$unsetZeroStmt = $pdo->prepare("UPDATE fa_device SET config_id=0 WHERE device_id=? AND config_id=26");
$ok = 0; $fallbackZero = 0; $errs = 0;
foreach ($devices as $d) {
    $id = $d['device_id'];
    try {
        $unsetNullStmt->execute([$id]);
        $ok++;
        echo "- unset config_id=NULL for $id\n";
    } catch (Exception $e) {
        try {
            $unsetZeroStmt->execute([$id]);
            $fallbackZero++;
            echo "- unset config_id=0 (fallback) for $id\n";
        } catch (Exception $e2) {
            $errs++;
            echo "[ERR] failed to unset config_id for $id: " . $e2->getMessage() . "\n";
        }
    }
}
echo "updated_null=$ok fallback_zero=$fallbackZero errors=$errs\n";

section('Stage 2: Remove 26 from profit_config_ids on non-default devices');
$rows2 = $pdo->query("SELECT device_id, profit_config_ids FROM fa_device WHERE device_id<>'DEV_TEST_DEFAULT' AND profit_config_ids IS NOT NULL AND profit_config_ids<>''")->fetchAll();
$updateStmt = $pdo->prepare("UPDATE fa_device SET profit_config_ids=? WHERE device_id=?");
$changed = 0; $skipped = 0;
foreach ($rows2 as $r) {
    $id = $r['device_id'];
    $raw = trim((string)$r['profit_config_ids']);
    $updated = null;
    // Try JSON array
    $decoded = json_decode($raw, true);
    if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
        $filtered = [];
        foreach ($decoded as $v) {
            if ((string)$v === '26' || (int)$v === 26) continue;
            $filtered[] = $v;
        }
        $updated = json_encode(array_values($filtered), JSON_UNESCAPED_UNICODE);
    } else {
        // Try CSV list like "26,32,34"
        $parts = preg_split('/[\s,]+/', $raw);
        $filtered = [];
        foreach ($parts as $p) {
            $p = trim($p);
            if ($p === '' || $p === '26') continue;
            if (is_numeric($p) && (int)$p === 26) continue;
            $filtered[] = $p;
        }
        $updated = implode(',', $filtered);
    }
    if ($updated === $raw) { $skipped++; continue; }
    try {
        $updateStmt->execute([$updated, $id]);
        $changed++;
        echo "- removed 26 from profit_config_ids for $id -> $updated\n";
    } catch (Exception $e) {
        echo "[ERR] update profit_config_ids for $id failed: " . $e->getMessage() . "\n";
    }
}
echo "changed=$changed skipped=$skipped\n";

section('Done');
$summary = [
    'unset_cfg26_null' => $ok,
    'unset_cfg26_zero' => $fallbackZero,
    'unset_errors' => $errs,
    'profit_ids_changed' => $changed,
    'profit_ids_skipped' => $skipped,
];
echo json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";