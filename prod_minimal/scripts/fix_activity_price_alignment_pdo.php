<?php
// Standalone PDO script to align prize.activity_price and backfill original_price
// Reads .env or .env.example for DB credentials.

function parseEnv($path){
    $vars = [];
    if (!is_file($path)) return $vars;
    foreach (file($path) as $line){
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $parts = explode('=', $line, 2);
        if (count($parts) === 2){
            $key = trim($parts[0]);
            $val = trim($parts[1]);
            // strip quotes
            $val = trim($val, "\"' ");
            $vars[$key] = $val;
        }
    }
    return $vars;
}

$base = __DIR__ . '/..';
$env = parseEnv($base . '/.env');
if (empty($env)) {
    $env = parseEnv($base . '/.env.example');
}

$host = $env['database.hostname'] ?? '127.0.0.1';
$db   = $env['database.database'] ?? 'beifenxianshang';
$user = $env['database.username'] ?? 'beifenxianshang';
$pass = $env['database.password'] ?? 'beifenxianshang';
$port = intval($env['database.hostport'] ?? 3306);
$charset = $env['database.charset'] ?? 'utf8mb4';
$prefix = $env['database.prefix'] ?? 'fa_';

$dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
$options = [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
];

try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (Throwable $e) {
    fwrite(STDERR, "[ERR] DB connect failed: " . $e->getMessage() . "\n");
    exit(1);
}

function execAndReport(PDO $pdo, $sql, $label){
    try {
        $affected = $pdo->exec($sql);
        echo "[OK] $label affected_rows=" . intval($affected) . "\n";
    } catch (Throwable $e) {
        echo "[ERR] $label: " . $e->getMessage() . "\n";
    }
}

try { $pdo->beginTransaction(); } catch (Throwable $e) { /* ignore */ }

$prize = $prefix . 'prize';
$profit = $prefix . 'profit_config';

// 1) 主对齐：activity_price = profit_config.lottery_amount
execAndReport($pdo,
    "UPDATE {$prize} p JOIN {$profit} pc ON p.profit_config_id = pc.id 
     SET p.activity_price = ROUND(pc.lottery_amount, 2)
     WHERE p.profit_config_id IS NOT NULL",
    'align activity_price by profit_config'
);

// 2) 兜底：无绑定价池且活动价为空/0，用 original_price 回填
execAndReport($pdo,
    "UPDATE {$prize} SET activity_price = ROUND(original_price, 2)
     WHERE (profit_config_id IS NULL OR profit_config_id=0)
       AND (activity_price IS NULL OR activity_price=0)
       AND original_price IS NOT NULL",
    'fallback activity_price to original_price when no profit_config'
);

// 3) 原价缺失回填：优先 price，其次 winning_probability
execAndReport($pdo,
    "UPDATE {$prize} SET original_price = price
     WHERE (original_price IS NULL OR original_price=0) AND price IS NOT NULL",
    'backfill original_price from price'
);
execAndReport($pdo,
    "UPDATE {$prize} SET original_price = winning_probability
     WHERE (original_price IS NULL OR original_price=0) AND winning_probability IS NOT NULL",
    'backfill original_price from winning_probability'
);

// 4) 两位小数规范化
execAndReport($pdo,
    "UPDATE {$prize} SET activity_price = ROUND(activity_price, 2), original_price = ROUND(original_price, 2)",
    'normalize decimals'
);

try { $pdo->commit(); } catch (Throwable $e) { /* ignore */ }

echo "Done.\n";