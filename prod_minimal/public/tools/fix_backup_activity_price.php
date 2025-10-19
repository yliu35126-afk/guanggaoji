<?php
// 修复备份奖品表的 activity_price，使其等于分润配置的 lottery_amount
// 访问方式（HTTP）：http://127.0.0.1:8000/tools/fix_backup_activity_price.php?table=fa_prize_backup_before_update_1000
// 可选参数：dry=1 仅统计不更新

require dirname(__DIR__) . '/../thinkphp/base.php';
$dbConfigFile = dirname(__DIR__) . '/../application/database.php';
if (!file_exists($dbConfigFile)) { echo "[ERROR] database.php not found: {$dbConfigFile}\n"; exit(1);} 
$dbConfig = include $dbConfigFile;
\think\Db::setConfig($dbConfig);

function tableExists($table){
    try { $rows = \think\Db::query("SHOW TABLES LIKE '{$table}'"); return !empty($rows); } catch (\Throwable $e) { return false; }
}
function hasColumn($table, $column){
    try { $rows = \think\Db::query("SHOW COLUMNS FROM {$table} LIKE '{$column}'"); return !empty($rows); } catch (\Throwable $e) { return false; }
}
function esc($s){ return preg_replace('/[^a-zA-Z0-9_]/','', $s); }

$tableInput = isset($_GET['table']) ? $_GET['table'] : (isset($_POST['table']) ? $_POST['table'] : 'fa_prize_backup_before_update_1000');
$dry = intval(isset($_GET['dry']) ? $_GET['dry'] : (isset($_POST['dry']) ? $_POST['dry'] : 0));
$table = esc($tableInput);

if (!tableExists($table)) { echo "[ERROR] 目标表不存在: {$tableInput}\n"; exit(1); }
if (!hasColumn($table,'profit_config_id') || !hasColumn($table,'activity_price')) {
    echo "[ERROR] 目标表缺少必要字段: profit_config_id/activity_price\n"; exit(1);
}

try {
    echo "[DB] 当前库：" . ($dbConfig['database'] ?? '') . "\n";
    echo "[TARGET] 备份表：{$table}\n";

    // 创建快照
    $snapshot = $table . '_snapshot_' . date('Ymd_His');
    try {
        \think\Db::execute("CREATE TABLE {$snapshot} AS SELECT * FROM {$table}");
        echo "[BACKUP] 已创建快照：{$snapshot}\n";
    } catch (\Throwable $e) {
        echo "[WARN] 创建快照失败：" . $e->getMessage() . "\n";
    }

    // 统计待修复数量
    $sqlCount = "SELECT COUNT(*) AS cnt FROM {$table} b JOIN fa_profit_config c ON c.id=b.profit_config_id AND c.status=1 WHERE b.profit_config_id>0 AND (b.activity_price IS NULL OR b.activity_price <> ROUND(c.lottery_amount,2))";
    $cntRow = \think\Db::query($sqlCount);
    $toFix = intval($cntRow[0]['cnt'] ?? 0);
    echo "[CHECK] 需要修复的记录数：{$toFix}\n";

    if ($dry === 0 && $toFix > 0) {
        $sqlUpdate = "UPDATE {$table} b JOIN fa_profit_config c ON c.id=b.profit_config_id AND c.status=1 SET b.activity_price = ROUND(c.lottery_amount,2) WHERE b.profit_config_id>0 AND (b.activity_price IS NULL OR b.activity_price <> ROUND(c.lottery_amount,2))";
        $aff = \think\Db::execute($sqlUpdate);
        echo "[UPDATE] 已修复记录数：{$aff}\n";
    } else {
        echo "[DRYRUN] 仅统计，未执行更新\n";
    }

    // 复查剩余不一致
    $cntAfterRow = \think\Db::query($sqlCount);
    $remain = intval($cntAfterRow[0]['cnt'] ?? 0);
    echo "[VERIFY] 修复后仍不一致的记录数：{$remain}\n";

    // 未绑定配置的记录（保留给人工处理）
    $sqlUnbound = "SELECT COUNT(*) AS cnt FROM {$table} WHERE profit_config_id IS NULL OR profit_config_id=0";
    $unboundRow = \think\Db::query($sqlUnbound);
    $unbound = intval($unboundRow[0]['cnt'] ?? 0);
    echo "[INFO] 未绑定分润配置的记录数：{$unbound}\n";

    // 示例输出前 10 条异常（仅在有剩余时）
    if ($remain > 0) {
        $sqlList = "SELECT b.id, b.prize_name, b.profit_config_id, b.activity_price, c.lottery_amount FROM {$table} b LEFT JOIN fa_profit_config c ON c.id=b.profit_config_id WHERE b.profit_config_id>0 AND (b.activity_price IS NULL OR b.activity_price <> ROUND(c.lottery_amount,2)) LIMIT 10";
        $rows = \think\Db::query($sqlList);
        echo "[SAMPLE] 剩余异常示例（最多10条）：\n";
        foreach ($rows as $r){
            echo " - id=".($r['id']??'')." name=".($r['prize_name']??'')." cfg=".($r['profit_config_id']??'')." act=".($r['activity_price']??'')." cfg_amount=".($r['lottery_amount']??'')."\n";
        }
    }

    echo "\n[OK] 修复脚本执行完成。";
} catch (\Throwable $e) {
    echo "[ERROR] 修复失败: " . $e->getMessage() . "\n";
    exit(1);
}