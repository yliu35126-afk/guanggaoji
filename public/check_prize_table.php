<?php
// 检查奖品表结构和数据
header('Content-Type: text/html; charset=utf-8');

// 数据库连接配置
$host = '127.0.0.1';
$dbname = 'tv923';
$username = 'tv923';
$password = '123456';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<h2>检查奖品表结构和数据</h2>";
    
    // 1. 查看奖品表结构
    echo "<h3>1. 奖品表结构</h3>";
    $stmt = $pdo->query("DESCRIBE fa_prize");
    $fields = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1'>";
    echo "<tr><th>字段名</th><th>类型</th><th>是否为空</th><th>键</th><th>默认值</th><th>额外</th></tr>";
    foreach ($fields as $field) {
        echo "<tr>";
        echo "<td>" . $field['Field'] . "</td>";
        echo "<td>" . $field['Type'] . "</td>";
        echo "<td>" . $field['Null'] . "</td>";
        echo "<td>" . $field['Key'] . "</td>";
        echo "<td>" . $field['Default'] . "</td>";
        echo "<td>" . $field['Extra'] . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
    // 2. 查看配置中引用的奖品
    echo "<h3>2. 配置中引用的奖品详情</h3>";
    $prizeIds = [53, 54, 55, 56, 57, 58, 59, 60, 61, 62, 63, 64, 65, 66, 67, 68];
    
    foreach ($prizeIds as $prizeId) {
        $stmt = $pdo->prepare("SELECT * FROM fa_prize WHERE id = ?");
        $stmt->execute([$prizeId]);
        $prize = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($prize) {
            echo "<h4>奖品ID: {$prizeId}</h4>";
            echo "<table border='1'>";
            foreach ($prize as $key => $value) {
                echo "<tr><td>{$key}</td><td>" . htmlspecialchars($value) . "</td></tr>";
            }
            echo "</table>";
        } else {
            echo "<p>❌ 奖品ID {$prizeId} 不存在</p>";
        }
    }
    
    // 3. 查看所有奖品的概率信息
    echo "<h3>3. 所有奖品的概率信息</h3>";
    $stmt = $pdo->query("SELECT id, prize_name, winning_probability, stock_probability, random_probability FROM fa_prize WHERE id IN (" . implode(',', $prizeIds) . ") ORDER BY id");
    $prizes = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo "<table border='1'>";
    echo "<tr><th>ID</th><th>名称</th><th>中奖概率</th><th>库存概率</th><th>随机概率</th></tr>";
    foreach ($prizes as $prize) {
        echo "<tr>";
        echo "<td>" . $prize['id'] . "</td>";
        echo "<td>" . htmlspecialchars($prize['prize_name']) . "</td>";
        echo "<td>" . ($prize['winning_probability'] ?? '无') . "</td>";
        echo "<td>" . ($prize['stock_probability'] ?? '无') . "</td>";
        echo "<td>" . ($prize['random_probability'] ?? '无') . "</td>";
        echo "</tr>";
    }
    echo "</table>";
    
} catch (PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage();
}
?>