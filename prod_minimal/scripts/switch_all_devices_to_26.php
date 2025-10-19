<?php
// 修复本地数据库：为新设备自动绑定 config_id=26，并更新已有设备
// 连接信息取自本地 PHP 启动环境
$DB_HOST = getenv('DATABASE_HOSTNAME') ?: '127.0.0.1';
$DB_PORT = getenv('DATABASE_HOSTPORT') ?: '3306';
$DB_NAME = getenv('DATABASE_DATABASE') ?: '202510042239';
$DB_USER = getenv('DATABASE_USERNAME') ?: '202510042239';
$DB_PASS = getenv('DATABASE_PASSWORD') ?: '202510042239';

function out($msg){ echo date('Y-m-d H:i:s') . " - $msg\n"; }

try {
    $dsn = "mysql:host={$DB_HOST};port={$DB_PORT};dbname={$DB_NAME};charset=utf8mb4";
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    out("✅ 已连接数据库 {$DB_NAME}");

    // 1) 确保 fa_device.config_id 字段存在并默认 26
    $colExistsStmt = $pdo->prepare("SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA=? AND TABLE_NAME='fa_device' AND COLUMN_NAME='config_id'");
    $colExistsStmt->execute([$DB_NAME]);
    $exists = (int)$colExistsStmt->fetch()['c'] > 0;
    if (!$exists) {
        out("➕ 添加 fa_device.config_id INT NULL DEFAULT 26 字段...");
        $pdo->exec("ALTER TABLE fa_device ADD COLUMN config_id INT NULL DEFAULT 26");
    } else {
        out("ℹ️ fa_device.config_id 已存在，设置默认值为 26...");
        $pdo->exec("ALTER TABLE fa_device MODIFY COLUMN config_id INT NULL DEFAULT 26");
    }

    // 2) 维护触发器：在 INSERT/UPDATE 时将 NULL/0 自动改为 26
    $dropIfExists = function($name) use ($pdo, $DB_NAME) {
        $stmt = $pdo->prepare("SELECT COUNT(*) AS c FROM INFORMATION_SCHEMA.TRIGGERS WHERE TRIGGER_SCHEMA=? AND TRIGGER_NAME=?");
        $stmt->execute([$DB_NAME, $name]);
        if ((int)$stmt->fetch()['c'] > 0) {
            $pdo->exec("DROP TRIGGER IF EXISTS `{$name}`");
        }
    };

    $dropIfExists('tr_fa_device_bind_cfg_before_insert');
    $dropIfExists('tr_fa_device_bind_cfg_before_update');

    out("⚙️ 创建 BEFORE INSERT 触发器（空/0 自动绑定 26）...");
    $pdo->exec("CREATE TRIGGER tr_fa_device_bind_cfg_before_insert BEFORE INSERT ON fa_device FOR EACH ROW SET NEW.config_id = IFNULL(NULLIF(NEW.config_id, 0), 26)");

    out("⚙️ 创建 BEFORE UPDATE 触发器（空/0 自动绑定 26）...");
    $pdo->exec("CREATE TRIGGER tr_fa_device_bind_cfg_before_update BEFORE UPDATE ON fa_device FOR EACH ROW SET NEW.config_id = IFNULL(NULLIF(NEW.config_id, 0), 26)");

    // 3) 更新现有设备：NULL/0 统一改为 26
    out("🔄 更新现有设备的 config_id 为空或0的记录...");
    $affected = $pdo->exec("UPDATE fa_device SET config_id=26 WHERE config_id IS NULL OR config_id=0");
    out("✅ 已更新设备记录数: " . (int)$affected);

    // 4) 校验配置 26 可用性（status 与奖品 JSON）
    out("🔍 校验 fa_profit_config.id=26 状态与奖品数据...");
    $cfgStmt = $pdo->query("SELECT id, status, lottery_amount, config_data FROM fa_profit_config WHERE id=26");
    $cfg = $cfgStmt->fetch();
    if (!$cfg) {
        out("❌ 未找到分润配置 id=26，请先在后端创建该配置。");
    } else {
        $status = (int)$cfg['status'];
        $lotteryAmount = $cfg['lottery_amount'];
        $configJson = $cfg['config_data'];
        $supplierCount = 0; $merchantCount = 0; $total = 0;
        if ($configJson) {
            $data = json_decode($configJson, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                $supplierCount = isset($data['prizes']['supplier']['data']) && is_array($data['prizes']['supplier']['data']) ? count($data['prizes']['supplier']['data']) : 0;
                $merchantCount = isset($data['prizes']['merchant']['data']) && is_array($data['prizes']['merchant']['data']) ? count($data['prizes']['merchant']['data']) : 0;
                $total = $supplierCount + $merchantCount;
            }
        }
        out("配置26: status={$status}, lottery_amount={$lotteryAmount}, 奖品总数={$total} (供应商={$supplierCount}, 商户={$merchantCount})");
        if ($status !== 1) {
            out("⚠️ 配置26当前未启用（status!=1），将尝试启用...");
            $pdo->exec("UPDATE fa_profit_config SET status=1 WHERE id=26");
            out("✅ 已启用配置26");
        }
        if ($total === 0) {
            out("⚠️ 配置26奖品数据为空，请同步有效的 config_data 后再测接口。");
        }
    }

    out("🎉 全部完成。新设备将默认绑定 config_id=26，现有设备已统一修复。");
} catch (Throwable $e) {
    out("❌ 执行失败: " . $e->getMessage());
    exit(1);
}