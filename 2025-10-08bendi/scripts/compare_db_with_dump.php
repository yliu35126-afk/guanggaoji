<?php
/**
 * Compare DB schema with a local SQL dump and report which fields are missing online.
 * Also generate an additive SQL patch containing CREATE TABLE and ALTER TABLE ADD COLUMN statements
 * for ONLY the missing tables/columns (MySQL 5.7 compatible). If DB connection fails, generate a conditional
 * OFFLINE patch that uses IF NOT EXISTS for tables and information_schema checks for columns, so it can be safely
 * applied directly on production without causing errors.
 *
 * Usage:
 *   php scripts/compare_db_with_dump.php "/absolute/path/to/dump.sql"
 *   php scripts/compare_db_with_dump.php --host=127.0.0.1 --port=3306 --db=202510042239 --user=202510042239 --pass=202510042239 --charset=utf8 "/absolute/path/to/dump.sql"
 */

// Provide Env shim for think\Env used in application/database.php
if (!class_exists('think\\Env')) {
    class EnvShim {
        public static function get($name, $default = null) {
            $val = getenv($name);
            return ($val !== false && $val !== null && $val !== '') ? $val : $default;
        }
    }
    class_alias('EnvShim', 'think\\Env');
}

// Parse CLI options
$opts = [
    'host' => null,
    'port' => null,
    'db' => null,
    'user' => null,
    'pass' => null,
    'charset' => null,
    // new: offline dump-to-dump compare
    'source_dump' => null,
    'target_dump' => null,
];
foreach ($argv as $arg) {
    if (preg_match('/^--host=(.+)$/', $arg, $m)) { $opts['host'] = $m[1]; continue; }
    if (preg_match('/^--port=(\d+)$/', $arg, $m)) { $opts['port'] = (int)$m[1]; continue; }
    if (preg_match('/^--db=(.+)$/', $arg, $m)) { $opts['db'] = $m[1]; continue; }
    if (preg_match('/^--user=(.+)$/', $arg, $m)) { $opts['user'] = $m[1]; continue; }
    if (preg_match('/^--pass=(.+)$/', $arg, $m)) { $opts['pass'] = $m[1]; continue; }
    if (preg_match('/^--charset=(.+)$/', $arg, $m)) { $opts['charset'] = $m[1]; continue; }
    if (preg_match('/^--source-dump=(.+)$/', $arg, $m)) { $opts['source_dump'] = $m[1]; continue; }
    if (preg_match('/^--target-dump=(.+)$/', $arg, $m)) { $opts['target_dump'] = $m[1]; continue; }
}

$root = dirname(__DIR__); // backend/2025-10-08bendi
$configFile = $root . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'database.php';
if (!is_file($configFile)) {
    fwrite(STDERR, "找不到数据库配置文件: {$configFile}\n");
    exit(1);
}
$dbConfig = include $configFile;
if (!is_array($dbConfig)) {
    fwrite(STDERR, "无法解析数据库配置\n");
    exit(1);
}
// Normalize config (support both flat and connections.mysql)
if (!isset($dbConfig['hostname']) && isset($dbConfig['connections']['mysql'])) {
    $dbConfig = $dbConfig['connections']['mysql'];
}
$type = $dbConfig['type'] ?? 'mysql';
if ($type !== 'mysql') {
    fwrite(STDERR, "仅支持 mysql 数据库对比\n");
    exit(1);
}
$host = $opts['host'] ?? ($dbConfig['hostname'] ?? '127.0.0.1');
$port = isset($opts['port']) ? (int)$opts['port'] : (int)($dbConfig['hostport'] ?? 3306);
$dbname = $opts['db'] ?? ($dbConfig['database'] ?? '');
$user = $opts['user'] ?? ($dbConfig['username'] ?? '');
$pass = $opts['pass'] ?? ($dbConfig['password'] ?? '');
$charset = $opts['charset'] ?? ($dbConfig['charset'] ?? 'utf8');
if ($dbname === '') {
    fwrite(STDERR, "数据库名未配置，请在 application/database.php 配置 database 字段或通过 --db 指定\n");
    exit(1);
}

// Dump path: last non-option argv or default
$dumpPath = null;
for ($i = count($argv) - 1; $i >= 1; $i--) {
    if (substr($argv[$i], 0, 2) === '--') continue;
    $dumpPath = $argv[$i];
    break;
}
if ($dumpPath === null) {
    $dumpPath = $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . '202510042239 (3).sql';
}
if (!is_file($dumpPath)) {
    fwrite(STDERR, "找不到 SQL Dump 文件: {$dumpPath}\n");
    exit(1);
}
$sqlContent = file_get_contents($dumpPath);

