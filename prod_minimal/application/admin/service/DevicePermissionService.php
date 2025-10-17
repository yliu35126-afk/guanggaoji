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
        if (!$userId) {
            return false;
        }

        // ① 优先复用 Auth 的识别逻辑，确保与前端显示一致
        try {
            $auth = new \app\admin\library\Auth();
            if ($auth->isLogin() && intval($auth->id) === intval($userId) && ($auth->hasFullAccess() || $auth->isSuperAdmin())) {
                return true;
            }
        } catch (\Throwable $e) { /* ignore */ }

        // ② 兼容：按管理员基础信息判断
        try {
            $admin = \think\Db::name('admin')->where('id', $userId)->find();
            if ($admin) {
                // 常规 FastAdmin 约定：用户名为 admin 或 ID 为 1 视为超级管理员
                if ((string)($admin['username'] ?? '') === 'admin' || (int)$admin['id'] === 1) {
                    return true;
                }
            }
        } catch (\Throwable $e) { /* ignore */ }

        // ③ 兼容：按分组与规则判定（包含 '*' 即视为通配权限）
        try {
            $groups = \think\Db::name('auth_group_access')
                ->where('uid', $userId)
                ->column('group_id');
            if (in_array(1, $groups, true)) {
                return true;
            }
            if (!empty($groups)) {
                $groupRows = \think\Db::name('auth_group')
                    ->where('id', 'in', $groups)
                    ->where('status', 'normal')
                    ->select();
                foreach ($groupRows as $g) {
                    if (isset($g['rules']) && mb_strpos((string)$g['rules'], '*') !== false) {
                        return true;
                    }
                    $name = (string)($g['name'] ?? '');
                    if ($name !== '' && (
                        mb_strpos($name, '超级管理员') !== false ||
                        stripos($name, 'super admin') !== false ||
                        mb_strpos($name, '管理员组') !== false ||
                        stripos($name, 'admin group') !== false ||
                        stripos($name, 'admin') !== false
                    )) {
                        return true;
                    }
                }
            }
        } catch (\Throwable $e) { /* ignore */ }

        return false;
    }
    
    /**
     * 获取用户关联的代理信息
     * @param int $userId 用户ID
     * @return array|null 代理信息
     */
    private function getUserAgent($userId)
    {
        // 优先：按 admin_id 精确绑定查询代理
        try {
            $agent = \think\Db::name('agent')
                ->where('admin_id', (int)$userId)
                ->where('status', 'normal')
                ->order('id desc')
                ->find();
            if ($agent) {
                return $agent;
            }
        } catch (\Throwable $e) { /* ignore */ }

        // 回退：如存在用户-代理关联表则按其查询
        try {
            $tables = \think\Db::query("SHOW TABLES LIKE 'fa_user_agent_relation'");
            if (!empty($tables)) {
                $relation = \think\Db::name('user_agent_relation')
                    ->where('admin_id', (int)$userId)
                    ->order('id desc')
                    ->find();
                if ($relation && isset($relation['agent_id'])) {
                    $agent = \think\Db::name('agent')->where('id', (int)$relation['agent_id'])->find();
                    if ($agent) {
                        return $agent;
                    }
                }
            }
        } catch (\Throwable $e) { /* ignore */ }

        // 最后回退：兼容历史逻辑（按昵称模糊匹配代理名称）
        try {
            $admin = \think\Db::name('admin')->where('id', (int)$userId)->find();
            if ($admin) {
                $agent = \think\Db::name('agent')
                    ->where('agent_name', 'like', '%' . ($admin['nickname'] ?? '') . '%')
                    ->find();
                if ($agent) {
                    return $agent;
                }
            }
        } catch (\Throwable $e) { /* ignore */ }

        return null;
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
        if (!$agent) {
            return [];
        }

        // 兼容：优先使用 area_id；若缺失，则使用旧字段 code
        $baseAreaId = null;
        $type = (string)($agent['agent_type'] ?? '');
        if (!empty($agent['area_id'])) {
            $baseAreaId = (string)$agent['area_id'];
        } else {
            switch ($type) {
                case 'province':
                    $baseAreaId = (string)($agent['province_code'] ?? '');
                    break;
                case 'city':
                    $baseAreaId = (string)($agent['city_code'] ?? '');
                    break;
                case 'district':
                    $baseAreaId = (string)($agent['district_code'] ?? '');
                    break;
            }
        }

        if (!$baseAreaId) {
            return [];
        }

        $areaIds = [$baseAreaId];

        try {
            switch ($type) {
                case 'province':
                    // 省代理：该省 + 其所有市、区
                    $cities = \think\Db::name('area')
                        ->where('level', 2)
                        ->where('pid', $baseAreaId)
                        ->column('id');
                    $areaIds = array_merge($areaIds, $cities);
                    if (!empty($cities)) {
                        $districts = \think\Db::name('area')
                            ->where('level', 3)
                            ->where('pid', 'in', $cities)
                            ->column('id');
                        $areaIds = array_merge($areaIds, $districts);
                    }
                    break;
                case 'city':
                    // 市代理：该市 + 其所有区
                    $districts = \think\Db::name('area')
                        ->where('level', 3)
                        ->where('pid', $baseAreaId)
                        ->column('id');
                    $areaIds = array_merge($areaIds, $districts);
                    break;
                case 'district':
                    // 区代理：仅该区
                    break;
            }
        } catch (\Throwable $e) { /* ignore */ }

        return array_values(array_unique($areaIds));
    }
}