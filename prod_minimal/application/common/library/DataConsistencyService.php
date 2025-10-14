<?php

namespace app\common\library;

use think\Db;
use think\Log;
use think\Exception;

/**
 * 数据一致性服务
 * 确保奖品与分润配置数据的一致性
 */
class DataConsistencyService
{
    /**
     * 检查奖品与分润配置的数据一致性
     * @param int $configId 配置ID，为空时检查所有配置
     * @return array 检查结果
     */
    public static function checkConsistency($configId = null)
    {
        $inconsistencies = [];
        
        if ($configId) {
            $configs = Db::name('profit_config')->where('id', $configId)->where('status', 1)->select();
        } else {
            $configs = Db::name('profit_config')->where('status', 1)->select();
        }
        
        foreach ($configs as $config) {
            $result = self::checkSingleConfig($config);
            if (!$result['consistent']) {
                $inconsistencies[] = $result;
            }
        }
        
        return $inconsistencies;
    }
    
    /**
     * 检查单个配置的数据一致性
     */
    public static function checkSingleConfig($config)
    {
        $configId = $config['id'];
        
        // 统计数据库中的奖品
        $dbPrizes = Db::name('prize')
            ->where('profit_config_id', $configId)
            ->where('status', 1)
            ->field('id,activity_price,merchant_user_id,supplier_user_id')
            ->select();
        
        $dbStats = self::calculatePrizeStats($dbPrizes);
        
        // 统计配置数据中的奖品
        $configData = json_decode($config['config_data'], true) ?: [];
        $configStats = self::calculateConfigStats($configData);
        
        // 检查一致性
        $issues = [];
        
        if ($dbStats['total'] !== $configStats['total']) {
            $issues[] = "总数量不一致: 数据库{$dbStats['total']}个，配置{$configStats['total']}个";
        }
        
        if ($dbStats['merchant'] !== $configStats['merchant']) {
            $issues[] = "商户奖品不一致: 数据库{$dbStats['merchant']}个，配置{$configStats['merchant']}个";
        }
        
        if ($dbStats['supplier'] !== $configStats['supplier']) {
            $issues[] = "供应商奖品不一致: 数据库{$dbStats['supplier']}个，配置{$configStats['supplier']}个";
        }
        
        return [
            'consistent' => empty($issues),
            'config_id' => $configId,
            'config_name' => $config['config_name'],
            'issues' => $issues,
            'db_stats' => $dbStats,
            'config_stats' => $configStats
        ];
    }
    
    /**
     * 计算数据库奖品统计
     */
    private static function calculatePrizeStats($prizes)
    {
        $stats = ['total' => 0, 'merchant' => 0, 'supplier' => 0, 'by_price' => []];

        foreach ($prizes as $prize) {
            // 与 autoFix 保持一致的类型归属逻辑：优先商户，其次供应商，其他跳过
            $prizeType = null;
            if (!empty($prize['merchant_user_id']) && empty($prize['supplier_user_id'])) {
                $prizeType = 'merchant';
            } elseif (!empty($prize['supplier_user_id']) && empty($prize['merchant_user_id'])) {
                $prizeType = 'supplier';
            } elseif (!empty($prize['merchant_user_id']) && !empty($prize['supplier_user_id'])) {
                $prizeType = 'merchant';
            } else {
                // 既无商户也无供应商归属，不计入统计
                continue;
            }

            $stats['total']++;
            $price = floatval($prize['activity_price']);
            if (!isset($stats['by_price'][$price])) {
                $stats['by_price'][$price] = 0;
            }
            $stats['by_price'][$price]++;

            $stats[$prizeType]++;
        }

        return $stats;
    }
    
    /**
     * 计算配置数据统计
     */
    private static function calculateConfigStats($configData)
    {
        $stats = ['total' => 0, 'merchant' => 0, 'supplier' => 0, 'by_price' => []];
        
        if (isset($configData['prizes']['merchant']['data'])) {
            $merchantPrizes = $configData['prizes']['merchant']['data'];
            $stats['merchant'] = count($merchantPrizes);
            $stats['total'] += $stats['merchant'];
            
            foreach ($merchantPrizes as $prize) {
                $price = floatval($prize['activity_price'] ?? 0);
                if (!isset($stats['by_price'][$price])) {
                    $stats['by_price'][$price] = 0;
                }
                $stats['by_price'][$price]++;
            }
        }
        
        if (isset($configData['prizes']['supplier']['data'])) {
            $supplierPrizes = $configData['prizes']['supplier']['data'];
            $stats['supplier'] = count($supplierPrizes);
            $stats['total'] += $stats['supplier'];
            
            foreach ($supplierPrizes as $prize) {
                $price = floatval($prize['activity_price'] ?? 0);
                if (!isset($stats['by_price'][$price])) {
                    $stats['by_price'][$price] = 0;
                }
                $stats['by_price'][$price]++;
            }
        }
        
        return $stats;
    }
    
