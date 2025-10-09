<?php
// 备份当前权限节点表 fa_auth_rule 到 database/data 目录

chdir(dirname(__DIR__));
require './thinkphp/base.php';

// 注入数据库配置
try {
    $cfgPath = __DIR__ . '/../application/database.php';
    if (file_exists($cfgPath)) {
        $dbCfg = include $cfgPath;
        if (is_array($dbCfg)) { \think\Config::set('database', $dbCfg); }
    }
} catch (Throwable $e) { /* ignore */ }

use think\Db;

function println($msg){ echo $msg."\n"; }

try {
    // 获取 CREATE TABLE 语句
    $row = Db::query("SHOW CREATE TABLE `fa_auth_rule`");
    if (!$row || !isset($row[0]['Create Table'])) {
        throw new \RuntimeException('无法获取 fa_auth_rule 的建表语句');
    }
    $createSql = $row[0]['Create Table'] . ";\n\n";

    // 导出数据为 INSERT 语句
    $data = Db::query("SELECT * FROM `fa_auth_rule`");
    $insertSql = '';
    if ($data) {
        foreach ($data as $d) {
            $cols = array_keys($d);
            $vals = array_map(function($v){
                if ($v === null) return 'NULL';
                return "'" . str_replace("'", "''", (string)$v) . "'";
            }, array_values($d));
            $insertSql .= "INSERT INTO `fa_auth_rule` (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', $vals) . ");\n";
        }
    }

    $outDir = __DIR__ . '/../database/data';
    if (!is_dir($outDir)) { @mkdir($outDir, 0777, true); }
    $ts = date('Ymd_His');
    $outFile = $outDir . "/fa_auth_rule_backup_{$ts}.sql";

    $prefix = "SET FOREIGN_KEY_CHECKS=0;\nDROP TABLE IF EXISTS `fa_auth_rule`;\n";
    $content = $prefix . $createSql . $insertSql . "\nSET FOREIGN_KEY_CHECKS=1;\n";
    if (file_put_contents($outFile, $content) === false) {
        throw new \RuntimeException('写入备份文件失败: ' . $outFile);
    }

    println('✅ 备份完成: ' . $outFile);
    exit(0);
} catch (Throwable $e) {
    println('❌ 备份失败: ' . $e->getMessage());
    exit(1);
}

?>