<?php

namespace app\common\model;

use think\Model;

/**
 * 推荐奖励模型
 */
class ReferralReward extends Model
{
    // 表名
    protected $name = 'referral_reward';
    
    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    
    // 追加属性
    protected $append = [
        'status_text'
    ];
    
    /**
     * 状态文本获取器
     */
    public function getStatusTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['status']) ? $data['status'] : '');
        $list = ['0' => __('Pending'), '1' => __('Paid')];
        return isset($list[$value]) ? $list[$value] : '';
    }

    /**
     * 关联推荐人（管理员）
     */
    public function referrer()
    {
        return $this->belongsTo('Admin', 'referrer_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }

    /**
     * 关联被推荐人（管理员）
     */
    public function referee()
    {
        return $this->belongsTo('Admin', 'referee_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }

    /**
     * 关联订单
     */
    public function order()
    {
        return $this->belongsTo('Order', 'order_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }

    /**
     * 关联分润记录
     */
    public function profitRecord()
    {
        return $this->belongsTo('Profitrecord', 'profit_record_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }
}