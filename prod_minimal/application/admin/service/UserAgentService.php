<?php

namespace app\admin\service;

use think\Db;
use think\Exception;

/**
 * 用户代理同步服务
 * 处理用户转换为代理的业务逻辑
 */
class UserAgentService
{
    /**
     * 将用户设置为代理
     * @param int $userId 用户ID
     * @param array $agentData 代理数据
     * @return array
     * @throws Exception
     */
    public static function setUserAsAgent($userId, $agentData = [])
    {
        // 开启事务
        Db::startTrans();
        
        try {
            // 1. 验证用户是否存在
            $user = Db::name('user')->where('id', $userId)->find();
            if (!$user) {
                throw new Exception('用户不存在');
            }
            
            // 2. 检查用户是否已经是代理
            $existingAgent = Db::name('agent')->where('user_id', $userId)->find();
            if ($existingAgent) {
                throw new Exception('该用户已经是代理');
            }
            
            // 3. 验证必要的代理数据
            $requiredFields = ['agent_type', 'province_code', 'province_name'];
            foreach ($requiredFields as $field) {
                if (empty($agentData[$field])) {
                    throw new Exception("缺少必要的代理信息: {$field}");
                }
            }
            
            // 4. 生成代理编号
            $agentCode = self::generateAgentCode($agentData['agent_type'], $agentData['province_code']);
            
            // 5. 准备代理数据
            $agentInfo = [
                'agent_code' => $agentCode,
                'agent_name' => isset($agentData['agent_name']) && $agentData['agent_name'] !== '' ? $agentData['agent_name'] : ($user['nickname'] . '代理'),
                'agent_type' => isset($agentData['agent_type']) ? $agentData['agent_type'] : 'district',
                'parent_id' => isset($agentData['parent_id']) ? (int)$agentData['parent_id'] : 0,
                'province_code' => isset($agentData['province_code']) ? $agentData['province_code'] : '',
                'province_name' => isset($agentData['province_name']) ? $agentData['province_name'] : '',
                'city_code' => isset($agentData['city_code']) ? $agentData['city_code'] : '',
                'city_name' => isset($agentData['city_name']) ? $agentData['city_name'] : '',
                'district_code' => isset($agentData['district_code']) ? $agentData['district_code'] : '',
                'district_name' => isset($agentData['district_name']) ? $agentData['district_name'] : '',
                'contact_person' => isset($agentData['contact_person']) && $agentData['contact_person'] !== '' ? $agentData['contact_person'] : $user['nickname'],
                'contact_phone' => isset($agentData['contact_phone']) && $agentData['contact_phone'] !== '' ? $agentData['contact_phone'] : $user['mobile'],
                'contact_email' => isset($agentData['contact_email']) && $agentData['contact_email'] !== '' ? $agentData['contact_email'] : $user['email'],
                // 分润比例改为由全局配置 profitconfig 管理，代理创建不再写入固定比例
                'level' => self::getAgentLevel(isset($agentData['agent_type']) ? $agentData['agent_type'] : ''),
                'status' => 'normal',
                'user_id' => $userId, // 关联用户ID
                'remark' => isset($agentData['remark']) && $agentData['remark'] !== '' ? $agentData['remark'] : '通过用户转换创建',
                'createtime' => time(),
                'updatetime' => time()
            ];
            
            // 6. 如果有area_id，添加到代理信息中
            if (!empty($agentData['area_id'])) {
                $agentInfo['area_id'] = $agentData['area_id'];
            }
            
            // 7. 插入代理记录
            $agentId = Db::name('agent')->insertGetId($agentInfo);
            
            if (!$agentId) {
                throw new Exception('创建代理记录失败');
            }
            
            // 8. 创建用户代理关联记录（如果需要）
            if (self::needUserAgentRelation()) {
                Db::name('user_agent_relation')->insert([
                    'user_id' => $userId,
                    'agent_id' => $agentId,
                    'created_at' => date('Y-m-d H:i:s')
                ]);
            }
            
            // 提交事务
            Db::commit();
            
            return [
                'code' => 1,
                'msg' => '用户设置为代理成功',
                'data' => [
                    'agent_id' => $agentId,
                    'agent_code' => $agentCode,
                    'agent_name' => $agentInfo['agent_name']
                ]
            ];
            
        } catch (Exception $e) {
            // 回滚事务
            Db::rollback();
            
            return [
                'code' => 0,
                'msg' => '设置代理失败: ' . $e->getMessage(),
                'data' => null
            ];
        }
    }
    