    /**
     * 自动修复数据不一致问题
     * @param int $configId 配置ID
     * @return bool 修复是否成功
     */
    public static function autoFix($configId)
    {
        try {
            Db::startTrans();
            
            $config = Db::name('profit_config')->where('id', $configId)->find();
            if (!$config) {
                throw new Exception('配置不存在');
            }
            
            // 获取数据库中分配给此配置的所有奖品
            $dbPrizes = Db::name('prize')
                ->where('profit_config_id', $configId)
                ->where('status', 1)
                ->select();
            
            // 重新构建配置数据
            $configData = json_decode($config['config_data'], true) ?: [];
            
            // 初始化奖品配置结构
            if (!isset($configData['prizes'])) {
                $configData['prizes'] = [];
            }
            
            $configData['prizes']['merchant'] = ['type' => 'merchant', 'data' => []];
            $configData['prizes']['supplier'] = ['type' => 'supplier', 'data' => []];
            
            // 重新添加所有奖品
            foreach ($dbPrizes as $prize) {
                $prizeType = null;
                
                // 更精确的奖品类型判断
                if (!empty($prize['merchant_user_id']) && empty($prize['supplier_user_id'])) {
                    $prizeType = 'merchant';
                } elseif (!empty($prize['supplier_user_id']) && empty($prize['merchant_user_id'])) {
                    $prizeType = 'supplier';
                } elseif (!empty($prize['merchant_user_id']) && !empty($prize['supplier_user_id'])) {
                    // 同时有商户和供应商ID，优先分配给商户
                    $prizeType = 'merchant';
                    Log::warning("奖品ID {$prize['id']} 同时有商户和供应商ID，分配给商户", ['config_id' => $configId]);
                } else {
                    // 既没有商户ID也没有供应商ID，跳过此奖品
                    Log::warning("奖品ID {$prize['id']} 没有商户或供应商ID，跳过同步", ['config_id' => $configId]);
                    continue;
                }
                
                $prizeData = [
                    'id' => intval($prize['id']),
                    'name' => (string)($prize['prize_name'] ?? ''),
                    'image' => (string)($prize['prize_image'] ?? ''),
                    'original_price' => (float)($prize['original_price'] ?? 0),
                    'activity_price' => (float)($prize['activity_price'] ?? 0),
                    'probability' => 10.0,
                    'weight' => 1,
                    'round_quota' => 0,
                    'added_time' => time()
                ];
                
                $configData['prizes'][$prizeType]['data'][] = $prizeData;
            }
            
            $configData['prizes']['merchant']['updated_time'] = time();
            $configData['prizes']['supplier']['updated_time'] = time();
            
            // 更新配置
            Db::name('profit_config')->where('id', $configId)->update([
                'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE),
                'updatetime' => time()
            ]);
            
            Db::commit();
            
            // 修复成功后清理相关缓存，避免历史缓存造成的不一致显示
            try {
                \app\common\library\QueryCacheService::clearOrderCache();
                \app\common\library\QueryCacheService::clearProfitCache();
                \app\common\library\CacheService::clear(\app\common\library\CacheService::KEY_PRIZE_CONFIG);
                \app\common\library\CacheService::clear(\app\common\library\CacheService::KEY_DEVICE_LIST);
            } catch (\Exception $ce) {
                Log::warning("自动修复后清缓存失败: " . $ce->getMessage(), ['config_id' => $configId]);
            }
            
            Log::info("数据一致性自动修复成功", ['config_id' => $configId]);
            return true;
            
        } catch (\Exception $e) {
            Db::rollback();
            Log::error("数据一致性自动修复失败: " . $e->getMessage(), ['config_id' => $configId]);
            return false;
        }
    }
    
    /**
     * 在奖品操作后自动检查并修复数据一致性
     * @param int $prizeId 奖品ID
     * @param int $configId 配置ID
     */
    public static function autoCheckAfterPrizeOperation($prizeId, $configId)
    {
        try {
            // 检查数据一致性
            $inconsistencies = self::checkConsistency($configId);
            
            if (!empty($inconsistencies)) {
                Log::warning("检测到数据不一致，自动修复中", [
                    'prize_id' => $prizeId,
                    'config_id' => $configId,
                    'issues' => $inconsistencies[0]['issues'] ?? []
                ]);
                
                // 自动修复
                if (self::autoFix($configId)) {
                    // 修复成功后清理相关缓存，避免历史缓存造成的不一致显示
                    try {
                        \app\common\library\QueryCacheService::clearOrderCache();
                        \app\common\library\QueryCacheService::clearProfitCache();
                        \app\common\library\CacheService::clear(\app\common\library\CacheService::KEY_PRIZE_CONFIG);
                        \app\common\library\CacheService::clear(\app\common\library\CacheService::KEY_DEVICE_LIST);
                    } catch (\Exception $ce) {
                        Log::warning("自动修复后清缓存失败: " . $ce->getMessage(), ['config_id' => $configId, 'prize_id' => $prizeId]);
                    }
                }
            }
            
        } catch (\Exception $e) {
            Log::error("自动检查数据一致性失败: " . $e->getMessage(), [
                'prize_id' => $prizeId,
                'config_id' => $configId
            ]);
        }
    }
    
    /**
     * 定期检查所有配置的数据一致性
     * 可以通过定时任务调用
     */
    public static function scheduledCheck()
    {
        try {
            $inconsistencies = self::checkConsistency();
            
            if (!empty($inconsistencies)) {
                Log::warning("定期检查发现数据不一致", [
                    'count' => count($inconsistencies),
                    'configs' => array_column($inconsistencies, 'config_id')
                ]);
                
                // 自动修复所有不一致的配置
                foreach ($inconsistencies as $issue) {
                    if (self::autoFix($issue['config_id'])) {
                        // 修复成功后清理相关缓存，避免历史缓存造成的不一致显示
                        try {
                            \app\common\library\QueryCacheService::clearOrderCache();
                            \app\common\library\QueryCacheService::clearProfitCache();
                            \app\common\library\CacheService::clear(\app\common\library\CacheService::KEY_PRIZE_CONFIG);
                            \app\common\library\CacheService::clear(\app\common\library\CacheService::KEY_DEVICE_LIST);
                        } catch (\Exception $ce) {
                            Log::warning("定期修复后清缓存失败: " . $ce->getMessage(), ['config_id' => $issue['config_id']]);
                        }
                    }
                }
            }
            
        } catch (\Exception $e) {
            Log::error("定期数据一致性检查失败: " . $e->getMessage());
        }
    }
}