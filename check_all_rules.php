<?php
$pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=tv923;charset=utf8mb4', 'tv923', '123456');
$stmt = $pdo->prepare('SELECT id, name, title, type, status FROM fa_auth_rule ORDER BY id');
$stmt->execute();
$rules = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo "=== 所有权限规则 ===\n";
foreach ($rules as $rule) {
    echo "ID: {$rule['id']}, 名称: {$rule['name']}, 标题: {$rule['title']}, 类型: {$rule['type']}\n";
}
?>