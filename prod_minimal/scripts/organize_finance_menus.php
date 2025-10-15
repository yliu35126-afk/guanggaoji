<?php
// 将“财务相关”菜单统一归入“财务管理”父级，并补齐权限节点
// 用法：php scripts/organize_finance_menus.php

function parseEnvFile($path)
{
    $env = [];
    if (!file_exists($path)) return $env;
    foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
        $line = trim($line);
        if ($line === '' || $line[0] === '#') continue;
        $pos = strpos($line, '='); if ($pos === false) continue;
        $key = trim(substr($line, 0, $pos));
        $value = trim(substr($line, $pos + 1));
        if ((strlen($value) >= 2) && (
            ($value[0] === '"' && $value[strlen($value)-1] === '"') ||
            ($value[0] === '\'' && $value[strlen($value)-1] === '\'')
        )) { $value = substr($value, 1, -1); }
        $env[$key] = $value;
    }
    return $env;
}

function getDbConfig()
{
    $baseDir = __DIR__ . '/../';
    $env = [];
    foreach ([$baseDir.'.env', $baseDir.'.env.prod', $baseDir.'.env.prod.example', $baseDir.'.env.example'] as $p) {
        $env = parseEnvFile($p) + $env;
    }
    return [
        'host' => $env['DB_HOST'] ?? '127.0.0.1',
        'name' => $env['DB_NAME'] ?? 'beifenxianshang',
        'user' => $env['DB_USER'] ?? 'beifenxianshang',
        'pass' => $env['DB_PASS'] ?? 'beifenxianshang',
        'port' => $env['DB_PORT'] ?? '3306',
        'charset' => $env['DB_CHARSET'] ?? 'utf8',
        'prefix' => $env['DB_PREFIX'] ?? 'fa_',
    ];
}

function connect(PDO &$pdo = null)
{
    $cfg = getDbConfig();
    $dsn = "mysql:host={$cfg['host']};port={$cfg['port']};dbname={$cfg['name']};charset={$cfg['charset']}";
    $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    return $cfg;
}

function getOrCreateFinanceParent(PDO $pdo, $prefix)
{
    // 查找 title=财务管理 或 name=finance
    $stmt = $pdo->prepare("SELECT id FROM `{$prefix}auth_rule` WHERE (title='财务管理' OR name='finance') AND pid=0 LIMIT 1");
    $stmt->execute();
    $row = $stmt->fetch();
    if ($row && isset($row['id'])) return (int)$row['id'];

    // 不存在则创建父菜单
    $sql = "INSERT INTO `{$prefix}auth_rule` (pid, name, title, ismenu, status, weigh) VALUES (0, 'finance', '财务管理', 1, 'normal', 9999)";
    $pdo->exec($sql);
    return (int)$pdo->lastInsertId();
}

function findControllerMenu(PDO $pdo, $prefix, $name)
{
    $stmt = $pdo->prepare("SELECT id, pid, name, title, ismenu, status FROM `{$prefix}auth_rule` WHERE name = :name LIMIT 1");
    $stmt->execute([':name' => $name]);
    return $stmt->fetch();
}

function upsertControllerMenu(PDO $pdo, $prefix, $name, $title, $parentId)
{
    $row = findControllerMenu($pdo, $prefix, $name);
    if ($row) {
        // 归类到父级，并确保展示
        $stmt = $pdo->prepare("UPDATE `{$prefix}auth_rule` SET pid = :pid, ismenu = 1, status = 'normal' WHERE id = :id");
        $stmt->execute([':pid' => $parentId, ':id' => $row['id']]);
        return (int)$row['id'];
    } else {
        // 创建控制器菜单
        $stmt = $pdo->prepare("INSERT INTO `{$prefix}auth_rule` (pid, name, title, ismenu, status, weigh) VALUES (:pid, :name, :title, 1, 'normal', 1000)");
        $stmt->execute([':pid' => $parentId, ':name' => $name, ':title' => $title]);
        return (int)$pdo->lastInsertId();
    }
}

function ensureCrudNodes(PDO $pdo, $prefix, $menuId, $controller)
{
    $map = [
        'index' => '查看',
        'add'   => '添加',
        'edit'  => '编辑',
        'del'   => '删除',
        'multi' => '批量更新',
    ];
    foreach ($map as $act => $title) {
        $name = $controller . '/' . $act;
        $stmt = $pdo->prepare("SELECT id FROM `{$prefix}auth_rule` WHERE name=:name AND pid=:pid LIMIT 1");
        $stmt->execute([':name' => $name, ':pid' => $menuId]);
        $row = $stmt->fetch();
        if (!$row) {
            $ins = $pdo->prepare("INSERT INTO `{$prefix}auth_rule` (pid, name, title, ismenu, status, weigh) VALUES (:pid, :name, :title, 0, 'normal', 0)");
            $ins->execute([':pid' => $menuId, ':name' => $name, ':title' => $title]);
            echo "新增权限节点: {$name} ({$title})" . PHP_EOL;
        }
    }
}

try {
    $cfg = connect($pdo);
    $prefix = $cfg['prefix'];
    echo "连接数据库：host={$cfg['host']} db={$cfg['name']} prefix={$prefix}" . PHP_EOL;

    $financeId = getOrCreateFinanceParent($pdo, $prefix);
    echo "父菜单[财务管理] id={$financeId}" . PHP_EOL;

    // 目标控制器：提现管理、财务流水、结算管理、分润记录（若存在则归类，不存在则创建）
    $targets = [
        ['name' => 'withdraw',      'title' => '提现管理'],
        ['name' => 'financeledger',  'title' => '财务流水'],
        ['name' => 'settlement',     'title' => '结算管理'],
        ['name' => 'profitrecord',   'title' => '分润记录'],
    ];

    foreach ($targets as $t) {
        $menuId = upsertControllerMenu($pdo, $prefix, $t['name'], $t['title'], $financeId);
        echo "归类控制器菜单：{$t['title']} ({$t['name']}) -> 财务管理，id={$menuId}" . PHP_EOL;
        ensureCrudNodes($pdo, $prefix, $menuId, $t['name']);
    }

    echo "整理完成。请执行：php think clear 清理缓存后在后台查看效果。" . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, 'Error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}