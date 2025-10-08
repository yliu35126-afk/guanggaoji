<?php

namespace app\admin\model;

use think\Model;

class Agent extends Model
{
    // 表名
    protected $name = 'agent';
    
    // 自动验证
    protected $validate = 'Agent';
    
    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'int';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    // 追加属性
    protected $append = [
        'agent_type_text',
        'status_text'
    ];
    
    public function getAgentTypeList()
    {
        return [
            'province' => __('Province Agent'),
            'city' => __('City Agent'),
            'district' => __('District Agent')
        ];
    }

    public function getStatusList()
    {
        return [
            'normal' => __('Normal'),
            'disabled' => __('Disabled')
        ];
    }

    public function getAgentTypeTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['agent_type']) ? $data['agent_type'] : '');
        $list = $this->getAgentTypeList();
        return isset($list[$value]) ? $list[$value] : '';
    }

    public function getStatusTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['status']) ? $data['status'] : '');
        $list = $this->getStatusList();
        return isset($list[$value]) ? $list[$value] : '';
    }

    public function admin()
    {
        return $this->belongsTo('Admin', 'admin_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }
}