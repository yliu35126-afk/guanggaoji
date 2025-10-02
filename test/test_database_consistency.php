<?php
/**
 * 数据库数据一致性检查
 * 检查订单、用户、设备数据的完整性和一致性
 */

// 数据库配置
$config = [
    'hostname' => '127.0.0.1',
    'database' => 'tv923',
    'username' => 'root',
    'password' => '123456',
    'hostport' => '3306',
    'charset' => 'utf8mb4'
];

try {
    // 连接数据库
    $dsn = "mysql:host={$config['hostname']};port={$config['hostport']};dbname={$config['database']};charset={$config['charset']}";
    $pdo = new PDO($dsn, $config['username'], $config['password']);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    echo "✓ 数据库连接成功\n\n";

    echo "=== 数据库数据一致性检查 ===\n\n";

    // 1. 检查表结构和字符集
    echo "1. 检查表结构和字符集...\n";
    
    $tables = ['fa_user', 'fa_device', 'fa_order', 'fa_prize', 'fa_lottery_record', 'fa_profit_config'];
    
    foreach ($tables as $table) {
        $stmt = $pdo->query("SHOW TABLE STATUS LIKE '{$table}'");
        $tableInfo = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($tableInfo) {
            $charset = $tableInfo['Collation'];
            $engine = $tableInfo['Engine'];
            $rows = $tableInfo['Rows'];
            
            echo "   ✓ {$table}: {$engine}引擎, {$charset}字符集, {$rows}条记录\n";
            
            // 检查字符集是否为utf8mb4
            if (strpos($charset, 'utf8mb4') === false && strpos($charset, 'utf8') === false) {
                echo "     ! 警告: {$table}表字符集不是UTF8系列\n";
            }
        } else {
            echo "   ✗ {$table}表不存在\n";
        }
    }

    // 2. 检查数据完整性
    echo "\n2. 检查数据完整性...\n";
    
    // 检查用户数据
    $stmt = $pdo->query("SELECT COUNT(*) as total, COUNT(DISTINCT openid) as unique_openid FROM fa_user WHERE openid IS NOT NULL AND openid != ''");
    $userStats = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 用户表: 总计{$userStats['total']}条记录, {$userStats['unique_openid']}个唯一OpenID\n";
    
    if ($userStats['total'] != $userStats['unique_openid']) {
        echo "     ! 警告: 存在重复的OpenID\n";
    }

    // 检查设备数据
    $stmt = $pdo->query("SELECT COUNT(*) as total, COUNT(DISTINCT device_id) as unique_devices FROM fa_device WHERE device_id IS NOT NULL AND device_id != ''");
    $deviceStats = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 设备表: 总计{$deviceStats['total']}条记录, {$deviceStats['unique_devices']}个唯一设备\n";
    
    if ($deviceStats['total'] != $deviceStats['unique_devices']) {
        echo "     ! 警告: 存在重复的设备ID\n";
    }

    // 检查订单数据
    $stmt = $pdo->query("SELECT COUNT(*) as total, COUNT(DISTINCT order_id) as unique_orders, COUNT(*) - COUNT(order_id) as null_orders FROM fa_order");
    $orderStats = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 订单表: 总计{$orderStats['total']}条记录, {$orderStats['unique_orders']}个唯一订单ID, {$orderStats['null_orders']}个空订单ID\n";
    
    if ($orderStats['null_orders'] > 0) {
        echo "     ! 警告: 存在空的订单ID\n";
    }

    // 检查奖品数据
    $stmt = $pdo->query("SELECT COUNT(*) as total FROM fa_prize WHERE prize_name IS NOT NULL AND prize_name != ''");
    $prizeStats = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 奖品表: 总计{$prizeStats['total']}条有效奖品记录\n";

    // 3. 检查数据关联性
    echo "\n3. 检查数据关联性...\n";
    
    // 检查订单与设备的关联
    $stmt = $pdo->query("
        SELECT COUNT(*) as orphan_orders 
        FROM fa_order o 
        LEFT JOIN fa_device d ON o.device_id = d.device_id 
        WHERE d.device_id IS NULL AND o.device_id IS NOT NULL AND o.device_id != ''
    ");
    $orphanOrders = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 订单-设备关联: {$orphanOrders['orphan_orders']}个孤立订单(无对应设备)\n";
    
    if ($orphanOrders['orphan_orders'] > 0) {
        echo "     ! 警告: 存在无对应设备的订单\n";
    }

    // 检查抽奖记录与设备的关联
    $stmt = $pdo->query("
        SELECT COUNT(*) as orphan_lottery 
        FROM fa_lottery_record l 
        LEFT JOIN fa_device d ON l.device_id = d.device_id 
        WHERE d.device_id IS NULL AND l.device_id IS NOT NULL AND l.device_id != ''
    ");
    $orphanLottery = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 抽奖记录-设备关联: {$orphanLottery['orphan_lottery']}个孤立抽奖记录(无对应设备)\n";
    
    if ($orphanLottery['orphan_lottery'] > 0) {
        echo "     ! 警告: 存在无对应设备的抽奖记录\n";
    }

    // 4. 检查业务逻辑一致性
    echo "\n4. 检查业务逻辑一致性...\n";
    
    // 检查支付状态与核销状态的一致性
    $stmt = $pdo->query("
        SELECT COUNT(*) as inconsistent_orders 
        FROM fa_order 
        WHERE verification_status = 1 AND pay_status != 'paid'
    ");
    $inconsistentOrders = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 支付-核销一致性: {$inconsistentOrders['inconsistent_orders']}个未支付但已核销的订单\n";
    
    if ($inconsistentOrders['inconsistent_orders'] > 0) {
        echo "     ! 警告: 存在未支付但已核销的订单，业务逻辑不一致\n";
    }

    // 检查核销码唯一性
    $stmt = $pdo->query("
        SELECT verification_code, COUNT(*) as count 
        FROM fa_order 
        WHERE verification_code IS NOT NULL AND verification_code != '' 
        GROUP BY verification_code 
        HAVING COUNT(*) > 1
    ");
    $duplicateVerificationCodes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo "   ✓ 核销码唯一性: " . count($duplicateVerificationCodes) . "个重复的核销码\n";
    
    if (count($duplicateVerificationCodes) > 0) {
        echo "     ! 警告: 存在重复的核销码\n";
        foreach ($duplicateVerificationCodes as $code) {
            echo "       - {$code['verification_code']}: {$code['count']}次重复\n";
        }
    }

    // 5. 检查数据范围和格式
    echo "\n5. 检查数据范围和格式...\n";
    
    // 检查订单金额
    $stmt = $pdo->query("SELECT COUNT(*) as invalid_amount FROM fa_order WHERE order_amount <= 0 OR order_amount > 1000");
    $invalidAmount = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 订单金额范围: {$invalidAmount['invalid_amount']}个异常金额订单(<=0或>1000)\n";
    
    // 检查时间戳
    $stmt = $pdo->query("SELECT COUNT(*) as invalid_time FROM fa_order WHERE createtime < 1600000000 OR createtime > " . (time() + 86400));
    $invalidTime = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 时间戳范围: {$invalidTime['invalid_time']}个异常时间戳订单\n";

    // 检查手机号格式
    $stmt = $pdo->query("SELECT COUNT(*) as invalid_phone FROM fa_lottery_record WHERE user_phone NOT REGEXP '^1[3-9][0-9]{9}$' AND user_phone != ''");
    $invalidPhone = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "   ✓ 手机号格式: {$invalidPhone['invalid_phone']}个格式异常的手机号\n";

    // 6. 统计汇总
    echo "\n6. 数据统计汇总...\n";
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_user");
    $userCount = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_device");
    $deviceCount = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_order");
    $orderCount = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_order WHERE pay_status = 'paid'");
    $paidOrderCount = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_order WHERE verification_status = 1");
    $verifiedOrderCount = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_lottery_record");
    $lotteryCount = $stmt->fetch(PDO::FETCH_ASSOC);
    
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM fa_lottery_record WHERE is_claimed = 1");
    $claimedLotteryCount = $stmt->fetch(PDO::FETCH_ASSOC);
    
    echo "   ✓ 系统数据统计:\n";
    echo "     - 用户总数: {$userCount['count']}\n";
    echo "     - 设备总数: {$deviceCount['count']}\n";
    echo "     - 订单总数: {$orderCount['count']}\n";
    echo "     - 已支付订单: {$paidOrderCount['count']}\n";
    echo "     - 已核销订单: {$verifiedOrderCount['count']}\n";
    echo "     - 抽奖记录总数: {$lotteryCount['count']}\n";
    echo "     - 已领取奖品: {$claimedLotteryCount['count']}\n";

    // 7. 性能检查
    echo "\n7. 性能检查...\n";
    
    // 检查索引使用情况
    $indexChecks = [
        "SHOW INDEX FROM fa_order WHERE Key_name != 'PRIMARY'",
        "SHOW INDEX FROM fa_device WHERE Key_name != 'PRIMARY'",
        "SHOW INDEX FROM fa_user WHERE Key_name != 'PRIMARY'"
    ];
    
    foreach ($indexChecks as $query) {
        $stmt = $pdo->query($query);
        $indexes = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $tableName = '';
        if (strpos($query, 'fa_order') !== false) $tableName = 'fa_order';
        elseif (strpos($query, 'fa_device') !== false) $tableName = 'fa_device';
        elseif (strpos($query, 'fa_user') !== false) $tableName = 'fa_user';
        
        echo "   ✓ {$tableName}表索引: " . count($indexes) . "个非主键索引\n";
    }

    echo "\n=== 数据库数据一致性检查完成 ===\n";
    echo "✓ 表结构检查完成\n";
    echo "✓ 数据完整性检查完成\n";
    echo "✓ 数据关联性检查完成\n";
    echo "✓ 业务逻辑一致性检查完成\n";
    echo "✓ 数据格式检查完成\n";
    echo "✓ 性能检查完成\n";

} catch (Exception $e) {
    echo "✗ 检查失败: " . $e->getMessage() . "\n";
    echo "错误位置: " . $e->getFile() . ":" . $e->getLine() . "\n";
    exit(1);
}