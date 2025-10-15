<?php

namespace app\admin\model;

use think\Model;

class Settlementitem extends Model
{
    // 表名
    protected $name = 'settlement_batch_item';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
}