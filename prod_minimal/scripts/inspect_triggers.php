<?php
/**
 * 触发器检查与重建语句生成（去掉 DEFINER / SQL SECURITY DEFINER）
 * 用法：
 *   php scripts/inspect_triggers.php            // 使用 application/database.php 的库
 *   php scripts/inspect_triggers.php --db=beifenxianshang
 *   php scripts/inspect_triggers.php --db=beifenxianshang > triggers.sql
 */

error_reporting(E_ALL);
ini_set('display_errors', '1');

require __DIR__ . '/../thinkphp/base.php';
$cfgFile = __DIR__ . '/../application/database.php';
if (!file_exists($cfgFile)) { fwrite(STDERR, "database.php not found\n"); exit(1); }
$cfg = include $cfgFile;

// 解析命令行参数
$overrideDb = null;
foreach ($argv as $arg) {
  if (strpos($arg, '--db=') === 0) {
    $overrideDb = trim(substr($arg, 5));
  }
}

$dbHost = isset($cfg['hostname']) ? $cfg['hostname'] : '127.0.0.1';
$dbName = $overrideDb ?: (isset($cfg['database']) ? $cfg['database'] : '');
$dbUser = isset($cfg['username']) ? $cfg['username'] : 'root';
$dbPass = isset($cfg['password']) ? $cfg['password'] : '';
$dbPort = isset($cfg['hostport']) ? $cfg['hostport'] : 3306;

if (!$dbName) { fwrite(STDERR, "No database name resolved.\n"); exit(1); }

// 使用 PDO 以避免触发器输出被 ThinkPHP 格式化
$dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8', $dbHost, $dbPort, $dbName);
try {
  $pdo = new PDO($dsn, $dbUser, $dbPass, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
  ]);
} catch (Throwable $e) {
  fwrite(STDERR, 'DB connect error: ' . $e->getMessage() . "\n");
  exit(1);
}

// 查询触发器
$triggers = [];
try {
  $stmt = $pdo->query('SHOW TRIGGERS');
  while ($row = $stmt->fetch()) {
    // SHOW TRIGGERS 列包含：Trigger, Event, Table, Statement, Timing, Definer, sql_mode, Created, etc.
    $triggers[] = [
      'Trigger'   => $row['Trigger'] ?? '',
      'Event'     => $row['Event'] ?? '',
      'Table'     => $row['Table'] ?? '',
      'Timing'    => $row['Timing'] ?? '',
      'Definer'   => $row['Definer'] ?? '',
      'Created'   => $row['Created'] ?? '',
      'sql_mode'  => $row['sql_mode'] ?? '',
      'Statement' => $row['Statement'] ?? '',
    ];
  }
} catch (Throwable $e) {
  fwrite(STDERR, 'SHOW TRIGGERS error: ' . $e->getMessage() . "\n");
  exit(1);
}

// 输出简要信息
fwrite(STDOUT, "==== 触发器列表 (数据库: {$dbName}) ====\n");
foreach ($triggers as $t) {
  fwrite(STDOUT, sprintf("- %s [%s %s ON %s] Definer=%s Created=%s\n",
    $t['Trigger'], $t['Timing'], $t['Event'], $t['Table'], $t['Definer'], $t['Created']));
}
if (empty($triggers)) {
  fwrite(STDOUT, "(无触发器)\n");
}

fwrite(STDOUT, "\n==== 建议的重建语句（已移除 DEFINER）====\n");

// 生成 CREATE TRIGGER 语句（不含 DEFINER），并加上 DELIMITER 以便直接执行
foreach ($triggers as $t) {
  $name = $t['Trigger'];
  $event = strtoupper($t['Event']);      // INSERT/UPDATE/DELETE
  $timing = strtoupper($t['Timing']);    // BEFORE/AFTER
  $table = $t['Table'];
  $stmtBody = trim($t['Statement'] ?? '');

  // 判断是否已经包含 BEGIN ... END
  $hasBeginEnd = preg_match('/\bBEGIN\b/i', $stmtBody) && preg_match('/\bEND\b/i', $stmtBody);
  if (!$hasBeginEnd) {
    // 包一层 BEGIN/END，兼容单条语句触发器
    $stmtBody = "BEGIN\n  " . rtrim($stmtBody, ';') . ";\nEND";
  }

  $create = [];
  $create[] = "DELIMITER $$";
  $create[] = sprintf("DROP TRIGGER IF EXISTS `%s`$$", $name);
  $create[] = sprintf("CREATE TRIGGER `%s` %s %s ON `%s` FOR EACH ROW\n%s$$",
    $name, $timing, $event, $table, $stmtBody);
  $create[] = "DELIMITER ;";

  fwrite(STDOUT, implode("\n", $create) . "\n\n");
}

fwrite(STDOUT, "提示：若导入 .sql 报错为 Access denied; you need SUPER privilege for this operation，\n通常是因为 dump 中存在 DEFINER=... 或 SQL SECURITY DEFINER。\n解决：去除这些子句后，以具备 TRIGGER 权限的普通用户重新导入即可。\n\n");