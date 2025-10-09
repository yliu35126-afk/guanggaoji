<?php
// 自动初始化系统兜底设备 DEV_TEST_DEFAULT、分润模板（0.01元）以及16个测试奖品
// 运行：php scripts/setup_dev_test_default.php

if (version_compare(PHP_VERSION, '7.0.0', '<')) {
    fwrite(STDERR, "需要 PHP 7.0+\n");
    exit(1);
}

// 兼容 Env::get
if (!class_exists('think\\Env')) {
    class EnvStub { public static function get($k, $d=null){ return $d; } }
    class_alias('EnvStub', 'think\\Env');
}

$root = dirname(__DIR__);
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
$port = (int)($dbConfig['hostport'] ?? 3306);
$dbname = $dbConfig['database'] ?? '';
$user = $dbConfig['username'] ?? '';
$pass = $dbConfig['password'] ?? '';
$charset = $dbConfig['charset'] ?? 'utf8mb4';
$prefix = $dbConfig['prefix'] ?? 'fa_';

if (!$dbname) { fwrite(STDERR, "数据库名未配置\n"); exit(1); }
$dsn = $port ? "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}" : "mysql:host={$host};dbname={$dbname};charset={$charset}";

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "连接数据库成功：host={$host}, port={$port}, dbname={$dbname}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "数据库连接失败：" . $e->getMessage() . "\n");
    exit(1);
}

$tableProfit = $prefix . 'profit_config';
$tableDevice = $prefix . 'device';
$tablePrize  = $prefix . 'prize';

// 1) 创建分润模板（0.01元），如存在则复用
$templateName = '系统兜底模板_0.01元';
$templateId = null;

$stmt = $pdo->prepare("SELECT id FROM {$tableProfit} WHERE config_name = ? AND lottery_amount = 0.01 AND status = 1 LIMIT 1");
$stmt->execute([$templateName]);
$row = $stmt->fetch();
if ($row && isset($row['id'])) {
    $templateId = (int)$row['id'];
    echo "已存在分润模板：{$templateName}, id={$templateId}\n";
} else {
    $sql = "INSERT INTO {$tableProfit} (config_name, lottery_amount, config_data, status, createtime) 
            VALUES (:name, 0.01, JSON_OBJECT('platform', JSON_OBJECT('role_id', 1, 'role_name', '平台留存', 'amount', 0.01)), 1, UNIX_TIMESTAMP())";
    $stmt = $pdo->prepare($sql);
    $stmt->execute([':name' => $templateName]);
    $templateId = (int)$pdo->lastInsertId();
    echo "创建分润模板成功：{$templateName}, id={$templateId}\n";
}

if ($templateId <= 0) { fwrite(STDERR, "分润模板ID无效\n"); exit(2); }

// 2) 创建或更新系统兜底设备 DEV_TEST_DEFAULT（按实际列名与非空约束填充）
$deviceId = 'DEV_TEST_DEFAULT';
$stmt = $pdo->prepare("SELECT id, device_id FROM {$tableDevice} WHERE device_id = ? LIMIT 1");
$stmt->execute([$deviceId]);
$exists = $stmt->fetch();

if ($exists) {
    $sql = "UPDATE {$tableDevice} SET 
                name='系统兜底测试设备', 
                device_code='{$deviceId}',
                profit_config_ids=JSON_ARRAY({$templateId}), 
                jiangpin_gongyingshang_ids='1', 
                lottery_amount=1,
                lottery_amounts=JSON_ARRAY(0.01),
                install_location='系统默认兜底设备',
                probability_type=0,
                merchant='系统',
                is_debug=1,
                status=1
            WHERE device_id='{$deviceId}'";
    $pdo->exec($sql);
    echo "更新设备成功：{$deviceId}（profit_config_ids=[{$templateId}], lottery_amounts=[0.01]）\n";
} else {
    $sql = "INSERT INTO {$tableDevice} 
                (device_id, device_code, name, profit_config_ids, jiangpin_gongyingshang_ids, status, createtime,
                 lottery_amount, lottery_amounts, install_location, probability_type, merchant, is_debug)
            VALUES 
                ('{$deviceId}', '{$deviceId}', '系统兜底测试设备', JSON_ARRAY({$templateId}), '1', 1, UNIX_TIMESTAMP(),
                 1, JSON_ARRAY(0.01), '系统默认兜底设备', 0, '系统', 1)";
    $pdo->exec($sql);
    echo "创建设备成功：{$deviceId}（profit_config_ids=[{$templateId}], lottery_amounts=[0.01]）\n";
}

// 3) 创建 16 个测试奖品（按实际 fa_prize 结构插入，并关联至分润配置）
$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM {$tablePrize} WHERE profit_config_id = ?");
$stmt->execute([$templateId]);
$count = (int)($stmt->fetch()['c'] ?? 0);

if ($count >= 16) {
    echo "分润模板 {$templateId} 已存在 {$count} 个奖品，跳过批量插入\n";
} else {
    $prob = 6.25; // 16 等概率
    $nowSql = 'UNIX_TIMESTAMP()';
    for ($i = 1; $i <= 16; $i++) {
        $prizeName = "测试奖品{$i}";
        $image = "/uploads/test/p{$i}.png";
        // 若同名奖品已存在则跳过
        $chk = $pdo->prepare("SELECT id FROM {$tablePrize} WHERE prize_name=? LIMIT 1");
        $chk->execute([$prizeName]);
        if ($chk->fetch()) { continue; }

        $sql = "INSERT INTO {$tablePrize} 
                    (supplier, prize_name, prize_image, status, sort, winning_probability, stock_quantity, stock_probability, random_probability, price_pool, owner_type, owner_id, createtime, profit_config_id)
                VALUES 
                    ('1', :prize_name, :image, 1, :sort, :prob, 999, :prob, :prob, 0.00, 'admin', 1, {$nowSql}, :config_id)";
        $ins = $pdo->prepare($sql);
        $ins->execute([
            ':prize_name' => $prizeName,
            ':image' => $image,
            ':sort' => $i,
            ':prob' => $prob,
            ':config_id' => $templateId,
        ]);
    }
    echo "为分润模板 {$templateId} 创建/补齐 16 个测试奖品完成\n";
}

// 奖品数量验证
$stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM {$tablePrize} WHERE profit_config_id = ?");
$stmt->execute([$templateId]);
$pc = (int)($stmt->fetch()['c'] ?? 0);
echo "当前分润模板 {$templateId} 关联奖品数量：{$pc}\n";

// 4) 打印设备验证信息
$stmt = $pdo->prepare("SELECT device_id, name, profit_config_ids, status, lottery_amounts FROM {$tableDevice} WHERE device_id=? LIMIT 1");
$stmt->execute([$deviceId]);
$info = $stmt->fetch();
echo "验证信息：" . json_encode($info, JSON_UNESCAPED_UNICODE) . "\n";

echo "全部步骤执行完成。\n";