<?php
// 检查分润配置数据结构
header('Content-Type: text/html; charset=utf-8');

// 数据库连接配置
$host = '127.0.0.1';
$dbname = 'tv923';
$username = 'tv923';
$password = '123456';

try {
    $pdo = new PDO("mysql:host=$host;dbname=$dbname;charset=utf8mb4", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "<h2>检查分润配置数据结构</h2>";
    
    // 查询配置ID为5的分润配置
    $stmt = $pdo->prepare("SELECT * FROM fa_profit_config WHERE id = 5");
    $stmt->execute();
    $config = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$config) {
        echo "❌ 配置ID为5的分润配置不存在<br>";
        exit;
    }
    
    echo "✅ 找到配置: " . $config['config_name'] . "<br>";
    
    // 解析配置数据
    $configData = json_decode($config['config_data'], true);
    
    echo "<h3>配置数据结构:</h3>";
    echo "<pre>";
    print_r($configData);
    echo "</pre>";
    
    // 检查奖品数据
    if (isset($configData['prizes'])) {
        echo "<h3>奖品配置:</h3>";
        
        if (isset($configData['prizes']['merchant']['data'])) {
            $merchantPrizes = $configData['prizes']['merchant']['data'];
            echo "商家奖品数量: " . count($merchantPrizes) . "<br>";
            
            foreach ($merchantPrizes as $index => $prize) {
                echo "商家奖品 " . ($index + 1) . ":<br>";
                echo "- ID: " . ($prize['id'] ?? '未设置') . "<br>";
                echo "- 名称: " . ($prize['name'] ?? '未设置') . "<br>";
                echo "- 概率: " . ($prize['probability'] ?? '未设置') . "%<br>";
                echo "- 价值: " . ($prize['value'] ?? '未设置') . "<br>";
                echo "<br>";
            }
        }
        
        if (isset($configData['prizes']['supplier']['data'])) {
            $supplierPrizes = $configData['prizes']['supplier']['data'];
            echo "供应商奖品数量: " . count($supplierPrizes) . "<br>";
            
            foreach ($supplierPrizes as $index => $prize) {
                echo "供应商奖品 " . ($index + 1) . ":<br>";
                echo "- ID: " . ($prize['id'] ?? '未设置') . "<br>";
                echo "- 名称: " . ($prize['name'] ?? '未设置') . "<br>";
                echo "- 概率: " . ($prize['probability'] ?? '未设置') . "%<br>";
                echo "- 价值: " . ($prize['value'] ?? '未设置') . "<br>";
                echo "<br>";
            }
        }
    } else {
        echo "❌ 配置中没有奖品数据<br>";
    }
    
} catch (PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage();
}
?>