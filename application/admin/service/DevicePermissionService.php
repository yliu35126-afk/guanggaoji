<?php

namespace app\admin\service;

use think\Db;

/**
 * 设备权限服务
 * 控制设备编辑页面的省市区数据展示权限
 */
class DevicePermissionService
{
    /**
     * 根据用户权限获取可管理的区域列表
     * @param int $userId 用户ID
     * @return array 可管理的区域ID数组
     */
    public function getUserManageableAreaIds($userId)
    {
        // 检查是否为超级管理员
        if ($this->isSuperAdmin($userId)) {
            // 超级管理员可以管理所有区域
            return $this->getAllAreaIds();
        }
        
        // 检查用户是否为代理
        $userAgent = $this->getUserAgent($userId);
        if (!$userAgent) {
            // 非代理用户，返回空数组（无权限）
            return [];
        }
        
        // 根据代理级别返回可管理的区域
        return $this->getAgentManageableAreaIds($userAgent);
    }
    
    /**
     * 获取用户可选择的省份列表
     * @param int $userId 用户ID
     * @return array 省份列表
     */
    public function getUserProvinceList($userId)
    {
        $manageableAreaIds = $this->getUserManageableAreaIds($userId);
        
        if (empty($manageableAreaIds)) {
            return [];
        }
        
        // 获取可管理区域中的省份
        $provinces = Db::name('area')
            ->where('level', 1)
            ->where('id', 'in', $manageableAreaIds)
            ->field('id as code, name')
            ->order('id asc')
            ->select();
        
        $result = [];
        foreach ($provinces as $province) {
            $result[$province['code']] = $province['name'];
        }
        
        return $result;
    }
    
    /**
     * 获取用户可选择的城市列表
     * @param int $userId 用户ID
     * @param string $provinceCode 省份代码
     * @return array 城市列表
     */
    public function getUserCityList($userId, $provinceCode)
    {
        $manageableAreaIds = $this->getUserManageableAreaIds($userId);
        
        if (empty($manageableAreaIds) || !$provinceCode) {
            return [];
        }
        
        // 获取指定省份下的可管理城市
        $cities = Db::name('area')
            ->where('level', 2)
            ->where('pid', $provinceCode)
            ->where('id', 'in', $manageableAreaIds)
            ->field('id as code, name')
            ->order('id asc')
            ->select();
        
        $result = [];
        foreach ($cities as $city) {
            $result[$city['code']] = $city['name'];
        }
        
        return $result;
    }
    
    /**
     * 获取用户可选择的区县列表
     * @param int $userId 用户ID
     * @param string $cityCode 城市代码
     * @return array 区县列表
     */
    public function getUserDistrictList($userId, $cityCode)
    {
        $manageableAreaIds = $this->getUserManageableAreaIds($userId);
        
        if (empty($manageableAreaIds) || !$cityCode) {
            return [];
        }
        
        // 获取指定城市下的可管理区县
        $districts = Db::name('area')
            ->where('level', 3)
            ->where('pid', $cityCode)
            ->where('id', 'in', $manageableAreaIds)
            ->field('id as code, name')
            ->order('id asc')
            ->select();
        
        $result = [];
        foreach ($districts as $district) {
            $result[$district['code']] = $district['name'];
        }
        
        return $result;
    }
    
    /**
     * 检查是否为超级管理员
     * @param int $userId 用户ID
     * @return bool
     */
    private function isSuperAdmin($userId)
    {
        // 检查用户是否为超级管理员
        $admin = Db::name('admin')->where('id', $userId)->find();
        return $admin && $admin['username'] === 'admin';
    }
    
    /**
     * 获取用户关联的代理信息
     * @param int $userId 用户ID
     * @return array|null 代理信息
     */
    private function getUserAgent($userId)
    {
        // 测试模式：根据用户ID范围判断代理类型
        if ($userId >= 999 && $userId <= 1010) {
            // 模拟代理用户ID范围
            $agentId = $userId - 999;
            $agent = Db::name('agent')->where('id', $agentId + 1)->find();
            return $agent;
        }
        
        // 实际项目中的用户-代理关联逻辑
        $admin = Db::name('admin')->where('id', $userId)->find();
        if (!$admin) {
            return null;
        }
        
        // 通过用户名或昵称匹配代理
        $agent = Db::name('agent')
            ->where('agent_name', 'like', '%' . $admin['nickname'] . '%')
            ->find();
        
        return $agent;
    }
    
    /**
     * 获取所有区域ID
     * @return array
     */
    private function getAllAreaIds()
    {
        $areas = Db::name('area')->column('id');
        return $areas ?: [];
    }
    
    /**
     * 获取代理可管理的区域ID列表
     * @param array $agent 代理信息
     * @return array
     */
    private function getAgentManageableAreaIds($agent)
    {
        if (!$agent || !$agent['area_id']) {
            return [];
        }
        
        $areaIds = [$agent['area_id']];
        
        // 根据代理类型获取下级区域
        switch ($agent['agent_type']) {
            case 'province':
                // 省代理可以管理该省及其下属所有市、区
                $cities = Db::name('area')
                    ->where('level', 2)
                    ->where('pid', $agent['area_id'])
                    ->column('id');
                $areaIds = array_merge($areaIds, $cities);
                
                // 获取所有区县
                if (!empty($cities)) {
                    $districts = Db::name('area')
                        ->where('level', 3)
                        ->where('pid', 'in', $cities)
                        ->column('id');
                    $areaIds = array_merge($areaIds, $districts);
                }
                break;
                
            case 'city':
                // 市代理可以管理该市及其下属所有区县
                $districts = Db::name('area')
                    ->where('level', 3)
                    ->where('pid', $agent['area_id'])
                    ->column('id');
                $areaIds = array_merge($areaIds, $districts);
                break;
                
            case 'district':
                // 区代理只能管理该区
                break;
        }
        
        return array_unique($areaIds);
    }
}