<?php

namespace app\common\service;

/**
 * 分润配置服务（兼容层）
 * 说明：控制器等历史代码中存在对 ProfitConfigService::assignByPrice 的调用。
 * 为避免 500 错误（类不存在），此处提供兼容实现并委托到 PricePoolService。
 */
class ProfitConfigService
{
    /**
     * 按活动价分配分润配置（价格池）ID
     * 统一委托到 PricePoolService::assignPricePool
     *
     * @param float|int|string $activityPrice 活动价格
     * @return int 返回 profit_config 表的配置 ID；未命中则返回 0
     */
    public static function assignByPrice($activityPrice)
    {
        return \app\common\service\PricePoolService::assignPricePool($activityPrice);
    }
}