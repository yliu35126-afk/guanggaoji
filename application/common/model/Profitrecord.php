<?php

namespace app\common\model;

use think\Model;

class Profitrecord extends Model
{
    // 表名
    protected $name = 'profit_record';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';

    // 关联分润用户
    public function profituser()
    {
        return $this->belongsTo('Admin', 'profit_user_id', 'id');
    }

    // 关联设备
    public function device()
    {
        return $this->belongsTo('Device', 'device_id', 'id');
    }
}
