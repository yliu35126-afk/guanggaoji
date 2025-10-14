<?php

namespace app\admin\service;

use think\Db;
use think\Log;

/**
 * 代理地区关联服务
 * 负责根据地区信息自动匹配对应的代理，实现代理管理与设备管理的分离
 */
class AgentRegionService
{
    /**
     * 根据设备地区信息获取对应的代理用户
     * 
     * @param string $deviceId 设备ID
     * @return array 返回各级代理的用户ID映射
     */
    public static function getAgentsByDeviceRegion($deviceId)
    {
        try {
            // 根据设备ID获取设备信息
            $device = Db::name('device')->where('device_id', $deviceId)->find();
            if (!$device) {
                return [];
            }

            // 直接返回设备中已配置的代理ID
            $agents = [];
            if ($device['sheng_daili_id']) {
                $agents['sheng_daili'] = $device['sheng_daili_id'];
            }
            if ($device['shi_daili_id']) {
                $agents['shi_daili'] = $device['shi_daili_id'];
            }
            if ($device['quxian_daili_id']) {
                $agents['quxian_daili'] = $device['quxian_daili_id'];
            }

            return $agents;
            
        } catch (\Exception $e) {
            Log::error("获取设备代理失败: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 根据地区代码获取对应的代理用户
     * 
     * @param string $provinceCode 省份代码
     * @param string $cityCode 城市代码
     * @param string $districtCode 区县代码
     * @return array 返回各级代理的用户ID映射
     */
    public static function getAgentsByRegionCodes($provinceCode, $cityCode, $districtCode)
    {
        $agents = [];
        
        try {
            // 1. 查找区县代理
            if (!empty($districtCode)) {
                $districtAgent = self::findAgentByRegion($districtCode, 'district');
                if ($districtAgent) {
                    $agents['quxian_daili'] = $districtAgent['admin_id'];
                }
            }
            
            // 2. 查找市代理
            if (!empty($cityCode)) {
                $cityAgent = self::findAgentByRegion($cityCode, 'city');
                if ($cityAgent) {
                    $agents['shi_daili'] = $cityAgent['admin_id'];
                }
            }
            
            // 3. 查找省代理
            if (!empty($provinceCode)) {
                $provinceAgent = self::findAgentByRegion($provinceCode, 'province');
                if ($provinceAgent) {
                    $agents['sheng_daili'] = $provinceAgent['admin_id'];
                }
            }
            
            Log::info("地区代理匹配结果", [
                'province_code' => $provinceCode,
                'city_code' => $cityCode,
                'district_code' => $districtCode,
                'agents' => $agents
            ]);
            
            return $agents;
            
        } catch (\Exception $e) {
            Log::error("根据地区代码获取代理失败: " . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 根据地区代码和代理类型查找代理
     * 
     * @param string $regionCode 地区代码
     * @param string $agentType 代理类型 (province/city/district)
     * @return array|null 代理信息
     */
    private static function findAgentByRegion($regionCode, $agentType)
    {
        try {
            // 允许传入的是 fa_area.id（推荐）或历史上的自定义 code
            // 1) 优先按 area_id 匹配，确保与地区表一致
            $baseWhere = ['status' => 'normal', 'agent_type' => $agentType];
            $agent = Db::name('agent')
                ->where($baseWhere)
                ->where('area_id', (string)$regionCode)
                ->where('admin_id', '>', 0)
                ->field('id, agent_name, admin_id')
                ->find();

            if ($agent) {
                return $agent;
            }

            // 2) 回退：按 province_code/city_code/district_code 旧字段匹配
            $where = $baseWhere;
            switch ($agentType) {
                case 'province':
                    $where['province_code'] = (string)$regionCode;
                    break;
                case 'city':
                    $where['city_code'] = (string)$regionCode;
                    break;
                case 'district':
                    $where['district_code'] = (string)$regionCode;
                    break;
                default:
                    return null;
            }

            $agent = Db::name('agent')
                ->where($where)
                ->where('admin_id', '>', 0)
                ->field('id, agent_name, admin_id')
                ->find();

            return $agent ?: null;
        } catch (\Exception $e) {
            Log::error("查找地区代理失败: " . $e->getMessage());
            return null;
        }
    }
    
    /**
     * 获取设备的其他角色用户（非代理角色）
     * 保持与原有设备绑定逻辑兼容
     * 
     * @param string $deviceId 设备ID
     * @return array 其他角色用户映射
     */
    public static function getOtherRolesByDevice($deviceId)
    {
        // 获取设备信息
        $device = Db::name('device')->where('device_id', $deviceId)->find();
        if (!$device) {
            return [];
        }

        $roles = [];

        // 设备购买者
        if ($device['shebei_goumaizhe_id']) {
            $roles[] = [
                'roleType' => 'shebei_goumaizhe',
                'userId' => $device['shebei_goumaizhe_id']
            ];
        }

        // 设备铺设者
        if ($device['shebei_pushezhe_id']) {
            $roles[] = [
                'roleType' => 'shebei_pushezhe',
                'userId' => $device['shebei_pushezhe_id']
            ];
        }

        // 实体商家
        if ($device['shiti_shangjia_id']) {
            $roles[] = [
                'roleType' => 'shiti_shangjia',
                'userId' => $device['shiti_shangjia_id']
            ];
        }

        // 奖品供应商
        if ($device['jiangpin_gongyingshang_ids']) {
            $supplierIds = json_decode($device['jiangpin_gongyingshang_ids'], true);
            if (is_array($supplierIds)) {
                foreach ($supplierIds as $supplierId) {
                    if ($supplierId) {
                        $roles[] = [
                            'roleType' => 'jiangpin_gongyingshang',
                            'userId' => $supplierId
                        ];
                    }
                }
            }
        }

        return $roles;
    }
    
    /**
     * 获取设备的完整角色用户映射（代理+其他角色）
     * 用于替代原有的getDeviceRoleUsers方法
     * 
     * @param string $deviceId 设备ID
     * @return array 完整的角色用户映射
     */
    public static function getAllRolesByDevice($deviceId)
    {
        // 获取设备信息
        $device = Db::name('device')->where('device_id', $deviceId)->find();
        if (!$device) {
            return [];
        }

        // 返回键值映射：roleKey => adminId
        $roles = [];

        // 获取代理角色（直接是键值映射）
        $agents = self::getAgentsByDeviceRegion($deviceId);
        foreach ($agents as $roleType => $agentId) {
            if (!empty($agentId)) {
                $roles[$roleType] = $agentId;
            }
        }

        // 获取其他角色（转换为键值映射）
        $otherRoles = self::getOtherRolesByDevice($deviceId);
        if (is_array($otherRoles)) {
            foreach ($otherRoles as $item) {
                if (isset($item['roleType']) && isset($item['userId']) && !empty($item['userId'])) {
                    $roles[$item['roleType']] = $item['userId'];
                }
            }
        }

        return $roles;
    }
    
    /**
     * 验证地区代理配置的完整性
     * 
     * @param string $provinceCode 省份代码
     * @param string $cityCode 城市代码  
     * @param string $districtCode 区县代码
     * @return array 验证结果
     */
    public static function validateRegionAgents($provinceCode = null, $cityCode = null, $districtCode = null)
    {
        $result = [
            'valid' => true,
            'missing' => [],
            'agents' => []
        ];
        
        try {
            // 检查省代理
            if (!empty($provinceCode)) {
                $provinceAgent = self::findAgentByRegion($provinceCode, 'province');
                if ($provinceAgent) {
                    $result['agents']['province'] = $provinceAgent;
                } else {
                    $result['valid'] = false;
                    $result['missing'][] = '省代理';
                }
            }
            
            // 检查市代理
            if (!empty($cityCode)) {
                $cityAgent = self::findAgentByRegion($cityCode, 'city');
                if ($cityAgent) {
                    $result['agents']['city'] = $cityAgent;
                } else {
                    $result['valid'] = false;
                    $result['missing'][] = '市代理';
                }
            }
            
            // 检查区县代理
            if (!empty($districtCode)) {
                $districtAgent = self::findAgentByRegion($districtCode, 'district');
                if ($districtAgent) {
                    $result['agents']['district'] = $districtAgent;
                } else {
                    $result['valid'] = false;
                    $result['missing'][] = '区县代理';
                }
            }
            
        } catch (\Exception $e) {
            Log::error("验证地区代理配置失败: " . $e->getMessage());
            $result['valid'] = false;
            $result['error'] = $e->getMessage();
        }
        
        return $result;
    }
}