<?php
// 测试getProfitConfigs接口
define('APP_PATH', __DIR__ . '/application/');
require __DIR__ . '/thinkphp/start.php';

// 直接调用数据库查询
try {
    $configs = \think\Db::name('profit_config')
        ->where('status', 1)
        ->field('id, config_name, lottery_amount, config_data')
        ->order('lottery_amount ASC')
        ->select();
    
    echo "=== 分润配置原始数据 ===\n";
    print_r($configs);
    
    // 为每个配置添加产品数量统计
    foreach ($configs as &$config) {
        $productCount = 0;
        
        if (!empty($config['config_data'])) {
            $configData = json_decode($config['config_data'], true);
            
            if (is_array($configData) && isset($configData['prizes'])) {
                // 统计商家奖品数量
                if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                    $productCount += count($configData['prizes']['merchant']['data']);
                }
                
                // 统计供应商奖品数量
                if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                    $productCount += count($configData['prizes']['supplier']['data']);
                }
            }
        }
        
        $config['product_count'] = $productCount;
        // 移除config_data字段，减少数据传输量
        unset($config['config_data']);
    }
    
    echo "\n=== 处理后的数据 ===\n";
    print_r($configs);
    
    echo "\n=== JSON格式 ===\n";
    echo json_encode(['code' => 1, 'msg' => '获取成功', 'data' => $configs], JSON_UNESCAPED_UNICODE);
    
} catch (\Exception $e) {
    echo "错误: " . $e->getMessage();
}