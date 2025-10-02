<?php

namespace app\common\service;

use think\Db;

/**
 * 价格奖池服务
 * 为商品的活动价自动分配一个价格奖池（分润配置）
 */
class PricePoolService
{
    /**
     * 根据活动价分配最接近的价格奖池配置ID
     * 若无可用配置，返回 null，避免抛错
     *
     * @param float|int|string $activityPrice 活动价格
     * @return int|null 返回 profit_config 表的配置 ID 或 null
     */
    public static function assignPricePool($activityPrice)
    {
        try {
            $price = (float)$activityPrice;

            // 读取启用的分润配置
            $rows = Db::name('profit_config')
                ->where('status', 1)
                ->field('id, lottery_amount')
                ->order('lottery_amount asc, id asc')
                ->select();

            if (!$rows) {
                // 没有可用配置，返回 null（由模型自行处理默认值）
                return null;
            }

            // 选择 lottery_amount 与活动价差值最小的配置
            $closestId = null;
            $closestDiff = null;
            foreach ($rows as $row) {
                $amount = isset($row['lottery_amount']) ? (float)$row['lottery_amount'] : 0.0;
                $diff = abs($price - $amount);
                if ($closestDiff === null || $diff < $closestDiff) {
                    $closestDiff = $diff;
                    $closestId = (int)$row['id'];
                }
            }

            return $closestId;
        } catch (\Throwable $e) {
            // 记录错误但不影响保存流程
            \think\Log::error('PricePoolService::assignPricePool 异常: ' . $e->getMessage());
            return null;
        }
    }
}