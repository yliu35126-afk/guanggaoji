<?php

namespace app\admin\model;

use think\Model;

class Walletaccount extends Model
{
    // 表名
    protected $name = 'wallet_account';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;
}