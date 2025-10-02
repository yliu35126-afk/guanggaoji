<?php

namespace app\admin\validate;

use think\Validate;

class Agent extends Validate
{
    /**
     * 验证规则
     */
    protected $rule = [
        'agent_name'         => 'require|length:2,50',
        'agent_type'         => 'require|in:province,city,district',
        'contact_person'     => 'length:2,20',
        'contact_phone'      => 'mobile',
        'contact_email'      => 'email',
        // 分润比例已统一由全局分润配置管理，不再在代理处校验
        'level'              => 'integer|between:1,10',
        'status'             => 'in:normal,disabled',
        'province_code'      => 'requireIf:agent_type,province|integer',
        'city_code'          => 'requireIf:agent_type,city|integer',
        'district_code'      => 'requireIf:agent_type,district|integer',
    ];

    /**
     * 提示消息
     */
    protected $message = [
        'agent_name.require'        => '代理名称不能为空',
        'agent_name.length'         => '代理名称长度必须在2-50个字符之间',
        'agent_type.require'        => '代理类型不能为空',
        'agent_type.in'             => '代理类型必须是省级、市级或区县级',
        'contact_person.length'     => '联系人姓名长度必须在2-20个字符之间',
        'contact_phone.mobile'      => '联系电话格式不正确',
        'contact_email.email'       => '联系邮箱格式不正确',
        // 分润比例相关提示移除
        'level.integer'             => '级别必须是整数',
        'level.between'             => '级别必须在1-10之间',
        'status.in'                 => '状态值不正确',
        'province_code.requireIf'   => '省级代理必须选择省份',
        'city_code.requireIf'       => '市级代理必须选择城市',
        'district_code.requireIf'   => '区县代理必须选择区县',
    ];

    /**
     * 验证场景
     */
    protected $scene = [
        'add'  => ['agent_name', 'agent_type', 'contact_person', 'contact_phone', 'contact_email', 'level', 'status', 'province_code', 'city_code', 'district_code'],
        'edit' => ['agent_name', 'agent_type', 'contact_person', 'contact_phone', 'contact_email', 'level', 'status', 'province_code', 'city_code', 'district_code'],
    ];
}