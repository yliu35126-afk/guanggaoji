<?php
// 备份当前 fa_auth_rule 到 SQL 文件（包含建表语句与 INSERT 数据）
// 运行：php scripts/backup_auth_rule_sql.php

function println($msg){ echo $msg . PHP_EOL; }

$host = '127.0.0.1';
$database = '202510042239';
$username = '202510042239';
$password = '202510042239';
$port = 3306;

try {
    $db = new mysqli($host, $username, $password, $database, $port);
    if ($db->connect_error) { die('数据库连接失败: ' . $db->connect_error); }
    $db->set_charset('utf8mb4');

    // 获取建表语句
    $ddlRes = $db->query("SHOW CREATE TABLE fa_auth_rule");
    $ddlRow = $ddlRes->fetch_assoc();
    $createSql = $ddlRow['Create Table'] ?? '';
    $ddlRes->free();

    $ts = date('Ymd_His');
    $file = __DIR__ . '/../database/data/fa_auth_rule_backup_local_' . $ts . '.sql';
    $fh = fopen($file, 'w');
    fwrite($fh, "SET FOREIGN_KEY_CHECKS=0;\n");
    fwrite($fh, "DROP TABLE IF EXISTS `fa_auth_rule`;\n");
    fwrite($fh, $createSql . ";\n\n");

    // 导出数据
    $rs = $db->query("SELECT * FROM fa_auth_rule ORDER BY id ASC");
    while ($row = $rs->fetch_assoc()) {
        $cols = array_keys($row);
        $vals = array_map(function($v) use ($db){ return isset($v) ? "'" . $db->real_escape_string($v) . "'" : 'NULL'; }, array_values($row));
        $sql = "INSERT INTO `fa_auth_rule` (`" . implode("`,`", $cols) . "`) VALUES (" . implode(",", $vals) . ");\n";
        fwrite($fh, $sql);
    }
    $rs->free();
    fclose($fh);

    println('✅ 备份完成：' . $file);
    $db->close();
} catch (Throwable $e) {
    println('执行异常：' . $e->getMessage());
}

?>