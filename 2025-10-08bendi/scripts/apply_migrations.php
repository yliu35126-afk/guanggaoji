<?php
// 自动导入数据库迁移：为 fa_agent 添加 user_id 与 area_id 列

error_reporting(E_ALL);
ini_set('display_errors', '1');

$root = dirname(__DIR__);

// 为 application/database.php 中的 think\Env 提供兜底实现（优先读取系统环境变量）
if (!class_exists('EnvStub')) {
    class EnvStub {
        public static function get($key, $default = null) {
            // 兼容两种环境变量命名：原始点号形式和大写下划线形式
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

if (!is_array($dbConfig)) {
    fwrite(STDERR, "无法读取数据库配置文件 application/database.php\n");
    exit(1);
}

if (($dbConfig['type'] ?? 'mysql') !== 'mysql') {
    fwrite(STDERR, "当前仅支持 mysql 类型数据库\n");
    exit(1);
}

$host = $dbConfig['hostname'] ?? '127.0.0.1';
$port = trim($dbConfig['hostport'] ?? '');
$dbname = $dbConfig['database'] ?? '';
$user = $dbConfig['username'] ?? '';
$pass = $dbConfig['password'] ?? '';
$charset = $dbConfig['charset'] ?? 'utf8mb4';

if (!$dbname) {
    fwrite(STDERR, "数据库名未配置\n");
    exit(1);
}

$dsn = "mysql:host={$host};dbname={$dbname};charset={$charset}";
if ($port !== '') { $dsn = "mysql:host={$host};port={$port};dbname={$dbname};charset={$charset}"; }

try {
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    echo "连接数据库成功：host={$host}" . ($port!==''?",port={$port}":'') . ", dbname={$dbname}\n";
} catch (Throwable $e) {
    fwrite(STDERR, "数据库连接失败：" . $e->getMessage() . "\n");
    exit(1);
}

function loadSqlStatements(string $path): array {
    if (!file_exists($path)) {
        throw new RuntimeException("SQL 文件不存在: {$path}");
    }
    $raw = file_get_contents($path);
    // 去除以 -- 开头的注释行
    $lines = explode("\n", $raw);
    $buf = [];
    foreach ($lines as $line) {
        $trim = trim($line);
        if ($trim === '' || strpos($trim, '--') === 0) { continue; }
        $buf[] = $line;
    }
    $sql = implode("\n", $buf);
    // 按分号拆分语句
    $parts = array_map('trim', explode(';', $sql));
    // 过滤空片段
    $stmts = array_values(array_filter($parts, function($s){ return $s !== ''; }));
    return $stmts;
}

$files = [
    // 菜单与权限节点（恢复左侧导航）
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'add_agent_menu.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'add_agent_permissions.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'add_referral_menu.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'add_referral_menu_final.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'add_referral_menu_utf8.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'fix_referral_menu.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'fix_charset_to_utf8.sql',
    // 其它结构调整（原有）
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'alter_add_user_id_to_agent.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'alter_add_area_id_to_agent.sql',
    // 新增：为用户表补充抽奖计次数字段
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'alter_add_lottery_count_to_user.sql',
    // 新增：为分润记录表添加审核与配置相关字段
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'add_audit_fields_to_profit_record.sql',
    // 新增：创建缺失的微信绑定表
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'create_wechat_bind_tables.sql',
    // 新增：为微信绑定表补充 appid 字段与索引
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'alter_add_appid_to_wechat_binds.sql',
    // 新增：日志相关表与归档表
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'create_admin_log_table.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'create_device_location_log_table.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'create_order_status_log_table.sql',
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'create_log_archive_tables.sql',
    // 新增：自动归档与清理事件（每日定时）
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'create_log_archarchiving_events.sql',
    // 新增：禁用使用 /assets/fallback_prizes/ 的占位奖品
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '20251012_001_disable_fallback_prizes.sql',
    // 新增：核心表结构（设备与奖品）
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . '20251013_001_create_core_tables.sql',
    // 新增：为订单表增加退款字段
    $root . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'migrations' . DIRECTORY_SEPARATOR . 'alter_add_refund_fields_to_order.sql',
];

$applied = 0;

foreach ($files as $file) {
    try {
        echo "==> 执行迁移: {$file}\n";
        $stmts = loadSqlStatements($file);
        foreach ($stmts as $stmt) {
            // 避免重复添加索引/列导致报错，尝试执行，失败则提示但不中断整体流程
            try {
                $pdo->exec($stmt);
                echo "OK: " . substr($stmt, 0, 80) . "...\n";
                $applied++;
            } catch (Throwable $e) {
                echo "WARN: " . $e->getMessage() . " | SQL: " . substr($stmt, 0, 80) . "...\n";
            }
        }
    } catch (Throwable $e) {
        echo "ERROR 读取或执行失败: " . $e->getMessage() . "\n";
    }
}

echo "\n完成，成功执行语句数: {$applied}\n";
exit(0);