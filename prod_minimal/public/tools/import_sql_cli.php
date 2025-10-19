<?php
// 简易 MySQL 导入器：读取应用数据库配置，调用本机 mysql 客户端导入指定 SQL 文件
// 用法（CLI）：php public/tools/import_sql_cli.php --file="D:/path/to/prod_dump.sql"
// 用法（HTTP）：/public/tools/import_sql_cli.php?file=D:/path/to/prod_dump.sql

function findMysqlExecutable(): string {
    $candidates = [
        // 常见安装路径（phpstudy / XAMPP / 官方）
        'mysql', // PATH 中
        'D:/phpstudy_pro/Extensions/MySQL/bin/mysql.exe',
        'D:/phpstudy_pro/Extensions/MySQL5.7.26/bin/mysql.exe',
        'C:/xampp/mysql/bin/mysql.exe',
        'C:/Program Files/MySQL/MySQL Server 5.7/bin/mysql.exe',
        'C:/Program Files/MySQL/MySQL Server 8.0/bin/mysql.exe',
    ];
    foreach ($candidates as $exe) {
        // 简单存在性检测：PATH 情况下直接返回，由 shell 决定是否可执行
        if ($exe === 'mysql') return $exe;
        if (file_exists($exe)) return $exe;
    }
    return '';
}

function getArg($name, $default = null) {
    // CLI 参数
    if (!empty($_SERVER['argv'])) {
        foreach ($_SERVER['argv'] as $arg) {
            if (strpos($arg, "--{$name}=") === 0) {
                return substr($arg, strlen("--{$name}="));
            }
        }
    }
    // HTTP 参数
    if (isset($_GET[$name])) return $_GET[$name];
    return $default;
}

// 加载 ThinkPHP 基础与数据库配置
require dirname(__DIR__) . '/../thinkphp/base.php';
$dbConfigFile = dirname(__DIR__) . '/../application/database.php';
if (!file_exists($dbConfigFile)) { echo "[ERROR] database.php not found: {$dbConfigFile}\n"; exit(1);} 
$db = include $dbConfigFile;
$host = $db['hostname'] ?? '127.0.0.1';
$name = $db['database'] ?? '';
$user = $db['username'] ?? '';
$pass = $db['password'] ?? '';
$port = $db['hostport'] ?? 3306;

$file = getArg('file');
if (!$file || !file_exists($file)) {
    echo "[ERROR] SQL 文件不存在或未提供: 使用 --file=PATH 指定\n";
    exit(1);
}

$mysql = findMysqlExecutable();
if (!$mysql) {
    echo "[ERROR] 未找到 mysql 客户端，请安装或将其加入 PATH。\n";
    echo "常见路径示例: D:/phpstudy_pro/Extensions/MySQL*/bin/mysql.exe\n";
    exit(1);
}

// 注意：为避免交互式密码提示，-p 后紧跟密码（可能在进程列表中短暂可见）
$cmd = sprintf('"%s" -h %s -P %d -u %s -p%s %s < "%s"',
    $mysql, $host, $port, $user, $pass, $name, $file
);

echo "[INFO] Importing into {$name} on {$host}:{$port} using {$mysql}\n";
echo "[INFO] Source: {$file}\n";

// Windows 下通过 shell 执行；此脚本仅构建命令，实际执行请在终端运行：
// 例如：php public/tools/import_sql_cli.php --file="F:/dump/prod.sql"
echo "\n[RUN] 请在终端执行以下命令：\n{$cmd}\n";

echo "\n[NOTE] 如需覆盖现有数据，确保目标数据库 {$name} 正确且已备份。\n";