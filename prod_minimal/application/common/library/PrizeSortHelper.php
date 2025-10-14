<?php

namespace app\common\library;

/**
 * 奖品排序统一处理工具类
 * 确保所有地方使用相同的排序逻辑
 */
class PrizeSortHelper
{
    /**
     * 统一的奖品排序函数
     * 按照position字段从小到大排序，没有position的放到最后
     * 
     * @param array $prizes 奖品数组
     * @return array 排序后的奖品数组
     */
    public static function sortPrizesByPosition($prizes)
    {
        if (!is_array($prizes) || empty($prizes)) {
            return $prizes;
        }
        
        usort($prizes, function($a, $b) {
            $posA = isset($a['position']) ? $a['position'] : 999;
            $posB = isset($b['position']) ? $b['position'] : 999;
            return $posA - $posB;
        });
        
        return $prizes;
    }
    
    /**
     * 对分润配置数据中的奖品进行排序
     * 
     * @param array $configData 分润配置数据
     * @return array 排序后的配置数据
     */
    public static function sortConfigPrizes($configData)
    {
        if (!is_array($configData) || !isset($configData['prizes'])) {
            return $configData;
        }
        
        // 排序供应商奖品
        if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
            $configData['prizes']['supplier']['data'] = self::sortPrizesByPosition($configData['prizes']['supplier']['data']);
        }
        
        // 排序商家奖品
        if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
            $configData['prizes']['merchant']['data'] = self::sortPrizesByPosition($configData['prizes']['merchant']['data']);
        }
        
        return $configData;
    }
    
    /**
     * 合并并排序供应商和商家奖品
     * 
     * @param array $supplierPrizes 供应商奖品
     * @param array $merchantPrizes 商家奖品
     * @return array 合并并排序后的奖品数组
     */
    public static function mergeAndSortPrizes($supplierPrizes = [], $merchantPrizes = [])
    {
        $allPrizes = [];
        $prizeIds = []; // 用于去重
        
        // 合并供应商奖品
        if (is_array($supplierPrizes)) {
            foreach ($supplierPrizes as $prize) {
                $prizeId = isset($prize['id']) ? intval($prize['id']) : 0;
                if ($prizeId > 0 && !in_array($prizeId, $prizeIds)) {
                    $prizeIds[] = $prizeId;
                    $prize['type'] = 'supplier'; // 标记奖品类型
                    $allPrizes[] = $prize;
                }
            }
        }
        
        // 合并商家奖品（去重：如果prize_id已存在，则跳过）
        if (is_array($merchantPrizes)) {
            foreach ($merchantPrizes as $prize) {
                $prizeId = isset($prize['id']) ? intval($prize['id']) : 0;
                if ($prizeId > 0 && !in_array($prizeId, $prizeIds)) {
                    $prizeIds[] = $prizeId;
                    $prize['type'] = 'merchant'; // 标记奖品类型
                    $allPrizes[] = $prize;
                }
            }
        }
        
        // 统一排序
        return self::sortPrizesByPosition($allPrizes);
    }
}