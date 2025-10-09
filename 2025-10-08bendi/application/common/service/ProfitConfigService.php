<?php

namespace app\common\service;

use think\Db;

/**
 * 分润配置服务（价池驱动）
 * 提供按活动价自动归槽到分润配置（profit_config）的能力。
 */
class ProfitConfigService
{
    /**
     * 按活动价归槽到分润配置价池ID
     * 规则：
     * 1) 先尝试精确等值匹配 `lottery_amount`
     * 2) 可扩展为区间匹配（如存在 price_min/price_max 字段时）
     * 3) 否则选择与活动价差值最小的配置（最近值）
     * 兼容启用状态：status IN ('normal', 1)
     *
     * @param float|string $activityPrice 活动价
     * @return int 匹配到的分润配置ID，未命中返回 0
     */
    public static function assignByPrice($activityPrice)
    {
        $price = round((float)$activityPrice, 2);

        // 读取所有启用的分润配置（按金额升序，便于最近值比较）
        $rows = Db::name('profit_config')
            ->where('status', 'in', ['normal', 1])
            ->field('id, lottery_amount, config_data')
            ->order('lottery_amount ASC')
            ->select();

        if (!$rows) {
            return 0;
        }

        // 1) 精确等值匹配
        foreach ($rows as $row) {
            $amount = isset($row['lottery_amount']) ? (float)$row['lottery_amount'] : null;
            if ($amount !== null && abs($amount - $price) < 0.00001) {
                return (int)$row['id'];
            }
        }

        // 2) 区间匹配（若未来在 config_data 中提供 price_range，则启用该逻辑）
        foreach ($rows as $row) {
            if (!empty($row['config_data'])) {
                $configData = json_decode($row['config_data'], true);
                if (is_array($configData) && isset($configData['price_range']) && is_array($configData['price_range'])) {
                    $min = isset($configData['price_range']['min']) ? (float)$configData['price_range']['min'] : null;
                    $max = isset($configData['price_range']['max']) ? (float)$configData['price_range']['max'] : null;
                    if ($min !== null && $max !== null && $price >= $min && $price <= $max) {
                        return (int)$row['id'];
                    }
                }
            }
        }

        // 3) 选择最近值（差值最小；若差值相同，优先ID较小）
        $closestDiff = INF;
        $closestId = 0;
        foreach ($rows as $row) {
            $amount = isset($row['lottery_amount']) ? (float)$row['lottery_amount'] : null;
            if ($amount === null) continue;
            $diff = abs($amount - $price);
            if ($diff < $closestDiff || ($diff === $closestDiff && (int)$row['id'] < $closestId)) {
                $closestDiff = $diff;
                $closestId = (int)$row['id'];
            }
        }

        return $closestId ?: 0;
    }
}