<?php
// 输出 fa_device 字段结构
// 运行：php scripts/db_table_fields.php

error_reporting(E_ALL);
ini_set('display_errors', 1);

function out($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
}

$result = [
    'table' => null,
    'fields' => [],
    'error' => null,
];

try {
    require_once __DIR__ . '/../thinkphp/base.php';
    $config = include __DIR__ . '/../application/database.php';
    $table = ($config['prefix'] ?? 'fa_') . 'device';
    $result['table'] = $table;

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['hostname'], (int)$config['hostport'], $config['database'], $config['charset']
    );
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $stmt = $pdo->query("SHOW FULL COLUMNS FROM `{$table}`");
    $fields = [];
    while ($row = $stmt->fetch()) {
        $fields[] = [
            'Field' => $row['Field'] ?? null,
            'Type' => $row['Type'] ?? null,
            'Null' => $row['Null'] ?? null,
            'Key' => $row['Key'] ?? null,
            'Default' => $row['Default'] ?? null,
            'Extra' => $row['Extra'] ?? null,
            'Comment' => $row['Comment'] ?? null,
        ];
    }
    $result['fields'] = $fields;
} catch (Throwable $e) {
    $result['error'] = $e->getMessage();
}

out($result);