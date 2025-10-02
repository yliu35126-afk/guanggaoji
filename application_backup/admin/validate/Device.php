<?php

namespace app\admin\validate;

use think\Validate;

class Device extends Validate
{
    /**
     * 验证规则
     */
    protected $rule = [
        'probability_type' => 'integer|in:0,1',
    ];
    /**
     * 提示消息
     */
    protected $message = [
        'probability_type.integer' => '概率类型必须是整数',
        'probability_type.in'      => '概率类型只能是0(随机概率)或1(库存概率)',
    ];
    /**
     * 验证场景
     */
    protected $scene = [
        'add'  => [],
        'edit' => [],
    ];
    
}
