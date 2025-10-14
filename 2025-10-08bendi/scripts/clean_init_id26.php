<?php
// 系统数据清理：保留一套默认设备和 config_id=26 的产品，其余全部清理为初始化状态
// 运行：php scripts/clean_init_id26.php
// 严格遵循：不执行 ALTER/DROP/CREATE，仅用 DELETE，确保 utf8，无乱码

if (version_compare(PHP_VERSION, '7.0.0', '<')) {
    fwrite(STDERR, "需要 PHP 7.0+\n");
    exit(1);
}

// 读取数据库配置
$root = dirname(__DIR__);
$dbConfigPath = $root . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'database.php';
if (!file_exists($dbConfigPath)) {
    fwrite(STDERR, "找不到数据库配置文件：application/database.php\n");
    exit(1);
}

// 为独立脚本环境提供 think\\Env 兼容桩，避免 include database.php 报错
if (!class_exists('think\\Env')) {
    if (!class_exists('EnvShim')) {
        class EnvShim {
            public static function get($name, $default = null) {
                $val = getenv($name);
                return $val !== false && $val !== '' ? $val : $default;
            }
        }
    }
    class_alias('EnvShim', 'think\\Env');
}

$dbConfig = include $dbConfigPath;
if (!is_array($dbConfig)) {
    fwrite(STDERR, "数据库配置格式错误\n");
    exit(1);
}
// 兼容部分项目使用 connections/mysql 的写法
if (!isset($dbConfig['hostname']) && isset($dbConfig['connections']['mysql'])) {
    $dbConfig = $dbConfig['connections']['mysql'];
}

$host = $dbConfig['hostname'] ?? '127.0.0.1';
$port = (int)($dbConfig['hostport'] ?? 3306);
$dbname = $dbConfig['database'] ?? '';
$user = $dbConfig['username'] ?? '';
$pass = $dbConfig['password'] ?? '';
$charset = $dbConfig['charset'] ?? 'utf8'; // 按用户天条统一使用 utf8
$prefix = $dbConfig['prefix'] ?? 'fa_';

if (!$dbname) { fwrite(STDERR, "数据库名未配置\n"); exit(1); }
$dsn = $port ? "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}" : "mysql:host={$host};dbname={$dbname};charset={$charset}";

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("SET NAMES {$charset}");
    echo "连接数据库成功：host={$host}, port={$port}, dbname={$dbname}, charset={$charset}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "数据库连接失败：" . $e->getMessage() . "\n");
    exit(1);
}

// 表存在性检查函数，避免删除不存在表报错
function tableExists(PDO $pdo, $db, $tableName) {
    $sql = "SELECT COUNT(*) AS c FROM information_schema.tables WHERE table_schema = :db AND table_name = :t";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':db' => $db, ':t' => $tableName]);
    $row = $stmt->fetch();
    return ((int)($row['c'] ?? 0)) > 0;
}

$table = function($name) use ($prefix) { return $prefix . $name; };
$T = [
    'device' => $table('device'),
    'prize' => $table('prize'),
    'profit_config' => $table('profit_config'),
    'order' => $table('order'),
    'profit_record' => $table('profit_record'),
    'command' => $table('command'),
    'user' => $table('user'),
    'user_money_log' => $table('user_money_log'),
    'profit_payment_log' => $table('profit_payment_log'),
];

$keepConfigId = 26;
$defaultDeviceId = 'DEV_TEST_DEFAULT';

