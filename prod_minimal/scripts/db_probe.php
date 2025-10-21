<?php
require __DIR__ . '/../thinkphp/base.php';
$cfgFile = __DIR__ . '/../application/database.php';
$cfg = include $cfgFile;
\think\Db::setConfig($cfg);
try {
  $rows = \think\Db::query('SELECT @@hostname AS host, @@version AS version, @@version_comment AS comment, DATABASE() AS dbname');
  echo json_encode($rows, JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n";
} catch (\Throwable $e) {
  fwrite(STDERR, 'DB probe error: ' . $e->getMessage() . "\n");
  exit(1);
}