    /**
     * 取消用户代理身份
     * @param int $userId 用户ID
     * @return array
     */
    public static function removeUserAgent($userId)
    {
        Db::startTrans();
        
        try {
            // 1. 验证用户是否存在
            $user = Db::name('user')->where('id', $userId)->find();
            if (!$user) {
                throw new Exception('用户不存在');
            }
            
            // 2. 查找用户的代理记录
            $agent = Db::name('agent')->where('user_id', $userId)->find();
            if (!$agent) {
                throw new Exception('该用户不是代理');
            }
            
            // 3. 检查是否有关联的设备或下级代理
            $deviceCount = Db::name('device')->where('agent_id', $agent['id'])->count();
            if ($deviceCount > 0) {
                throw new Exception('该代理下还有关联设备，无法取消代理身份');
            }
            
            $childAgentCount = Db::name('agent')->where('parent_id', $agent['id'])->count();
            if ($childAgentCount > 0) {
                throw new Exception('该代理下还有下级代理，无法取消代理身份');
            }
            
            // 4. 删除代理记录
            Db::name('agent')->where('id', $agent['id'])->delete();
            
            // 5. 删除用户代理关联记录
            if (self::needUserAgentRelation()) {
                Db::name('user_agent_relation')->where('user_id', $userId)->delete();
            }
            
            Db::commit();
            
            return [
                'code' => 1,
                'msg' => '取消代理身份成功',
                'data' => null
            ];
            
        } catch (Exception $e) {
            Db::rollback();
            
            return [
                'code' => 0,
                'msg' => '取消代理身份失败: ' . $e->getMessage(),
                'data' => null
            ];
        }
    }
    
    /**
     * 检查用户是否为代理
     * @param int $userId 用户ID
     * @return array|null
     */
    public static function getUserAgent($userId)
    {
        // 添加调试日志
        \think\Log::write('getUserAgent called with userId: ' . $userId, 'info');
        
        try {
            $result = Db::name('agent')->where('user_id', $userId)->find();
            \think\Log::write('getUserAgent query result: ' . json_encode($result), 'info');
            return $result;
        } catch (\Exception $e) {
            \think\Log::write('getUserAgent error: ' . $e->getMessage(), 'error');
            throw $e;
        }
    }
    
    /**
     * 生成代理编号
     * @param string $agentType 代理类型
     * @param string $provinceCode 省份编码
     * @return string
     */
    private static function generateAgentCode($agentType, $provinceCode)
    {
        $prefix = 'A' . $provinceCode;
        
        // 根据代理类型添加后缀
        switch ($agentType) {
            case 'province':
                $suffix = '00';
                break;
            case 'city':
                $suffix = '01';
                break;
            case 'district':
                $suffix = '02';
                break;
            default:
                $suffix = '99';
        }
        
        // 查找同类型的最大编号
        $maxCode = Db::name('agent')
            ->where('agent_code', 'like', $prefix . '%')
            ->where('agent_type', $agentType)
            ->max('agent_code');
        
        if ($maxCode) {
            $num = intval(substr($maxCode, -2)) + 1;
            $suffix = str_pad($num, 2, '0', STR_PAD_LEFT);
        }
        
        return $prefix . $suffix;
    }
    
    /**
     * 根据代理类型获取代理级别
     * @param string $agentType 代理类型
     * @return int
     */
    private static function getAgentLevel($agentType)
    {
        switch ($agentType) {
            case 'province':
                return 1;
            case 'city':
                return 2;
            case 'district':
                return 3;
            default:
                return 3;
        }
    }
    
    /**
     * 检查是否需要用户代理关联表
     * @return bool
     */
    private static function needUserAgentRelation()
    {
        // 检查fa_user_agent_relation表是否存在
        try {
            $tables = Db::query("SHOW TABLES LIKE 'fa_user_agent_relation'");
            return !empty($tables);
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * 获取省市区数据用于代理设置
     * @return array
     */
    public static function getAreaData()
    {
        // 获取省份列表
        $provinces = Db::name('area')
            ->where('level', 1)
            ->field('id,name,code')
            ->order('code')
            ->select();
        
        $result = [];
        foreach ($provinces as $province) {
            $provinceData = [
                'id' => $province['id'],
                'name' => $province['name'],
                'code' => $province['code'],
                'cities' => []
            ];
            
            // 获取城市列表
            $cities = Db::name('area')
                ->where('level', 2)
                ->where('pid', $province['id'])
                ->field('id,name,code')
                ->order('code')
                ->select();
            
            foreach ($cities as $city) {
                $cityData = [
                    'id' => $city['id'],
                    'name' => $city['name'],
                    'code' => $city['code'],
                    'districts' => []
                ];
                
                // 获取区县列表
                $districts = Db::name('area')
                    ->where('level', 3)
                    ->where('pid', $city['id'])
                    ->field('id,name,code')
                    ->order('code')
                    ->select();
                
                $cityData['districts'] = $districts;
                $provinceData['cities'][] = $cityData;
            }
            
            $result[] = $provinceData;
        }
        
        return $result;
    }
}