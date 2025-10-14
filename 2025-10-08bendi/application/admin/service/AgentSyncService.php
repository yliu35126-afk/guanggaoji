<?php

namespace app\admin\service;

use think\Db;
use think\Exception;

/**
 * 代理数据同步服务类
 * 负责管理员与代理数据的自动同步
 */
class AgentSyncService
{
    /**
     * 管理员创建时自动创建对应的代理记录
     * @param array $adminData 管理员数据
     * @return bool
     */
    public function createAgentForAdmin($adminData)
    {
        try {
            // 检查是否已存在代理记录
            $existingAgent = Db::name('agent')
                ->where('admin_id', $adminData['id'])
                ->find();
            
            if ($existingAgent) {
                return true; // 已存在，无需创建
            }
            
            // 由调用方传入的代理类型提示（来自控制器分组映射），不再硬编码 city
            $hintType = isset($adminData['__agent_type__']) ? $adminData['__agent_type__'] : null; // 'province'|'city'|'district'
            if (!$hintType) {
                // 未选择代理类分组，不创建代理
                \think\Log::info("未选择代理分组，跳过代理创建: 管理员ID {$adminData['id']}");
                return true;
            }
            $agentType = in_array($hintType, ['province','city','district'], true) ? $hintType : 'city';
            $levelMap = ['province' => 1, 'city' => 2, 'district' => 3];
            $level = $levelMap[$agentType];
            
            // 生成代理编码
            $agentCode = 'AGENT_' . str_pad($adminData['id'], 6, '0', STR_PAD_LEFT);
            
            // 准备代理数据
            $agentData = [
                'agent_code' => $agentCode,
                'agent_name' => $adminData['nickname'] ?: $adminData['username'],
                'agent_type' => $agentType,
                'level' => $level,
                'contact_person' => $adminData['nickname'] ?: $adminData['username'],
                'contact_phone' => isset($adminData['mobile']) && $adminData['mobile'] ? $adminData['mobile'] : '13800138000',
                'contact_email' => isset($adminData['email']) && $adminData['email'] ? $adminData['email'] : 'default@example.com',
                'status' => 'normal',
                'admin_id' => $adminData['id'],
                'createtime' => time(),
                'updatetime' => time()
            ];
            
            // 插入代理记录
            $result = Db::name('agent')->insert($agentData);
            
            if ($result) {
                \think\Log::info("显式创建代理记录成功: 管理员ID {$adminData['id']}, 代理编码 {$agentCode}, 类型 {$agentType}");
                return true;
            } else {
                \think\Log::error("显式创建代理记录失败: 管理员ID {$adminData['id']}");
                return false;
            }
            
        } catch (\Exception $e) {
            \think\Log::error("创建代理记录异常: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 管理员更新时同步更新代理记录
     * @param array $adminData 管理员数据
     * @param array $changedData 变更的数据
     * @return bool
     */
    public function updateAgentForAdmin($adminData, $changedData = [])
    {
        try {
            // 查找对应的代理记录
            $agent = Db::name('agent')
                ->where('admin_id', $adminData['id'])
                ->find();
            
            if (!$agent) {
                // 如果不存在代理记录，则创建一个
                return $this->createAgentForAdmin($adminData);
            }
            
            // 准备需要更新的代理数据
            $updateData = [];
            
            // 同步昵称/用户名到代理名称和联系人
            if (isset($changedData['nickname']) || isset($changedData['username'])) {
                $newName = $adminData['nickname'] ?: $adminData['username'];
                $updateData['agent_name'] = $newName;
                $updateData['contact_person'] = $newName;
            }
            
            // 同步手机号
            if (isset($changedData['mobile'])) {
                $updateData['contact_phone'] = $adminData['mobile'] ?: $agent['contact_phone'];
            }
            
            // 同步邮箱
            if (isset($changedData['email'])) {
                $updateData['contact_email'] = $adminData['email'] ?: $agent['contact_email'];
            }
            
            // 同步状态
            if (isset($changedData['status'])) {
                $updateData['status'] = $adminData['status'] === 'normal' ? 'normal' : 'disabled';
            }
            
            // 如果有需要更新的数据
            if (!empty($updateData)) {
                $updateData['updatetime'] = time();
                
                $result = Db::name('agent')
                    ->where('admin_id', $adminData['id'])
                    ->update($updateData);
                
                if ($result !== false) {
                    \think\Log::info("自动同步代理记录成功: 管理员ID {$adminData['id']}, 更新字段: " . implode(',', array_keys($updateData)));
                    return true;
                } else {
                    \think\Log::error("自动同步代理记录失败: 管理员ID {$adminData['id']}");
                    return false;
                }
            }
            
            return true; // 无需更新
            
        } catch (\Exception $e) {
            \think\Log::error("同步代理记录异常: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 管理员删除时删除对应的代理记录
     * @param int $adminId 管理员ID
     * @return bool
     */
    public function deleteAgentForAdmin($adminId)
    {
        try {
            // 查找对应的代理记录
            $agent = Db::name('agent')
                ->where('admin_id', $adminId)
                ->find();
            
            if (!$agent) {
                return true; // 不存在代理记录，无需删除
            }
            
            // 检查代理是否有关联的设备或其他数据
            // 根据实际的device表结构，检查相关字段
            $deviceCount = 0;
            
            // 检查设备表中是否有相关的代理ID字段
            try {
                // 根据代理类型检查不同的字段
                switch ($agent['agent_type']) {
                    case 'province':
                        $deviceCount = Db::name('device')
                            ->where('sheng_daili_id', $adminId)
                            ->count();
                        break;
                    case 'city':
                        $deviceCount = Db::name('device')
                            ->where('shi_daili_id', $adminId)
                            ->count();
                        break;
                    case 'district':
                        $deviceCount = Db::name('device')
                            ->where('quxian_daili_id', $adminId)
                            ->count();
                        break;
                    default:
                        // 其他类型暂不检查关联设备
                        $deviceCount = 0;
                        break;
                }
            } catch (\Exception $e) {
                // 如果查询失败，默认为0
                $deviceCount = 0;
            }
            
            if ($deviceCount > 0) {
                // 如果有关联设备，不删除代理记录，只是禁用
                $result = Db::name('agent')
                    ->where('admin_id', $adminId)
                    ->update([
                        'status' => 'disabled',
                        'admin_id' => 0, // 解除关联
                        'updatetime' => time()
                    ]);
                
                \think\Log::info("管理员删除时禁用代理记录: 管理员ID {$adminId}, 代理ID {$agent['id']} (有关联设备 {$deviceCount} 个)");
            } else {
                // 如果没有关联数据，直接删除代理记录
                $result = Db::name('agent')
                    ->where('admin_id', $adminId)
                    ->delete();
                
                \think\Log::info("管理员删除时删除代理记录: 管理员ID {$adminId}, 代理ID {$agent['id']}");
            }
            
            return $result !== false;
            
        } catch (\Exception $e) {
            \think\Log::error("删除代理记录异常: " . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 批量为现有管理员创建代理记录
     * @param array $adminIds 管理员ID数组，为空则处理所有缺少代理记录的管理员
     * @return array 处理结果
     */
    public function batchCreateAgentsForAdmins($adminIds = [])
    {
        $result = [
            'success' => 0,
            'failed' => 0,
            'skipped' => 0,
            'details' => []
        ];
        
        try {
            // 获取需要处理的管理员
            $query = Db::name('admin')
                ->field('id,username,nickname,email,mobile,status');
            
            if (!empty($adminIds)) {
                $query->where('id', 'in', $adminIds);
            }
            
            $admins = $query->select();
            
            foreach ($admins as $admin) {
                // 检查是否已有代理记录
                $existingAgent = Db::name('agent')
                    ->where('admin_id', $admin['id'])
                    ->find();
                
                if ($existingAgent) {
                    $result['skipped']++;
                    $result['details'][] = "管理员ID {$admin['id']} ({$admin['username']}) 已有代理记录，跳过";
                    continue;
                }
                
                // 创建代理记录
                if ($this->createAgentForAdmin($admin)) {
                    $result['success']++;
                    $result['details'][] = "管理员ID {$admin['id']} ({$admin['username']}) 代理记录创建成功";
                } else {
                    $result['failed']++;
                    $result['details'][] = "管理员ID {$admin['id']} ({$admin['username']}) 代理记录创建失败";
                }
            }
            
        } catch (\Exception $e) {
            $result['details'][] = "批量处理异常: " . $e->getMessage();
        }
        
        return $result;
    }
}