<?php

namespace app\admin\model;

use think\Model;

/**
 * 商家奖品模型
 */
class Merchantprize extends Model
{
    // 表名
    protected $name = 'merchantprize';
    
    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    // 追加属性
    protected $append = [
        'status_text'
    ];
    
    // 状态列表
    public function getStatusList()
    {
        return ['0' => __('Hidden'), '1' => __('Normal')];
    }

    public function getStatusTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['status']) ? $data['status'] : '');
        $list = $this->getStatusList();
        return isset($list[$value]) ? $list[$value] : '';
    }

    // 商家关联
    public function merchantUser()
    {
        return $this->belongsTo('app\admin\model\Admin', 'merchant_user_id', 'id')->setEagerlyType(0);
    }
    
    // 商家显示文本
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
}