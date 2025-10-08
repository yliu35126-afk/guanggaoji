<?php

namespace app\admin\model;

use think\Model;

class Profitconfig extends Model
{

    // 表名
    protected $name = 'profit_config';
    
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
        $list = ['0' => '禁用', '1' => '启用'];
        return isset($list[$value]) ? $list[$value] : '';
    }

    /**
     * 获取配置数据（解析JSON）
     */
    public function getConfigDataArray()
    {
        return json_decode($this->config_data, true) ?: [];
    }

    /**
     * 根据配置ID和角色组ID获取分润金额
     */
    public static function getAmountByConfigAndRole($configId, $roleId)
    {
        $config = self::find($configId);
        if (!$config) return 0;
        
        $configData = json_decode($config->config_data, true);
        if (!$configData) return 0;
        
        foreach ($configData as $item) {
            if ($item['role_id'] == $roleId) {
                return floatval($item['amount']);
            }
        }
        
        return 0;
    }

}
