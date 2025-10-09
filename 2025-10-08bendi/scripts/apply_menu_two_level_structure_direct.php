<?php
// 直连版：严格执行用户提供的两层菜单结构SQL
// 运行：php scripts/apply_menu_two_level_structure_direct.php

error_reporting(E_ALL);
ini_set('display_errors', 1);

// 使用与 inspect_menu_rules_direct.php 相同凭据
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

    // 开始事务，确保一致性
    $mysqli->begin_transaction();

    // ✅ 两层结构的顶级菜单（保留子菜单）
    $sql = "UPDATE fa_auth_rule SET pid=0, type='menu', ismenu=1, status='normal' WHERE name IN ('dashboard','general','agent','auth','member','recommend')";
    if (!$mysqli->query($sql)) { throw new Exception($mysqli->error); }
    out("顶级菜单（保留子级）已设定");

    // ✅ 子菜单挂载到各自父级（使用内层子查询避免同表限制）
    $sqls = [
        "UPDATE fa_auth_rule SET pid = (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name='general') AS tmp) WHERE name IN ('general/config','general/attachment','general/profile')",
        "UPDATE fa_auth_rule SET pid = (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name='agent') AS tmp) WHERE name IN ('agent/list','agent/profit','agent/area')",
        "UPDATE fa_auth_rule SET pid = (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name='auth') AS tmp) WHERE name IN ('auth/admin','auth/log','auth/group','auth/rule')",
        "UPDATE fa_auth_rule SET pid = (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name='member') AS tmp) WHERE name IN ('member/member','member/group','member/rule')",
        "UPDATE fa_auth_rule SET pid = (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name='recommend') AS tmp) WHERE name IN ('recommend/relation','recommend/reward','recommend/stat','recommend/config')",
    ];
    foreach ($sqls as $s) {
        if (!$mysqli->query($s)) { throw new Exception($mysqli->error); }
    }
    out("子菜单挂载完成");

    // ✅ 下列做成一级菜单，不带子级
    $sql2 = "UPDATE fa_auth_rule SET pid=0, type='menu', ismenu=1, status='normal' WHERE name IN ('device','prize','order','profit','withdraw')";
    if (!$mysqli->query($sql2)) { throw new Exception($mysqli->error); }
    out("独立顶级菜单已设定");

    // 提交事务
    $mysqli->commit();

    // 输出简要统计
    $resTop = $mysqli->query("SELECT id,name,title FROM fa_auth_rule WHERE pid=0 AND ismenu=1 ORDER BY id ASC");
    $countTop = $resTop ? $resTop->num_rows : 0;
    out("当前顶级菜单数量: {$countTop}");

    out("✅ SQL全部执行完成，请运行 'php think cache:clear' 并强制刷新浏览器");
    $mysqli->close();
} catch (Exception $e) {
    out('执行失败：' . $e->getMessage());
    if (isset($mysqli) && $mysqli instanceof mysqli) {
        $mysqli->rollback();
        $mysqli->close();
    }
    exit(1);
}