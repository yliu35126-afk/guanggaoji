<?php
// 统一修复 fa_prize 表的权重：确保为正值，默认 1
// 运行：php scripts/fix_prize_weights.php

error_reporting(E_ALL);
ini_set('display_errors', 1);

function out($data) {
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) . PHP_EOL;
}

$result = [
    'connect_ok' => false,
    'table' => null,
    'prefix' => null,
    'column_created' => false,
    'updated_rows' => 0,
    'error' => null,
];

try {
    require_once __DIR__ . '/../thinkphp/base.php';
    $config = include __DIR__ . '/../application/database.php';
    $prefix = $config['prefix'] ?? '';
    $table = $prefix . 'prize';
    $result['prefix'] = $prefix;
    $result['table'] = $table;

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=%s',
        $config['hostname'], (int)$config['hostport'], $config['database'], $config['charset']
    );
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $result['connect_ok'] = true;

    // 检查是否存在 weight 字段
    $checkSql = "SELECT COUNT(*) AS cnt FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = :table AND column_name = 'weight'";
    $stmt = $pdo->prepare($checkSql);
    $stmt->execute([':table' => $table]);
    $exists = (int)($stmt->fetch()['cnt'] ?? 0) > 0;

    if (!$exists) {
        // 若不存在则新增，默认值为 1
        $pdo->exec("ALTER TABLE `{$table}` ADD COLUMN `weight` INT NOT NULL DEFAULT 1 COMMENT '抽奖权重，默认1'");
        $result['column_created'] = true;
    }

    // 将非正数统一修复为 1
    $updateSql = "UPDATE `{$table}` SET `weight` = 1 WHERE `weight` IS NULL OR `weight` <= 0";
    $affected = $pdo->exec($updateSql);
    $result['updated_rows'] = (int)$affected;
} catch (Throwable $e) {
    $result['error'] = $e->getMessage();
}

out($result);