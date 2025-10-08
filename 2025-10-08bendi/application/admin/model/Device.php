<?php

namespace app\admin\model;

use think\Model;


class Device extends Model
{

    

    

    // 表名
    protected $name = 'device';
    
    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    // 追加属性
    protected $append = [
        'sheng_daili_text',
        'shi_daili_text', 
        'quxian_daili_text',
        'shebei_goumaizhe_text',
        'shebei_pushezhe_text',
        'shiti_shangjia_text',
        'jiangpin_gongyingshang_text',
        'jiangpin_gongyingshang_ids_array'
    ];
    
    // 省代理关联
    public function shengDaili()
    {
        return $this->belongsTo('app\admin\model\Admin', 'sheng_daili_id', 'id')->setEagerlyType(0);
    }
    
    // 市代理关联
    public function shiDaili()
    {
        return $this->belongsTo('app\admin\model\Admin', 'shi_daili_id', 'id')->setEagerlyType(0);
    }
    
    // 区县代理关联
    public function quxianDaili()
    {
        return $this->belongsTo('app\admin\model\Admin', 'quxian_daili_id', 'id')->setEagerlyType(0);
    }
    
    // 设备购买者关联
    public function shebeiGoumaizhe()
    {
        return $this->belongsTo('app\admin\model\Admin', 'shebei_goumaizhe_id', 'id')->setEagerlyType(0);
    }
    
    // 设备铺设者关联
    public function shebeiPushezhe()
    {
        return $this->belongsTo('app\admin\model\Admin', 'shebei_pushezhe_id', 'id')->setEagerlyType(0);
    }
    
    // 实体商家关联
    public function shitiShangjia()
    {
        return $this->belongsTo('app\admin\model\Admin', 'shiti_shangjia_id', 'id')->setEagerlyType(0);
    }
    
    // 奖品供应商关联
    public function jiangpinGongyingshang()
    {
        return $this->belongsTo('app\admin\model\Admin', 'jiangpin_gongyingshang_id', 'id')->setEagerlyType(0);
    }
    
    // 省代理显示文本
    public function getShengDailiTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['sheng_daili_id']) ? $data['sheng_daili_id'] : '');
        $valueArr = explode(',', $value);
        $result = [];
        foreach ($valueArr as $v) {
            if ($v) {
                $admin = \app\admin\model\Admin::get($v);
                if ($admin) {
                    $result[] = $admin->nickname ?: $admin->username;
                }
            }
        }
        return implode(',', $result);
    }
    
    // 市代理显示文本
    public function getShiDailiTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['shi_daili_id']) ? $data['shi_daili_id'] : '');
        $valueArr = explode(',', $value);
        $result = [];
        foreach ($valueArr as $v) {
            if ($v) {
                $admin = \app\admin\model\Admin::get($v);
                if ($admin) {
                    $result[] = $admin->nickname ?: $admin->username;
                }
            }
        }
        return implode(',', $result);
    }
    
    // 区县代理显示文本
    public function getQuxianDailiTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['quxian_daili_id']) ? $data['quxian_daili_id'] : '');
        $valueArr = explode(',', $value);
        $result = [];
        foreach ($valueArr as $v) {
            if ($v) {
                $admin = \app\admin\model\Admin::get($v);
                if ($admin) {
                    $result[] = $admin->nickname ?: $admin->username;
                }
            }
        }
        return implode(',', $result);
    }
    
    // 设备购买者显示文本
    public function getShebeiGoumaizheTExtAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['shebei_goumaizhe_id']) ? $data['shebei_goumaizhe_id'] : '');
        $valueArr = explode(',', $value);
        $result = [];
        foreach ($valueArr as $v) {
            if ($v) {
                $admin = \app\admin\model\Admin::get($v);
                if ($admin) {
                    $result[] = $admin->nickname ?: $admin->username;
                }
            }
        }
        return implode(',', $result);
    }
    
    // 设备铺设者显示文本
    public function getShebeiPushezheTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['shebei_pushezhe_id']) ? $data['shebei_pushezhe_id'] : '');
        $valueArr = explode(',', $value);
        $result = [];
        foreach ($valueArr as $v) {
            if ($v) {
                $admin = \app\admin\model\Admin::get($v);
                if ($admin) {
                    $result[] = $admin->nickname ?: $admin->username;
                }
            }
        }
        return implode(',', $result);
    }
    
    // 实体商家显示文本
    public function getShitiShangjiaTextAttr($value, $data)
    {
        $value = $value ? $value : (isset($data['shiti_shangjia_id']) ? $data['shiti_shangjia_id'] : '');
        $valueArr = explode(',', $value);
        $result = [];
        foreach ($valueArr as $v) {
            if ($v) {
                $admin = \app\admin\model\Admin::get($v);
                if ($admin) {
                    $result[] = $admin->nickname ?: $admin->username;
                }
            }
        }
        return implode(',', $result);
    }
    
    // 奖品供应商显示文本
    public function getJiangpinGongyingshangTextAttr($value, $data)
    {
        $ids = isset($data['jiangpin_gongyingshang_ids']) ? $data['jiangpin_gongyingshang_ids'] : '';
        if (empty($ids)) {
            return '-';
        }
        
        // 如果是JSON格式，解析它
        if (is_string($ids) && strpos($ids, '[') === 0) {
            $decoded = json_decode($ids, true);
            $valueArr = is_array($decoded) ? $decoded : [];
        } else {
            // 如果是逗号分隔的字符串
            $valueArr = array_filter(explode(',', $ids));
        }
        
        $result = [];
        foreach ($valueArr as $v) {
            if ($v) {
                $admin = \app\admin\model\Admin::get($v);
                if ($admin) {
                    $result[] = $admin->nickname ?: $admin->username;
                }
            }
        }
        return empty($result) ? '-' : implode(',', $result);
    }
    
    // 获取多个奖品供应商ID数组
    public function getJiangpinGongyingshangIdsArrayAttr($value, $data)
    {
        $ids = isset($data['jiangpin_gongyingshang_ids']) ? $data['jiangpin_gongyingshang_ids'] : '';
        if (empty($ids)) {
            return [];
        }
        
        // 如果是JSON格式，解析它
        if (is_string($ids) && (strpos($ids, '[') === 0 || strpos($ids, ',') !== false)) {
            if (strpos($ids, '[') === 0) {
                $decoded = json_decode($ids, true);
                return is_array($decoded) ? $decoded : [];
            } else {
                return array_filter(explode(',', $ids));
            }
        }
        
        return [];
    }
    
    // 设置多个奖品供应商ID
    public function setJiangpinGongyingshangIdsAttr($value)
    {
        if (is_array($value)) {
            return json_encode(array_values(array_filter($value)));
        }
        return $value;
    }
    

    







}
