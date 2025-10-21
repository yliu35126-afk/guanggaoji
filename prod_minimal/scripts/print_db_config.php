<?php
// 输出当前数据库配置，用于快速判断是否连接线上库
require __DIR__ . '/../thinkphp/base.php';
$cfgFile = __DIR__ . '/../application/database.php';
if (!file_exists($cfgFile)) { fwrite(STDERR, "database.php not found\n"); exit(1); }
$cfg = include $cfgFile;
$host = isset($cfg['hostname']) ? $cfg['hostname'] : '';
$db = isset($cfg['database']) ? $cfg['database'] : '';
$user = isset($cfg['username']) ? $cfg['username'] : '';
$port = isset($cfg['hostport']) ? $cfg['hostport'] : '';
echo json_encode(['hostname'=>$host,'database'=>$db,'username'=>$user,'hostport'=>$port], JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES) . "\n";