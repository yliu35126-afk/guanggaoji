<?php
// 用于快速检查设备与分润配置绑定的完整性，并给出缺失项提示

function println($msg = '') { echo $msg . PHP_EOL; }

// 在未加载ThinkPHP的独立脚本里，提供 EnvStub 以兼容 application/database.php 中的 Env::get 调用
if (!class_exists('think\Env')) {
    class EnvStub {
        public static function get($name, $default = null)
        {
            $val = getenv($name);
            return $val !== false && $val !== null && $val !== '' ? $val : $default;
        }
    }
    class_alias('EnvStub', 'think\Env');
}

// 读取数据库配置
$configFile = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'database.php';
if (!file_exists($configFile)) {
    println('[ERROR] 未找到数据库配置文件: ' . $configFile);
    exit(1);
}
$dbConf = include $configFile;

$type = $dbConf['type'] ?? 'mysql';
$host = $dbConf['hostname'] ?? '127.0.0.1';
$port = $dbConf['hostport'] ?? '3306';
$dbname = $dbConf['database'] ?? '';
$user = $dbConf['username'] ?? '';
$pass = $dbConf['password'] ?? '';
$charset = $dbConf['charset'] ?? 'utf8';
$prefix = $dbConf['prefix'] ?? '';

if ($type !== 'mysql') {
    println('[WARN] 当前仅支持 MySQL 检查，检测到类型: ' . $type);
}

if (!$dbname) {
    println('[ERROR] 数据库名为空，请检查 application/database.php 配置');
    exit(1);
}

$dsn = trim($port) !== '' ? "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}" : "mysql:host={$host};dbname={$dbname};charset={$charset}";
try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Exception $e) {
    println('[ERROR] 连接数据库失败: ' . $e->getMessage());
    exit(1);
}

$deviceTable = $prefix . 'device';
$profitTable = $prefix . 'profit_config';

println('=== 分润绑定完整性检查开始 ===');
println('数据库: ' . $dbname . '  表前缀: ' . $prefix);

// 检查默认分润配置 ID=5 是否存在
$stmt = $pdo->query("SELECT id, status, config_data FROM `{$profitTable}` WHERE id = 5 LIMIT 1");
$defaultConfig = $stmt->fetch();
if (!$defaultConfig) {
    println('[ALERT] 未找到默认分润配置 ID=5');
} else {
    $statusText = isset($defaultConfig['status']) ? $defaultConfig['status'] : '(未知)';
    $hasData = !empty($defaultConfig['config_data']);
    println('[OK] 默认分润配置(ID=5) 存在，状态: ' . $statusText . '，config_data: ' . ($hasData ? '有数据' : '为空'));
}

// 抽取设备的分润绑定情况
$stmt = $pdo->query("SELECT device_id, install_location, profit_config_ids FROM `{$deviceTable}`");
$devices = $stmt->fetchAll();

$noBinding = [];
$noDefault5 = [];
$invalidJson = [];
$boundIdsSet = [];

foreach ($devices as $row) {
    $deviceId = $row['device_id'];
    $location = $row['install_location'] ?? '';
    $raw = $row['profit_config_ids'];

    if ($raw === null || $raw === '' || strtolower(trim($raw)) === 'null') {
        $noBinding[] = $deviceId;
        continue;
    }

    $ids = json_decode($raw, true);
    if (!is_array($ids)) {
        $invalidJson[] = $deviceId;
        continue;
    }
    // 归一化为整型并记录集合
    $ids = array_map('intval', $ids);
    foreach ($ids as $id) { $boundIdsSet[$id] = true; }

    if (!in_array(5, $ids, true)) {
        $noDefault5[] = $deviceId;
    }
}

println('设备总数: ' . count($devices));
println('未绑定任何分润配置的设备数: ' . count($noBinding));
println('分润配置字段非JSON/异常的设备数: ' . count($invalidJson));
println('未绑定默认分润配置(ID=5)的设备数: ' . count($noDefault5));

if (!empty($noBinding)) {
    println('示例(未绑定)设备: ' . implode(', ', array_slice($noBinding, 0, 10)) . (count($noBinding) > 10 ? ' ...' : ''));
}
if (!empty($invalidJson)) {
    println('示例(JSON异常)设备: ' . implode(', ', array_slice($invalidJson, 0, 10)) . (count($invalidJson) > 10 ? ' ...' : ''));
}
if (!empty($noDefault5)) {
    println('示例(未绑ID=5)设备: ' . implode(', ', array_slice($noDefault5, 0, 10)) . (count($noDefault5) > 10 ? ' ...' : ''));
}

// 检查设备中引用但在分润表不存在的ID
$boundIds = array_keys($boundIdsSet);
if (!empty($boundIds)) {
    $in = implode(',', array_map('intval', $boundIds));
    $stmt = $pdo->query("SELECT id, status FROM `{$profitTable}` WHERE id IN ({$in})");
    $existing = $stmt->fetchAll();
    $existsMap = [];
    foreach ($existing as $e) { $existsMap[(int)$e['id']] = $e; }

    $missing = [];
    $disabled = [];
    foreach ($boundIds as $bid) {
        if (!isset($existsMap[$bid])) {
            $missing[] = $bid;
        } else {
            // 若存在status字段且为禁用(0/disable)，标记
            $st = $existsMap[$bid]['status'] ?? null;
            if ($st !== null && (string)$st !== '1' && strtolower((string)$st) !== 'normal') {
                $disabled[] = $bid;
            }
        }
    }

    println('设备引用的分润配置ID总数: ' . count($boundIds));
    if (!empty($missing)) {
        println('[ALERT] 设备引用但分润表缺失的ID: ' . implode(', ', $missing));
    }
    if (!empty($disabled)) {
        println('[ALERT] 设备引用但被禁用的ID: ' . implode(', ', $disabled));
    }
}

println('=== 检查完成 ===');