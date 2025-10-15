<?php

namespace app\admin\model;

use think\Model;


class Order extends Model
{

    

    

    // 表名
    protected $name = 'order';
    
    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    // 追加属性
    protected $append = [
        'order_status_text',
        'pay_status_text',
        'verification_status_text',
        'verification_qrcode_display'
    ];

    /**
     * 设置器：将表单传入的支付时间统一转换为时间戳（int）
     * - 支持直接传秒级时间戳
     * - 支持传入格式化日期字符串，例如：YYYY-MM-DD HH:mm:ss
     * - 为空字符串或 null 时返回 null，避免写入非法值
     */
    public function setPaidTimeAttr($value)
    {
        if ($value === '' || $value === null) {
            return null;
        }
        if (is_numeric($value)) {
            return intval($value);
        }
        $val = trim((string)$value);
        if ($val === '') {
            return null;
        }
        $ts = @strtotime($val);
        return $ts ? intval($ts) : null;
    }
    

    
    public function getOrderStatusList()
    {
        return [
            '0' => __('Order_status 0'), 
            '1' => __('Order_status 1'), 
            '2' => __('Order_status 2'), 
            '3' => __('Order_status 3'),
            '4' => __('Order_status 4')
        ];
    }

    public function getPayStatusList()
    {
        return [
            'pending' => __('Pay_status pending'), 
            'paid' => __('Pay_status paid'), 
            'cancelled' => __('Pay_status cancelled'), 
            'refunded' => __('Pay_status refunded')
        ];
    }

    public function getVerificationStatusList()
    {
        return [
            '0' => __('Verification_status 0'), 
            '1' => __('Verification_status 1')
        ];
    }

    public function getOrderStatusTextAttr($value, $data)
    {
        $value = $value ?: ($data['order_status'] ?? '');
        $list = $this->getOrderStatusList();
        return $list[$value] ?? '';
    }

    public function getPayStatusTextAttr($value, $data)
    {
        $value = $value ?: ($data['pay_status'] ?? '');
        $list = $this->getPayStatusList();
        return $list[$value] ?? '';
    }

    public function getVerificationStatusTextAttr($value, $data)
    {
        $value = $value ?: ($data['verification_status'] ?? '');
        $list = $this->getVerificationStatusList();
        return $list[$value] ?? '';
    }

    /**
     * 获取核销码二维码显示内容
     */
    public function getVerificationQrcodeDisplayAttr($value, $data)
    {
        $qrcodeUrl = $data['verification_qrcode'] ?? '';
        $verificationCode = $data['verification_code'] ?? '';
        
        if (empty($qrcodeUrl) || empty($verificationCode)) {
            return $verificationCode ?: '未生成';
        }
        
        // 返回HTML格式的二维码图片和文本
        return '<div style="text-align: center;">' .
               '<img src="' . $qrcodeUrl . '" style="width: 80px; height: 80px; margin-bottom: 5px;" />' .
               '<br><small>' . $verificationCode . '</small>' .
               '</div>';
    }

    /**
     * 生成核销码
     * @return string
     */
    public static function generateVerificationCode()
    {
        return strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));
    }

    // 奖品关联
    public function prize()
    {
        return $this->belongsTo('Prize', 'prize_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }
    
    // 设备关联
    public function device()
    {
        return $this->belongsTo('Device', 'device_id', 'device_id', [], 'LEFT')->setEagerlyType(0);
    }
}
