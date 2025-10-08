<?php

namespace app\admin\validate;

use think\Validate;

class Prize extends Validate
{
    protected $rule = [
        'prize_name'         => 'require',
        'original_price'     => 'float|egt:0',
        'activity_price'     => 'float|egt:0',
        'stock_quantity'     => 'integer|egt:0',
        'stock_probability'  => 'float|between:0.01,999.99',
        'random_probability' => 'float|between:0.01,999.99',
    ];

    protected $message = [
        'prize_name.require'          => '奖品名称不能为空',
        'original_price.float'        => '原价必须是数字',
        'original_price.egt'          => '原价不能为负数',
        'activity_price.float'        => '活动价必须是数字',
        'activity_price.egt'          => '活动价不能为负数',
        'stock_quantity.integer'      => '库存量必须是整数',
        'stock_quantity.egt'          => '库存量不能为负数',
        'stock_probability.float'     => '库存概率值必须是数字',
        'stock_probability.between'   => '库存概率值必须在0.01-999.99之间',
        'random_probability.float'    => '随机概率必须是数字',
        'random_probability.between'  => '随机概率必须在0.01-999.99之间',
    ];
}
