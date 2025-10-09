<?php
// 简单数据库连通性与表结构校验脚本
// 运行：php scripts/db_check.php

error_reporting(E_ALL);
ini_set('display_errors', 1);

function out($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
}

$result = [
    'loaded_env' => false,
    'config' => null,
    'connect_ok' => false,
    'error' => null,
    'tables' => [],
    'has_device_table' => false,
];

try {
    // 初始化 ThinkPHP，确保 Env 与配置可用
    require_once __DIR__ . '/../thinkphp/base.php';
    // 加载数据库配置
    $config = include __DIR__ . '/../application/database.php';
    $result['config'] = [
        'hostname' => $config['hostname'] ?? null,
        'database' => $config['database'] ?? null,
        'username' => $config['username'] ?? null,
        'hostport' => $config['hostport'] ?? null,
        'charset'  => $config['charset'] ?? null,
        'prefix'   => $config['prefix'] ?? null,
    ];

    // 检测 .env 是否存在（仅提示，不强制）
    $envPath = realpath(__DIR__ . '/../.env');
    $result['loaded_env'] = $envPath !== false;

    // 使用 PDO 进行连接与表枚举
    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['hostname'], (int)$config['hostport'], $config['database'], $config['charset']
    );
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $result['connect_ok'] = true;

    // 列出部分关键表（如存在）
    $stmt = $pdo->query("SHOW TABLES");
    $tables = [];
    while ($row = $stmt->fetch(PDO::FETCH_NUM)) {
        $tables[] = $row[0];
    }
    $result['tables'] = $tables;
    // 根据常见命名尝试判断设备表是否存在
    foreach (['device', $config['prefix'] . 'device'] as $t) {
        if (in_array($t, $tables, true)) {
            $result['has_device_table'] = true;
            break;
        }
    }
} catch (Throwable $e) {
    $result['error'] = $e->getMessage();
}

out($result);