<?php

namespace app\admin\model;

use think\Model;

class Settlementbatch extends Model
{
    // 表名
    protected $name = 'settlement_batch';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';

    // 结算状态列表
    public function getStatusList()
    {
        return [
            'pending' => '待结算',
            'settled' => '已结算',
            'failed'  => '失败'
        ];
    }
}