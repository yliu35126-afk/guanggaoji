<?php
// 补齐 fa_device 在线与心跳相关字段，并添加必要索引
// 运行方式：访问 http://your-domain/patch_device_online_fields.php 或在 CLI 执行 php backend/public/patch_device_online_fields.php
// 优先读取后端项目 application/database.php 的数据库配置；若失败再回退到环境变量或默认值。
header('Content-Type: text/plain; charset=utf-8');

function addColumnIfMissing(PDO $pdo, string $table, string $column, string $definition, string $comment = ''): void {
    $stmt = $pdo->prepare("SHOW COLUMNS FROM `$table` LIKE ?");
    $stmt->execute([$column]);
    if (!$stmt->fetch(PDO::FETCH_ASSOC)) {
        $sql = "ALTER TABLE `$table` ADD COLUMN `$column` $definition";
        if ($comment !== '') {
            $sql .= " COMMENT " . $pdo->quote($comment);
        }
        $pdo->exec($sql);
        echo "✅ 已添加字段 $table.$column\n";
    } else {
        echo "ℹ️ 字段已存在：$table.$column\n";
    }
}

function addIndexIfMissing(PDO $pdo, string $table, string $indexName, string $indexSql): void {
    $stmt = $pdo->query("SHOW INDEX FROM `$table`");
    $indexes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    $exists = false;
    foreach ($indexes as $idx) {
        if (isset($idx['Key_name']) && $idx['Key_name'] === $indexName) {
            $exists = true;
            break;
        }
    }
    if (!$exists) {
        $pdo->exec($indexSql);
        echo "✅ 已添加索引 $table.$indexName\n";
    } else {
        echo "ℹ️ 索引已存在：$table.$indexName\n";
    }
}

try {
    // 1) 尝试从项目配置读取数据库连接
    $root = dirname(__DIR__); // backend/2025-10-08bendi
    $cfgFile = $root . DIRECTORY_SEPARATOR . 'application' . DIRECTORY_SEPARATOR . 'database.php';

    // 为 application/database.php 里的 think\Env 提供兜底实现（优先读取系统环境变量）
    if (!class_exists('think\\Env')) {
        class EnvShim { public static function get($name, $default = null) { $val = getenv($name); return $val !== false ? $val : $default; } }
        class_alias('EnvShim', 'think\\Env');
    }

    $pdo = null;
    if (is_file($cfgFile)) {
        $dbConfig = include $cfgFile;
        if (is_array($dbConfig) && isset($dbConfig['hostname'])) {
            $host = $dbConfig['hostname'] ?? '127.0.0.1';
            $port = $dbConfig['hostport'] ?? 3306;
            $dbname = $dbConfig['database'] ?? '';
            $charset = $dbConfig['charset'] ?? 'utf8mb4';
            $user = $dbConfig['username'] ?? '';
            $pass = $dbConfig['password'] ?? '';
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charset);
            $pdo = new PDO($dsn, $user, $pass);
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            echo "✅ 已读取 application/database.php 配置\n";
        }
    }

    // 2) 若读取失败则回退到环境变量或默认值
    if (!$pdo) {
        $host = getenv('DB_HOST') ?: '127.0.0.1';
        $port = intval(getenv('DB_PORT') ?: '3306');
        $dbname = getenv('DB_NAME') ?: 'tv923';
        $user = getenv('DB_USER') ?: 'tv923';
        $pass = getenv('DB_PASS') ?: 'tv923';
        $charset = getenv('DB_CHARSET') ?: 'utf8mb4';
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s', $host, $port, $dbname, $charset);
        $pdo = new PDO($dsn, $user, $pass);
        $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        echo "ℹ️ 使用环境变量/默认数据库配置: {$host}:{$port}/{$dbname}\n";
    }

    $table = 'fa_device';
    echo "🔧 开始修复表结构：$table\n";

    // 设备在线/心跳相关字段
    addColumnIfMissing($pdo, $table, 'is_online', 'TINYINT(1) NOT NULL DEFAULT 0', '是否在线 0离线 1在线');
    addColumnIfMissing($pdo, $table, 'last_online_time', 'DATETIME NULL DEFAULT NULL', '最近上线时间');
    addColumnIfMissing($pdo, $table, 'last_heartbeat_time', 'DATETIME NULL DEFAULT NULL', '最近心跳时间');

    // 可选：设备类型缓存字段（便于统计/快速查询）
    addColumnIfMissing($pdo, $table, 'device_type_cache', 'VARCHAR(64) NULL DEFAULT NULL', '设备类型缓存');

    // 索引补齐
    addIndexIfMissing($pdo, $table, 'idx_device_id', "ALTER TABLE `$table` ADD INDEX `idx_device_id` (`device_id`)");
    addIndexIfMissing($pdo, $table, 'idx_is_online', "ALTER TABLE `$table` ADD INDEX `idx_is_online` (`is_online`)");
    addIndexIfMissing($pdo, $table, 'idx_last_heartbeat_time', "ALTER TABLE `$table` ADD INDEX `idx_last_heartbeat_time` (`last_heartbeat_time`)");

    echo "\n🎉 结构修复完成。如需回滚，请手动使用 ALTER TABLE 语句删除新增字段/索引。\n";
} catch (PDOException $e) {
    echo "❌ 数据库错误: " . $e->getMessage() . "\n";
    exit(1);
}
?>