<?php

namespace app\admin\model;

use think\Model;

class AppVersion extends Model
{
    // 表名（不含前缀），FastAdmin 默认前缀为 fa_
    protected $name = 'app_version';

    // 关闭自动时间戳（本表使用 release_time 字段）
    protected $autoWriteTimestamp = false;

    // 允许写入的字段白名单
    protected $field = [
        'id',
        'version_code',
        'version_name',
        'apk_url',
        'update_log',
        'force_update',
        'release_time',
        'sha256',
        'size',
    ];

    /**
     * 获取最新版本记录（按 version_code 降序）
     */
    public function latest()
    {
        return $this->order('version_code', 'desc')->find();
    }
}