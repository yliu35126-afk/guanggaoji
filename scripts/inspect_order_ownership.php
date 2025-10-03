<?php
// 诊断脚本：按核销码查询订单归属与设备绑定信息
// 用法：php scripts/inspect_order_ownership.php <verification_code> [openid]

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);

// 兼容 think\Env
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
if (!is_array($dbConfig)) { fwrite(STDERR, "无法读取数据库配置文件 application/database.php\n"); exit(1); }
if (($dbConfig['type'] ?? 'mysql') !== 'mysql') { fwrite(STDERR, "当前仅支持 mysql 类型数据库\n"); exit(1); }

$host = $dbConfig['hostname'] ?? '127.0.0.1';
$port = trim($dbConfig['hostport'] ?? '');
$dbname = $dbConfig['database'] ?? '';
$user = $dbConfig['username'] ?? '';
$pass = $dbConfig['password'] ?? '';
$charset = $dbConfig['charset'] ?? 'utf8mb4';
if (!$dbname) { fwrite(STDERR, "数据库名未配置\n"); exit(1); }

$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
if ($port !== '') { $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}"; }

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Throwable $e) {
    fwrite(STDERR, "数据库连接失败：" . $e->getMessage() . "\n");
    exit(1);
}

// 读取参数
$code = $argv[1] ?? '';
$openid = $argv[2] ?? '';
if ($code === '') { fwrite(STDERR, "缺少参数：核销码\n" . "用法：php scripts/inspect_order_ownership.php <verification_code> [openid]\n"); exit(1); }

// 查询订单
$order = null;
try {
    $stmt = $pdo->prepare("SELECT * FROM `fa_order` WHERE `verification_code` = :code LIMIT 1");
    $stmt->execute([':code' => $code]);
    $order = $stmt->fetch();
    if (!$order) {
        echo json_encode(['ok' => false, 'msg' => '订单不存在', 'code' => $code], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT) . "\n";
        exit(0);
    }
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'msg' => '查询订单失败: ' . $e->getMessage()], JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT) . "\n";
    exit(0);
}

// 查询设备（包含可能的商家/门店/采购商等绑定字段）
$device = null;
if (!empty($order['device_id'])) {
    try {
        $stmt = $pdo->prepare("SELECT * FROM `fa_device` WHERE `device_id` = :did LIMIT 1");
        $stmt->execute([':did' => $order['device_id']]);
        $device = $stmt->fetch();
    } catch (Throwable $e) {
        // 忽略设备查询异常
    }
}

// 绑定信息（可选）
$binds = [
    'staff' => null,
    'admin' => null,
];
if ($openid !== '') {
    try {
        // 读取小程序 appid
        $appCfgFile = $root . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'extra' . DIRECTORY_SEPARATOR . 'wechat.php';
        $appid = '';
        if (file_exists($appCfgFile)) {
            $cfg = include $appCfgFile;
            if (is_array($cfg)) {
                $appid = $cfg['miniprogram']['appid'] ?? '';
            }
        }
        // staff 绑定
        $stmt = $pdo->prepare("SELECT * FROM `fa_staff_wechat_binds` WHERE `openid` = :openid" . ($appid!==''?" AND `appid` = :appid":"") . " LIMIT 1");
        $params = [':openid' => $openid]; if ($appid!=='') $params[':appid'] = $appid; $stmt->execute($params);
        $binds['staff'] = $stmt->fetch();

        // admin 绑定
        $stmt = $pdo->prepare("SELECT * FROM `fa_admin_wechat_binds` WHERE `openid` = :openid" . ($appid!==''?" AND `appid` = :appid":"") . " LIMIT 1");
        $params = [':openid' => $openid]; if ($appid!=='') $params[':appid'] = $appid; $stmt->execute($params);
        $binds['admin'] = $stmt->fetch();
    } catch (Throwable $e) {
        // 忽略绑定查询异常
    }
}

// 输出关键信息
$out = [
    'ok' => true,
    'verification_code' => $code,
    'order' => [
        'order_id' => $order['order_id'] ?? null,
        'order_no' => $order['order_no'] ?? null,
        'pay_status' => $order['pay_status'] ?? null,
        'verification_status' => $order['verification_status'] ?? null,
        'device_id' => $order['device_id'] ?? null,
        'prize_id' => $order['prize_id'] ?? null,
    ],
    'device' => $device ? [
        'device_id' => $device['device_id'] ?? null,
        'device_code' => $device['device_code'] ?? null,
        'install_location' => $device['install_location'] ?? null,
        // 可能的归属相关字段（若不存在则为 null）
        'shiti_shangjia_id' => $device['shiti_shangjia_id'] ?? null,
        'shebei_goumaizhe_id' => $device['shebei_goumaizhe_id'] ?? null,
        'shebei_pushezhe_id' => $device['shebei_pushezhe_id'] ?? null,
        'jiangpin_gongyingshang_ids' => $device['jiangpin_gongyingshang_ids'] ?? null,
    ] : null,
    'bindings' => $binds,
];

echo json_encode($out, JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT) . "\n";
exit(0);