<?php

namespace app\admin\model;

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

    // 追加属性
    protected $append = [
        'status_text'
    ];

    // JSON字段
    protected $json = ['prize_info'];

    public function getStatusList()
    {
        return [
            'pending' => __('待审核'),
            'approved' => __('已通过'),
            'rejected' => __('已拒绝'),
            'paid' => __('已支付'),
            // 兼容旧数据
            '1' => __('已分润'),
            '0' => __('失败')
        ];
    }

    /**
     * 角色列表
     */
    public function getRoleList()
    {
        return [
            'sheng_daili' => '省代理',
            'shi_daili' => '市代理', 
            'quxian_daili' => '区县代理',
            'shebei_goumaizhe' => '设备购买者',
            'shebei_pushezhe' => '设备铺设者',
            'shiti_shangjia' => '实体商家',
            'jiangpin_gongyingshang' => '奖品供应商'
        ];
    }

    public function getStatusTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['status']) ? $data['status'] : '');
        $list = $this->getStatusList();
        return isset($list[$value]) ? $list[$value] : '';
    }

    /**
     * 获取审核状态列表
     */
    public function getAuditStatusList()
    {
        return [
            'pending' => __('待审核'),
            'approved' => __('已通过'),
            'rejected' => __('已拒绝'),
            'paid' => __('已支付')
        ];
    }

    /**
     * 检查是否可以审核
     */
    public function canAudit()
    {
        return $this->status === 'pending';
    }

    /**
     * 检查是否可以支付
     */
    public function canPay()
    {
        return $this->status === 'approved';
    }

    /**
     * 分润角色文本获取器
     */
    public function getProfitRoleTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['profit_role']) ? $data['profit_role'] : '');
        $list = $this->getRoleList();
        return isset($list[$value]) ? $list[$value] : $value;
    }

    /**
     * 关联设备
     */
    public function device()
    {
        return $this->belongsTo('Device', 'device_id', 'device_id');
    }

    /**
     * 关联分润用户
     */
    public function profituser()
    {
        return $this->belongsTo('Admin', 'profit_user_id');
    }

}
