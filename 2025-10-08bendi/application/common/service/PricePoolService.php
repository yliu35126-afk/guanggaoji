<?php

namespace app\common\service;

use think\Db;

/**
 * 价格奖池服务
 * 为商品的活动价自动分配一个价格奖池（分润配置）
 *
 * 统一口径：价池=分润配置（表：fa_profit_config）。
 * - 所谓 `price_pool` 仅是 `profit_config_id` 的别名，用于展示/联查。
 * - 系统不使用也不创建 `fa_profit_price_pool` 独立表；所有读写统一走 `profit_config`。
 */
class PricePoolService
{
    /**
     * 根据活动价分配正确的价格奖池配置ID
     * 规则：选择抽奖金额大于等于活动价的最小配置
     * 确保活动价50元的奖品不会放到20元价池
     *
     * @param float|int|string $activityPrice 活动价格
     * @return int|null 返回 profit_config 表的配置 ID 或 null
     */
    public static function assignPricePool($activityPrice)
    {
        try {
            $price = (float)$activityPrice;

            // 读取启用的分润配置，按抽奖金额升序排列
            $rows = Db::name('profit_config')
                ->where('status', 'in', ['normal', 1])
                ->field('id, config_name, lottery_amount, config_data')
                ->order('lottery_amount asc, id asc')
                ->select();

            if (!$rows) {
                // 没有可用配置，返回 null
                \think\Log::warning('PricePoolService::assignPricePool 没有找到启用的分润配置');
                return null;
            }

            // 1) 优先精确等值匹配（含浮点容差）
            $epsilon = 0.0001;
            foreach ($rows as $row) {
                $amount = isset($row['lottery_amount']) ? (float)$row['lottery_amount'] : 0.0;
                if (abs($price - $amount) < $epsilon) {
                    $matchedId = (int)$row['id'];
                    \think\Log::info('PricePoolService::assignPricePool 等值匹配到配置ID: ' . $matchedId . ' 金额: ' . $amount);
                    return $matchedId;
                }
            }

            // 2) 区间匹配（如果配置中声明了 price_range）
            foreach ($rows as $row) {
                if (!empty($row['config_data'])) {
                    $configData = json_decode($row['config_data'], true);
                    if (is_array($configData) && isset($configData['price_range']) && is_array($configData['price_range'])) {
                        $min = isset($configData['price_range']['min']) ? (float)$configData['price_range']['min'] : null;
                        $max = isset($configData['price_range']['max']) ? (float)$configData['price_range']['max'] : null;
                        if ($min !== null && $max !== null && $price >= $min && $price <= $max) {
                            $matchedId = (int)$row['id'];
                            \think\Log::info('PricePoolService::assignPricePool 区间匹配到配置ID: ' . $matchedId . " 区间: [" . $min . ", " . $max . "]");
                            return $matchedId;
                        }
                    }
                }
            }

            // 3) 找最接近的抽奖金额（最近值），差值最小优先；如差值相同，优先 ID 较小的配置
            $closestDiff = INF;
            $closestId = null;
            $closestAmount = null;
            foreach ($rows as $row) {
                $amount = isset($row['lottery_amount']) ? (float)$row['lottery_amount'] : 0.0;
                $diff = abs($price - $amount);
                if ($diff < $closestDiff || ($diff === $closestDiff && (int)$row['id'] < (int)$closestId)) {
                    $closestDiff = $diff;
                    $closestId = (int)$row['id'];
                    $closestAmount = $amount;
                }
            }

            if ($closestId !== null) {
                \think\Log::info('PricePoolService::assignPricePool 最近匹配到配置ID: ' . $closestId . ' 金额: ' . $closestAmount . ' 与活动价差值: ' . $closestDiff);
                return $closestId;
            }

            // 4) 如果仍然没有命中，归类为待分类
            \think\Log::warning('PricePoolService::assignPricePool 未命中任何配置，归类为待分类');
            return null;

        } catch (\Throwable $e) {
            // 记录错误但不影响保存流程
            \think\Log::error('PricePoolService::assignPricePool 异常: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * 获取价格池配置列表
     * @return array
     */
    public static function getPricePoolConfigs()
    {
        try {
            return Db::name('profit_config')
                ->where('status', 'in', ['normal', 1])
                ->field('id, config_name, lottery_amount, config_data')
                ->order('lottery_amount asc')
                ->select();
        } catch (\Throwable $e) {
            \think\Log::error('PricePoolService::getPricePoolConfigs 异常: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * 获取价格池名称
     * @param int $pricePoolId 价格池ID
     * @return string
     */
    public static function getPricePoolName($pricePoolId)
    {
        try {
            if (!$pricePoolId) {
                return '未分类';
            }

            $config = Db::name('profit_config')
                ->where('id', $pricePoolId)
                ->field('config_name')
                ->find();

            return $config ? $config['config_name'] : '未知价格池';
        } catch (\Throwable $e) {
            \think\Log::error('PricePoolService::getPricePoolName 异常: ' . $e->getMessage());
            return '未知价格池';
        }
    }

    /**
     * 获取价格区间分类
     * @param float $activityPrice 活动价格
     * @return array 返回价格区间信息
     */
    public static function getPriceRangeCategory($activityPrice)
    {
        $price = (float)$activityPrice;
        
        if ($price <= 5.00) {
            return [
                'category' => 'low',
                'name' => '低价池',
                'range' => '¥0.01 - ¥5.00',
                'color' => 'success',
                'icon' => 'fa-arrow-down'
            ];
        } elseif ($price <= 50.00) {
            return [
                'category' => 'medium',
                'name' => '中价池',
                'range' => '¥5.01 - ¥50.00',
                'color' => 'warning',
                'icon' => 'fa-minus'
            ];
        } else {
            return [
                'category' => 'high',
                'name' => '高价池',
                'range' => '¥50.01 以上',
                'color' => 'danger',
                'icon' => 'fa-arrow-up'
            ];
        }
    }

    /**
     * 获取所有价格区间分类
     * @return array
     */
    public static function getAllPriceRangeCategories()
    {
        return [
            'low' => [
                'category' => 'low',
                'name' => '低价池',
                'range' => '¥0.01 - ¥5.00',
                'color' => 'success',
                'icon' => 'fa-arrow-down'
            ],
            'medium' => [
                'category' => 'medium',
                'name' => '中价池',
                'range' => '¥5.01 - ¥50.00',
                'color' => 'warning',
                'icon' => 'fa-minus'
            ],
            'high' => [
                'category' => 'high',
                'name' => '高价池',
                'range' => '¥50.01 以上',
                'color' => 'danger',
                'icon' => 'fa-arrow-up'
            ]
        ];
    }

    /**
     * 根据价格区间分类获取奖品统计
     * @return array
     */
    public static function getPrizeStatsByPriceRange()
    {
        try {
            $stats = [
                'low' => ['count' => 0, 'total_value' => 0],
                'medium' => ['count' => 0, 'total_value' => 0],
                'high' => ['count' => 0, 'total_value' => 0]
            ];

            // 查询所有启用的奖品
            $prizes = Db::name('prize')
                // 兼容枚举字符串与数字：normal 或 1 视为启用
                ->where('status', 'in', ['normal', 1])
                ->field('activity_price')
                ->select();

            foreach ($prizes as $prize) {
                $price = (float)$prize['activity_price'];
                $category = self::getPriceRangeCategory($price);
                
                $stats[$category['category']]['count']++;
                $stats[$category['category']]['total_value'] += $price;
            }

            return $stats;
        } catch (\Throwable $e) {
            \think\Log::error('PricePoolService::getPrizeStatsByPriceRange 异常: ' . $e->getMessage());
            return [
                'low' => ['count' => 0, 'total_value' => 0],
                'medium' => ['count' => 0, 'total_value' => 0],
                'high' => ['count' => 0, 'total_value' => 0]
            ];
        }
    }
}
