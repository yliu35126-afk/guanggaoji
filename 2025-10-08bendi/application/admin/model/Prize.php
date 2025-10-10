<?php

namespace app\admin\model;

use think\Model;


class Prize extends Model
{

    

    

    // 表名
    protected $name = 'prize';
    
    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    // 追加属性
    protected $append = [
        'status_text',
        'supplier_user_text',
        'merchant_user_text',
        'original_price_text',
        'activity_price_text'
    ];
    

    
    public function getStatusList()
    {
        return ['0' => __('Status 0'), '1' => __('Status 1')];
    }


    public function getStatusTextAttr($value, $data)
    {
        $value = $value ?: ($data['status'] ?? '');
        $list = $this->getStatusList();
        return $list[$value] ?? '';
    }
    
    // 原价格式化显示
    public function getOriginalPriceTextAttr($value, $data)
    {
        $price = $data['original_price'] ?? 0;
        return '¥' . number_format($price, 2);
    }
    
    // 活动价格式化显示
    public function getActivityPriceTextAttr($value, $data)
    {
        $price = $data['activity_price'] ?? 0;
        return '¥' . number_format($price, 2);
    }
    
    // 奖品供应商关联
    public function supplierUser()
    {
        return $this->belongsTo('app\admin\model\Admin', 'supplier_user_id', 'id')->setEagerlyType(0);
    }
    
    // 奖品供应商显示文本
    public function getSupplierUserTextAttr($value, $data)
    {
        if (empty($data['supplier_user_id'])) {
            return '-';
        }
        
        $user = $this->supplierUser;
        if ($user) {
            return $user['nickname'] ?: $user['username'];
        }
        
        return '-';
    }
    
    // 实体商家关联
    public function merchantUser()
    {
        return $this->belongsTo('app\admin\model\Admin', 'merchant_user_id', 'id')->setEagerlyType(0);
    }
    
    // 实体商家显示文本
    public function getMerchantUserTextAttr($value, $data)
    {
        if (empty($data['merchant_user_id'])) {
            return '-';
        }
        
        $user = $this->merchantUser;
        if ($user) {
            return $user['nickname'] ?: $user['username'];
        }
        
        return '-';
    }
    
    // 订单关联 - 用于统计商家使用情况
    public function orders()
    {
        return $this->hasMany('app\admin\model\Order', 'prize_id', 'id');
    }
    
    // 获取使用该奖品的商家列表
    public function getUsedByMerchants()
    {
        // 通过订单表关联设备表，获取使用该奖品的商家
        $orders = $this->orders()
            ->with(['device' => function($query) {
                $query->field('id,device_id,shiti_shangjia_id');
            }])
            ->field('device_id')
            ->group('device_id')
            ->select();
            
        $merchantIds = [];
        foreach ($orders as $order) {
            if ($order->device && $order->device->shiti_shangjia_id) {
                $merchantIds[] = $order->device->shiti_shangjia_id;
            }
        }
        
        if (empty($merchantIds)) {
            return [];
        }
        
        // 获取商家信息
        return \app\admin\model\Admin::where('id', 'in', array_unique($merchantIds))
            ->field('id,username,nickname')
            ->select();
    }
    
    // 检查价格范围是否合理
    public function validatePriceRange()
    {
        if ($this->activity_price > $this->original_price) {
            return false;
        }
        return true;
    }
    
    // 模型事件 - 保存前自动分配价格池
    protected static function init()
    {
        // 新增时自动分配价格池
        self::beforeInsert(function ($model) {
            if (isset($model->activity_price)) {
                $poolId = \app\common\service\PricePoolService::assignPricePool($model->activity_price);
                $poolId = $poolId ?: 0; // 未命中或异常兜底为 0，避免 NULL
                $model->price_pool = $poolId;
                // 同步写入统一口径字段
                $model->profit_config_id = $poolId;
            }
        });
        
        // 更新时自动分配价格池
        self::beforeUpdate(function ($model) {
            if (isset($model->activity_price)) {
                $poolId = \app\common\service\PricePoolService::assignPricePool($model->activity_price);
                $poolId = $poolId ?: 0; // 未命中或异常兜底为 0
                $model->price_pool = $poolId;
                $model->profit_config_id = $poolId;
            }
        });
    }
}