// Optional offline dump-to-dump inputs
$sourceDumpPath = $opts['source_dump'] ?: null;
$targetDumpPath = $opts['target_dump'] ?: null;
$offlineCompareDumps = false;
$sourceContent = null;
$targetContent = null;
if ($sourceDumpPath && $targetDumpPath) {
    if (!is_file($sourceDumpPath)) { fwrite(STDERR, "找不到 source dump: {$sourceDumpPath}\n"); exit(1); }
    if (!is_file($targetDumpPath)) { fwrite(STDERR, "找不到 target dump: {$targetDumpPath}\n"); exit(1); }
    $sourceContent = file_get_contents($sourceDumpPath);
    $targetContent = file_get_contents($targetDumpPath);
    $offlineCompareDumps = true;
}

function extractCreateTableSQL($sqlContent, $table, $ifNotExists = false) {
    $pattern = '/CREATE\s+TABLE\s+`' . preg_quote($table, '/') . '`\s*\((?P<cols>.*?)\)\s*(?P<tail>ENGINE[^;]*);/si';
    if (preg_match($pattern, $sqlContent, $m)) {
        $colsBlock = $m['cols'];
        $tail = $m['tail'];
        // Force charset to utf8
        $tail = preg_replace('/CHARSET\s*=\s*\w+/i', 'CHARSET=utf8', $tail);
        $tail = preg_replace('/COLLATE\s*=\s*[^\s]+/i', 'COLLATE=utf8_general_ci', $tail);
        $create = $ifNotExists ? "CREATE TABLE IF NOT EXISTS `{$table}` (\n" : "CREATE TABLE `{$table}` (\n";
        return $create . $colsBlock . "\n) " . $tail . ";";
    }
    return null;
}

function parseDumpTables($sqlContent) {
    $tables = [];
    // Match CREATE TABLE `fa_xxx` ( ... ) ENGINE=...
    $pattern = '/CREATE\s+TABLE\s+`(?P<table>fa_[^`]+)`\s*\((?P<cols>.*?)\)\s*ENGINE/si';
    if (preg_match_all($pattern, $sqlContent, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $m) {
            $table = $m['table'];
            $colsBlock = $m['cols'];
            $cols = [];
            foreach (preg_split('/\r?\n/', $colsBlock) as $line) {
                // Column definition starts with backtick
                if (preg_match('/^\s*`([^`]+)`\s+(.+?)(,\s*)?$/u', $line, $cm)) {
                    $name = $cm[1];
                    $def = rtrim($cm[2]);
                    $cols[$name] = $def; // store full definition
                }
            }
            $tables[$table] = $cols;
        }
    }
    return $tables;
}

$dumpSchema = parseDumpTables($sqlContent);
if (empty($dumpSchema)) {
    fwrite(STDERR, "未能在 Dump 中解析到任何 fa_ 表的建表语句\n");
    exit(1);
}

// For offline compare: parse both schemas
$sourceSchema = null;
$targetSchema = null;
if ($offlineCompareDumps) {
    $sourceSchema = parseDumpTables($sourceContent);
    $targetSchema = parseDumpTables($targetContent);
    if (empty($sourceSchema)) { fwrite(STDERR, "源结构 dump 中未解析到 fa_ 表\n"); exit(1); }
    if (empty($targetSchema)) { fwrite(STDERR, "目标(线上) dump 中未解析到 fa_ 表\n"); exit(1); }
}

