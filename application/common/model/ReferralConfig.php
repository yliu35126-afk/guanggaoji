<?php

namespace app\common\model;

use think\Model;

/**
 * 推荐配置模型
 */
class ReferralConfig extends Model
{
    // 表名
    protected $name = 'referral_config';
    
    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    
    // 追加属性
    protected $append = [
        'is_active_text'
    ];
    
    /**
     * 激活状态文本获取器
     */
    public function getIsActiveTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['is_active']) ? $data['is_active'] : '');
        $list = ['0' => __('Inactive'), '1' => __('Active')];
        return isset($list[$value]) ? $list[$value] : '';
    }
}