try {
    $pdo->beginTransaction();

    // 1) 确保存在 config_id=26 的分润配置（如不存在则创建占位配置）
    $stmt = $pdo->prepare("SELECT id, config_name, lottery_amount, status FROM {$T['profit_config']} WHERE id = ? LIMIT 1");
    $stmt->execute([$keepConfigId]);
    $cfg = $stmt->fetch();

    if (!$cfg) {
        // 创建占位配置（显式指定 id=26），不使用 DDL，仅 INSERT
        $sql = "INSERT INTO {$T['profit_config']} (id, config_name, lottery_amount, config_data, status, createtime, updatetime)
                VALUES (:id, '初始化配置-26', 0.01, JSON_OBJECT('version','2.0','prizes', JSON_OBJECT('supplier', JSON_OBJECT('data', JSON_ARRAY()), 'merchant', JSON_OBJECT('data', JSON_ARRAY()))), 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP())";
        $ins = $pdo->prepare($sql);
        $ins->execute([':id' => $keepConfigId]);
        echo "已创建占位分润配置 id=26\n";
    } else {
        if ((int)$cfg['status'] !== 1) {
            $pdo->prepare("UPDATE {$T['profit_config']} SET status=1, updatetime=UNIX_TIMESTAMP() WHERE id=?")
                ->execute([$keepConfigId]);
            echo "已启用分润配置 id=26\n";
        }
    }

    // 2) 清理除 id=26 外的分润配置
    $del = $pdo->prepare("DELETE FROM {$T['profit_config']} WHERE id <> ?");
    $del->execute([$keepConfigId]);
    echo "已清理其他分润配置，仅保留 id=26\n";

    // 3) 奖品：仅保留 profit_config_id=26 的奖品，并确保启用
    $pdo->prepare("DELETE FROM {$T['prize']} WHERE profit_config_id <> ?")
        ->execute([$keepConfigId]);
    $pdo->prepare("UPDATE {$T['prize']} SET status=1 WHERE profit_config_id = ?")
        ->execute([$keepConfigId]);
    echo "已清理奖品，仅保留 profit_config_id=26 的奖品并设置为启用\n";

    // 4) 设备：仅保留默认设备（如不存在则创建/覆盖），并绑定 config_id=26
    $pdo->prepare("DELETE FROM {$T['device']} WHERE device_id <> ?")
        ->execute([$defaultDeviceId]);

    $stmt = $pdo->prepare("SELECT device_id FROM {$T['device']} WHERE device_id = ? LIMIT 1");
    $stmt->execute([$defaultDeviceId]);
    $dev = $stmt->fetch();

    if ($dev) {
        $sql = "UPDATE {$T['device']} SET 
                    name='系统默认设备', 
                    device_code=:did,
                    profit_config_ids=JSON_ARRAY(:cfg),
                    lottery_amount=1,
                    lottery_amounts=JSON_ARRAY(0.01),
                    install_location='系统默认位置',
                    probability_type=0,
                    merchant='系统',
                    is_debug=1,
                    status=1,
                    updatetime=UNIX_TIMESTAMP()
                WHERE device_id=:did";
        $pdo->prepare($sql)->execute([':did' => $defaultDeviceId, ':cfg' => $keepConfigId]);
        echo "已更新默认设备 {$defaultDeviceId} 绑定 config_id=26\n";
    } else {
        $sql = "INSERT INTO {$T['device']} 
                    (device_id, device_code, name, profit_config_ids, status, createtime,
                     lottery_amount, lottery_amounts, install_location, probability_type, merchant, is_debug)
                VALUES 
                    (:did, :did, '系统默认设备', JSON_ARRAY(:cfg), 1, UNIX_TIMESTAMP(),
                     1, JSON_ARRAY(0.01), '系统默认位置', 0, '系统', 1)";
        $pdo->prepare($sql)->execute([':did' => $defaultDeviceId, ':cfg' => $keepConfigId]);
        echo "已创建默认设备 {$defaultDeviceId} 并绑定 config_id=26\n";
    }

    // 5) 订单/分润记录/设备指令等业务数据全部清理（仅在表存在时执行）
    if (tableExists($pdo, $dbname, $T['order'])) { $pdo->exec("DELETE FROM {$T['order']}"); }
    if (tableExists($pdo, $dbname, $T['profit_record'])) { $pdo->exec("DELETE FROM {$T['profit_record']}"); }
    if (tableExists($pdo, $dbname, $T['command'])) { $pdo->exec("DELETE FROM {$T['command']}"); }
    if (tableExists($pdo, $dbname, $T['user_money_log'])) { $pdo->exec("DELETE FROM {$T['user_money_log']}"); }
    if (tableExists($pdo, $dbname, $T['profit_payment_log'])) { $pdo->exec("DELETE FROM {$T['profit_payment_log']}"); }

    // 6) 微信用户等业务侧用户数据清理（不影响后台管理员）
    if (tableExists($pdo, $dbname, $T['user'])) { $pdo->exec("DELETE FROM {$T['user']}"); }

    $pdo->commit();
    echo "\n✅ 数据清理完成：\n- 保留分润配置 id=26\n- 保留并更新默认设备 {$defaultDeviceId} (绑定 config_id=26)\n- 保留 profit_config_id=26 的奖品，其余已清理\n- 订单、分润记录、设备指令、用户相关业务表已清空（按存在性判断）\n";

    // 验证输出
    $cntPrize = (int)$pdo->query("SELECT COUNT(*) AS c FROM {$T['prize']} WHERE profit_config_id={$keepConfigId}")->fetch()['c'];
    echo "当前保留奖品数量（config 26）：{$cntPrize}\n";

    $devInfo = $pdo->query("SELECT device_id, profit_config_ids, status FROM {$T['device']} WHERE device_id='{$defaultDeviceId}' LIMIT 1")->fetch();
    echo "默认设备信息：" . json_encode($devInfo, JSON_UNESCAPED_UNICODE) . "\n";

} catch (Throwable $e) {
    if ($pdo && $pdo->inTransaction()) { $pdo->rollBack(); }
    fwrite(STDERR, "清理失败：" . $e->getMessage() . "\n");
    exit(2);
}

echo "全部步骤执行完成。\n";