// Try Connect PDO (may fail) — skip when offlineCompareDumps
$pdo = null;
$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charset);
if (!$offlineCompareDumps) {
    try {
        $pdo = new PDO($dsn, $user, $pass, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } catch (Throwable $e) {
        fwrite(STDERR, "警告：数据库连接失败，转为生成离线条件补丁。原因：" . $e->getMessage() . "\n");
    }
}

function dbHasTable(PDO $pdo, $table) {
    $stmt = $pdo->prepare('SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = ?');
    $stmt->execute([$table]);
    $row = $stmt->fetch();
    return ((int)($row['c'] ?? 0)) > 0;
}

function dbColumns(PDO $pdo, $table) {
    $stmt = $pdo->prepare('SELECT COLUMN_NAME FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = ? ORDER BY ORDINAL_POSITION');
    $stmt->execute([$table]);
    $cols = [];
    foreach ($stmt->fetchAll() as $r) { $cols[] = $r['COLUMN_NAME']; }
    return $cols;
}

$missingTables = [];
$missingFields = [];
$extraFields = [];

if ($offlineCompareDumps) {
    // Compute differences: source -> target (what target is missing)
    foreach ($sourceSchema as $t => $colsFromSource) {
        if (!isset($targetSchema[$t])) {
            $missingTables[] = $t;
            $missingFields[$t] = array_keys($colsFromSource);
            continue;
        }
        $colsTarget = array_keys($targetSchema[$t]);
        $missing = array_values(array_diff(array_keys($colsFromSource), $colsTarget));
        if (!empty($missing)) { $missingFields[$t] = $missing; }
        // For reference: extras present in target but not source
        $extra = array_values(array_diff($colsTarget, array_keys($colsFromSource)));
        if (!empty($extra)) { $extraFields[$t] = $extra; }
    }
} else if ($pdo) {
    foreach ($dumpSchema as $table => $colsFromDump) {
        if (!dbHasTable($pdo, $table)) {
            $missingTables[] = $table;
            $missingFields[$table] = array_keys($colsFromDump);
            continue;
        }
        $colsOnline = dbColumns($pdo, $table);
        $missing = array_values(array_diff(array_keys($colsFromDump), $colsOnline));
        $extra = array_values(array_diff($colsOnline, array_keys($colsFromDump)));
        if (!empty($missing)) { $missingFields[$table] = $missing; }
        if (!empty($extra)) { $extraFields[$table] = $extra; }
    }
}

// Output result
if ($offlineCompareDumps) {
    echo "===== 离线Dump对比结果 =====\n";
    echo "源结构: {$sourceDumpPath}\n";
    echo "目标结构(线上备份): {$targetDumpPath}\n";
} else {
    echo "===== 数据库字段对比结果 (基于 {$dumpPath}) =====\n";
    printf("当前连接：host=%s, port=%d, db=%s, charset=%s\n", $host, $port, $dbname, $charset);
}

if (!empty($missingTables)) {
    echo "\n缺失的表：\n";
    foreach ($missingTables as $t) { echo "- {$t}\n"; }
}
if (!empty($missingFields)) {
    echo "\n线上数据库缺少的字段：\n";
    foreach ($missingFields as $t => $fields) {
        echo "- {$t}: " . (empty($fields) ? '(无)' : implode(', ', $fields)) . "\n";
    }
}
if (!empty($extraFields)) {
    echo "\n线上额外存在的字段（Dump 中未包含）：\n";
    foreach ($extraFields as $t => $fields) { echo "- {$t}: " . implode(', ', $fields) . "\n"; }
}

// Generate SQL patch
$patchDir = $root . DIRECTORY_SEPARATOR . 'scripts' . DIRECTORY_SEPARATOR . 'out';
if (!is_dir($patchDir)) { @mkdir($patchDir, 0777, true); }
$timestamp = date('Ymd_His');
$mode = $offlineCompareDumps ? 'dumpdiff' : ($pdo ? 'online' : 'offline');
$patchPath = $patchDir . DIRECTORY_SEPARATOR . "schema_patch_{$dbname}_{$mode}_{$timestamp}.sql";

$patchSQL = "-- Schema patch generated at {$timestamp}\n";
$patchSQL .= "-- Target DB: {$dbname}\n";
$patchSQL .= $offlineCompareDumps ? ("-- Source dump: {$sourceDumpPath}\n-- Target dump: {$targetDumpPath}\n") : "";
$patchSQL .= "-- Mode: {$mode}\n";
$patchSQL .= "-- Charset enforced: utf8\n\n";

if ($offlineCompareDumps) {
    // CREATE missing tables from source
    foreach ($missingTables as $t) {
        $createSQL = extractCreateTableSQL($sourceContent, $t, true);
        if ($createSQL) {
            $createSQL = preg_replace('/utf8mb4/i', 'utf8', $createSQL);
            $createSQL = preg_replace('/utf8mb4_general_ci/i', 'utf8_general_ci', $createSQL);
            $patchSQL .= $createSQL . "\n\n";
        }
    }
    // Conditional add missing columns from source into target DB when applying
    foreach ($missingFields as $t => $fields) {
        if (in_array($t, $missingTables, true)) { continue; }
        foreach ($fields as $col) {
            $def = $sourceSchema[$t][$col] ?? null;
            if (!$def) { continue; }
            $defNorm = preg_replace('/utf8mb4/i', 'utf8', $def);
            $defNorm = preg_replace('/utf8mb4_general_ci/i', 'utf8_general_ci', $defNorm);
            $identifierTable = '`' . str_replace('`', '``', $t) . '`';
            $identifierColumn = '`' . str_replace('`', '``', $col) . '`';
            $patchSQL .= "SET @exists := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '" . $t . "' AND column_name = '" . $col . "');\n";
            $patchSQL .= "SET @sql := IF(@exists = 0, 'ALTER TABLE " . $identifierTable . " ADD COLUMN " . $identifierColumn . " " . str_replace("'", "''", $defNorm) . "', 'SELECT 1');\n";
            $patchSQL .= "PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;\n\n";
        }
    }
} else if ($pdo) {
    // ONLINE precise patch: only missing tables and columns
    foreach ($missingTables as $t) {
        $createSQL = extractCreateTableSQL($sqlContent, $t);
        if ($createSQL) {
            $createSQL = preg_replace('/utf8mb4/i', 'utf8', $createSQL);
            $createSQL = preg_replace('/utf8mb4_general_ci/i', 'utf8_general_ci', $createSQL);
            $patchSQL .= $createSQL . "\n\n";
        }
    }
    foreach ($missingFields as $t => $fields) {
        if (in_array($t, $missingTables, true)) { continue; }
        foreach ($fields as $col) {
            $def = $dumpSchema[$t][$col] ?? null;
            if (!$def) { continue; }
            $defNorm = preg_replace('/utf8mb4/i', 'utf8', $def);
            $defNorm = preg_replace('/utf8mb4_general_ci/i', 'utf8_general_ci', $defNorm);
            $patchSQL .= sprintf("ALTER TABLE `%s` ADD COLUMN `%s` %s;\n", $t, $col, $defNorm);
        }
    }
} else {
    // OFFLINE unconditional-safe patch using info_schema checks
    foreach ($dumpSchema as $t => $cols) {
        $createSQL = extractCreateTableSQL($sqlContent, $t, true);
        if ($createSQL) {
            $createSQL = preg_replace('/utf8mb4/i', 'utf8', $createSQL);
            $createSQL = preg_replace('/utf8mb4_general_ci/i', 'utf8_general_ci', $createSQL);
            $patchSQL .= $createSQL . "\n\n";
        }
        foreach ($cols as $col => $def) {
            $defNorm = preg_replace('/utf8mb4/i', 'utf8', $def);
            $defNorm = preg_replace('/utf8mb4_general_ci/i', 'utf8_general_ci', $defNorm);
            $identifierTable = '`' . str_replace('`', '``', $t) . '`';
            $identifierColumn = '`' . str_replace('`', '``', $col) . '`';
            $patchSQL .= "SET @exists := (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = '" . $t . "' AND column_name = '" . $col . "');\n";
            $patchSQL .= "SET @sql := IF(@exists = 0, 'ALTER TABLE " . $identifierTable . " ADD COLUMN " . $identifierColumn . " " . str_replace("'", "''", $defNorm) . "', 'SELECT 1');\n";
            $patchSQL .= "PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;\n\n";
        }
    }
}

// Write patch with fallback
$writeOk = @file_put_contents($patchPath, $patchSQL);
if ($writeOk === false) {
    // fallback to scripts dir
    $fallbackDir = $root . DIRECTORY_SEPARATOR . 'scripts';
    $fallbackPath = $fallbackDir . DIRECTORY_SEPARATOR . "schema_patch_{$dbname}_{$mode}_{$timestamp}.sql";
    $writeOk2 = @file_put_contents($fallbackPath, $patchSQL);
    if ($writeOk2 === false) {
        // final fallback: project root
        $fallbackDir2 = $root;
        $fallbackPath2 = $fallbackDir2 . DIRECTORY_SEPARATOR . "schema_patch_{$dbname}_{$mode}_{$timestamp}.sql";
        $writeOk3 = @file_put_contents($fallbackPath2, $patchSQL);
        if ($writeOk3 === false) {
            fwrite(STDERR, "写入补丁文件失败：请检查目录权限。已将补丁内容输出到标准输出。\n\n");
            echo $patchSQL . "\n";
            exit(0);
        } else {
            echo "\n已生成补丁文件（回退路径）：{$fallbackPath2}\n";
            echo "对比完成。\n";
            exit(0);
        }
    } else {
        echo "\n已生成补丁文件（回退路径）：{$fallbackPath}\n";
        echo "对比完成。\n";
        exit(0);
    }
}

echo "\n已生成补丁文件：{$patchPath}\n";
echo "对比完成。\n";