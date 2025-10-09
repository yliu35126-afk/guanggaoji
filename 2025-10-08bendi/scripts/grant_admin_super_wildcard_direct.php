<?php
// 按照指令执行：将 Admin 重置为超级管理员并通配所有菜单
// 步骤：
// 1) UPDATE fa_auth_group SET rules='*', status='normal' WHERE id=1;
// 2) INSERT IGNORE INTO fa_auth_group_access(uid, group_id) VALUES (1,1);
// 3) DELETE FROM fa_cache WHERE 1=1;
// 然后在命令行执行：php think cache:clear（脚本不代替该命令，只做DB层操作）

error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

function out($msg){ echo $msg . "\n"; }

try {
    $mysqli = new mysqli($host, $username, $password, $database, $port);
    if ($mysqli->connect_error) {
        die("数据库连接失败: " . $mysqli->connect_error);
    }
    $mysqli->set_charset('utf8mb4');
    out("数据库连接成功: {$database}");

    $mysqli->begin_transaction();

    // 1) 超级管理员规则设为通配
    $sql1 = "UPDATE fa_auth_group SET rules='*', status='normal' WHERE id=1";
    if (!$mysqli->query($sql1)) { throw new Exception($mysqli->error); }
    out("已通配超级管理员组规则（rules='*'，status='normal'）");

    // 2) 确保 admin 用户在超级管理员组中
    $sql2 = "INSERT IGNORE INTO fa_auth_group_access(uid, group_id) VALUES (1,1)";
    if (!$mysqli->query($sql2)) { throw new Exception($mysqli->error); }
    out("已确保 admin(uid=1) 属于超级管理员组(group_id=1)");

    // 3) 清空缓存表（DB 层）
    $sql3 = "DELETE FROM fa_cache WHERE 1=1";
    if (!$mysqli->query($sql3)) { throw new Exception($mysqli->error); }
    out("已清空 fa_cache 表");

    $mysqli->commit();
    out("✅ 数据库层修复完成。下一步请运行 'php think cache:clear' 并强制刷新后台页面。");
    $mysqli->close();
} catch (Exception $e) {
    out('执行失败：' . $e->getMessage());
    if (isset($mysqli) && $mysqli instanceof mysqli) {
        $mysqli->rollback();
        $mysqli->close();
    }
    exit(1);
}