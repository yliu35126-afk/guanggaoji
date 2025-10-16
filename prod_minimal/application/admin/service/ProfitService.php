<?php

namespace app\admin\service;

use think\Db;
use think\Log;

/**
 * 分润服务类
 * 负责分润计算、分润记录管理、分润审核等核心业务逻辑
 */
class ProfitService
{
    /**
     * 实时分润计算
     * 
     * @param int $orderId 订单ID
     * @param string $deviceId 设备ID
     * @param int $lotteryUserId 抽奖用户ID
     * @param float $orderAmount 订单金额
     * @param array $prizeInfo 奖品信息
     * @param int $configId 分润配置ID
     * @return array 分润计算结果
     */
    public function calculateProfit($orderId, $deviceId, $lotteryUserId, $orderAmount, $prizeInfo = null, $configId = null)
    {
        try {
            // 调试模式设备直接跳过分润
            $deviceRow = Db::name('device')->where('device_id', $deviceId)->field('is_debug')->find();
            if ($deviceRow && isset($deviceRow['is_debug']) && intval($deviceRow['is_debug']) === 1) {
                return [
                    'success' => true,
                    'message' => '调试模式设备，跳过分润',
                    'config_id' => null,
                    'config_name' => null,
                    'total_records' => 0,
                    'records' => [],
                    'debug' => true
                ];
            }

            // 获取分润配置
            $profitConfig = $this->getProfitConfig($deviceId, $orderAmount, $configId);
            if (!$profitConfig) {
                return ['success' => false, 'message' => '未找到有效的分润配置'];
            }
            
            // 获取设备角色用户关系
            $roleUsers = $this->getDeviceRoleUsers($deviceId, $profitConfig['profit_config']);
            if (empty($roleUsers)) {
                return ['success' => false, 'message' => '设备未绑定角色用户'];
            }
            
            // 执行分润计算
            $profitRecords = $this->executeProfitCalculation($orderId, $deviceId, $lotteryUserId, $profitConfig, $roleUsers, $prizeInfo);
            
            return [
                'success' => true,
                'config_id' => $profitConfig['config_id'],
                'config_name' => $profitConfig['config_name'],
                'total_records' => count($profitRecords),
                'records' => $profitRecords
            ];
            
        } catch (\Exception $e) {
            Log::error('分润计算失败: ' . $e->getMessage());
            return ['success' => false, 'message' => '分润计算失败: ' . $e->getMessage()];
        }
    }
    
    /**
     * 获取分润配置
     */
    private function getProfitConfig($deviceId, $orderAmount, $configId = null)
    {
        // 获取设备信息
        $device = Db::name('device')->where('device_id', $deviceId)->find();
        if (!$device || empty($device['profit_config_ids'])) {
            return null;
        }
        
        $profitConfigIds = json_decode($device['profit_config_ids'], true);
        if (!is_array($profitConfigIds) || empty($profitConfigIds)) {
            return null;
        }
        
        // 根据配置ID或金额获取分润配置
        if ($configId) {
            // 验证配置ID是否在设备绑定列表中
            if (!in_array($configId, $profitConfigIds)) {
                return null;
            }
            
            $config = Db::name('profit_config')
                ->where('id', $configId)
                ->where('status', 1)
                ->find();
        } else {
            // 根据抽奖金额匹配配置
            $config = Db::name('profit_config')
                ->where('id', 'in', $profitConfigIds)
                ->where('lottery_amount', $orderAmount)
                ->where('status', 1)
                ->find();
        }
        
        if (!$config) {
            return null;
        }
        
        // 解析配置数据
        $configData = json_decode($config['config_data'], true);
        $profitConfig = $this->parseProfitConfig($configData);
        
        return [
            'config_id' => $config['id'],
            'config_name' => $config['config_name'],
            'lottery_amount' => floatval($config['lottery_amount']),
            'profit_config' => $profitConfig,
            'raw_config' => $configData
        ];
    }
    
    /**
     * 解析分润配置数据
     */
    private function parseProfitConfig($configData)
    {
        $profitConfig = [];
        
        // 兼容新旧格式
        if (isset($configData['version']) && $configData['version'] === '2.0') {
            // 新格式：从roles中提取
            if (isset($configData['roles'])) {
                foreach ($configData['roles'] as $roleKey => $role) {
                    if (!is_array($role)) { continue; }
                    if (empty($role['is_active']) || !isset($role['amount']) || floatval($role['amount']) <= 0) { continue; }

                    // 支持数字索引的roles：优先使用role_key，否则根据role_name映射
                    $normalizedKey = (!is_numeric($roleKey) && is_string($roleKey) && $roleKey !== '')
                        ? $roleKey
                        : ($role['role_key'] ?? $this->mapRoleToHierarchy($role['role_name'] ?? ''));

                    if (!$normalizedKey || $normalizedKey === 'unknown_role') { continue; }

                    $profitConfig[$normalizedKey] = [
                        'role_id' => $role['role_id'] ?? null,
                        'role_name' => $role['role_name'] ?? $normalizedKey,
                        'amount' => floatval($role['amount']),
                        'hierarchy_level' => $role['hierarchy_level'] ?? $this->getHierarchyLevel($normalizedKey),
                        'parent_role' => $role['parent_role'] ?? null,
                        'inheritance_enabled' => $role['inheritance_enabled'] ?? true
                    ];
                }
            }
        } else {
            // 旧格式：兼容处理
            foreach ($configData as $key => $item) {
                if ($key !== 'prizes' && isset($item['role_name']) && isset($item['amount'])) {
                    if (floatval($item['amount']) > 0) {
                        $profitConfig[$key] = [
                            'role_id' => $item['role_id'],
                            'role_name' => $item['role_name'],
                            'amount' => floatval($item['amount'])
                        ];
                    }
                }
            }
        }
        
        return $profitConfig;
    }
    
    /**
     * 获取设备角色用户关系
     * 使用AgentRegionService根据设备地区自动匹配代理，实现代理管理与设备管理的分离
     */
    private function getDeviceRoleUsers($deviceId, $profitConfig)
    {
        $roleUsers = [];
        
        try {
            // 使用AgentRegionService获取所有角色用户映射
            $agentRegionService = new \app\admin\service\AgentRegionService();
            $allRoles = $agentRegionService->getAllRolesByDevice($deviceId);
            
            if (empty($allRoles)) {
                Log::info("设备 {$deviceId} 未找到任何角色用户");
                return $roleUsers;
            }
            
            // 根据分润配置处理角色用户
            foreach ($profitConfig as $roleKey => $roleInfo) {
                // 兼容不同配置键：优先使用配置键，其次用角色名映射
                $lookupKey = $roleKey;
                if (!isset($allRoles[$lookupKey])) {
                    if (isset($roleInfo['role_name'])) {
                        $mapped = $this->mapRoleToHierarchy($roleInfo['role_name']);
                        if (isset($allRoles[$mapped])) {
                            $lookupKey = $mapped;
                        } else {
                            // 不存在匹配的角色，跳过
                            continue;
                        }
                    } else {
                        continue;
                    }
                }
                
                $adminId = $allRoles[$lookupKey];
                if (empty($adminId)) {
                    continue;
                }
                
                // 处理多个ID的情况（逗号分隔）
                $adminIdArray = is_string($adminId) ? explode(',', $adminId) : [$adminId];
                $adminIdArray = array_filter($adminIdArray);
                
                if (empty($adminIdArray)) {
                    continue;
                }
                
                // 获取管理员用户信息
                $users = Db::name('admin')
                    ->where('id', 'in', $adminIdArray)
                    ->where('status', 'normal')
                    ->field('id, username, nickname')
                    ->select();
                
                if (!empty($users)) {
                    // 转换为统一格式，保持与原有接口兼容
                    $formattedUsers = [];
                    foreach ($users as $user) {
                        $formattedUsers[] = [
                            'id' => $user['id'],
                            'username' => $user['username'],
                            'nickname' => $user['nickname'],
                            'role_key' => $roleKey
                        ];
                    }
                    $roleUsers[$roleKey] = $formattedUsers;
                }
            }
            
            Log::info("设备 {$deviceId} 角色用户匹配结果", [
                'total_roles' => count($roleUsers),
                'roles' => array_keys($roleUsers)
            ]);
            
        } catch (\Exception $e) {
            Log::error("获取设备角色用户失败: " . $e->getMessage());
        }
        
        return $roleUsers;
    }
    
    /**
     * 执行分润计算
     */
    private function executeProfitCalculation($orderId, $deviceId, $lotteryUserId, $profitConfig, $roleUsers, $prizeInfo)
    {
        $profitRecords = [];
        $currentTime = time();
        // 兼容旧表结构需要的总金额与分润百分比
        $totalAmount = isset($profitConfig['lottery_amount']) ? floatval($profitConfig['lottery_amount']) : 0.0;
        
        Db::startTrans();
        try {
            foreach ($profitConfig['profit_config'] as $roleKey => $roleInfo) {
                if (!isset($roleUsers[$roleKey])) {
                    continue;
                }
                
                $users = $roleUsers[$roleKey];
                $profitAmount = $roleInfo['amount'];
                
                // 如果有多个用户，平均分配分润
                $userCount = count($users);
                $perUserAmount = $userCount > 0 ? round($profitAmount / $userCount, 2) : 0;
                $profitPercentage = ($totalAmount > 0) ? round(($perUserAmount / $totalAmount) * 100, 2) : 0;
                
                foreach ($users as $user) {
                    // 创建分润记录
                    $recordData = [
                        'order_id' => $orderId,
                        'device_id' => $deviceId,
                        'lottery_user_id' => $lotteryUserId,
                        // 兼容旧表结构
                        'user_id' => strval($lotteryUserId),
                        'total_amount' => $totalAmount,
                        'profit_percentage' => $profitPercentage,
                        'profit_user_id' => $user['id'],
                        'profit_role' => $roleKey,
                        'profit_amount' => $perUserAmount,
                        'config_id' => $profitConfig['config_id'],
                        'config_name' => $profitConfig['config_name'],
                        'status' => 'pending', // 待审核状态
                        'prize_info' => $prizeInfo ? json_encode($prizeInfo, JSON_UNESCAPED_UNICODE) : null,
                        'createtime' => $currentTime,
                        'updatetime' => $currentTime
                    ];
                    
                    // 兼容旧表结构：如果不存在 lottery_user_id 字段，降级重试不写该字段
                    try {
                        $recordId = Db::name('profit_record')->insertGetId($recordData);
                    } catch (\Exception $e) {
                        $msg = $e->getMessage();
                        $retriable = false;
                        // 逐项移除缺失字段以兼容不同表结构
                        foreach (['lottery_user_id','config_id','config_name','user_id','total_amount','profit_percentage'] as $col) {
                            if (stripos($msg, $col) !== false) {
                                unset($recordData[$col]);
                                $retriable = true;
                            }
                        }
                        if ($retriable) {
                            $recordId = Db::name('profit_record')->insertGetId($recordData);
                        } else {
                            throw $e;
                        }
                    }
                    
                    // 如果是设备购买者角色，处理推荐奖励
                    if ($roleKey === 'shebei_goumaizhe' && $perUserAmount > 0) {
                        try {
                            \app\common\library\ReferralService::processReferralReward(
                                $user['id'], // 被推荐人ID（设备购买者）
                                $deviceId,   // 设备ID
                                $orderId,    // 订单ID
                                $recordId,   // 分润记录ID
                                $perUserAmount // 被推荐人收益金额
                            );
                        } catch (\Exception $e) {
                            // 推荐奖励处理失败不影响主流程，记录日志
                            Log::error('推荐奖励处理失败: ' . $e->getMessage());
                        }
                    }
                    
                    $profitRecords[] = [
                        'record_id' => $recordId,
                        'user_id' => $user['id'],
                        'username' => $user['username'],
                        'nickname' => $user['nickname'],
                        'role' => $roleKey,
                        'role_name' => $roleInfo['role_name'],
                        'amount' => $perUserAmount,
                        'status' => 'pending'
                    ];
                }
            }
            
            Db::commit();
            return $profitRecords;
            
        } catch (\Exception $e) {
            Db::rollback();
            throw $e;
        }
    }
    
    /**
     * 获取分润统计数据
     * 
     * @param array $params 查询参数
     * @return array 统计结果
     */
    public function getProfitStatistics($params = [])
    {
        $statistics = [
            'total_profit' => 0,
            'today_profit' => 0,
            'month_profit' => 0,
            'role_statistics' => [],
            'device_statistics' => [],
            'trend_data' => []
        ];

        $where = [];
        
        // 时间范围筛选
        if (!empty($params['start_date'])) {
            $where[] = ['createtime', '>=', strtotime($params['start_date'])];
        }
        if (!empty($params['end_date'])) {
            $where[] = ['createtime', '<=', strtotime($params['end_date'] . ' 23:59:59')];
        }
        
        // 角色筛选
        if (!empty($params['profit_role'])) {
            $where[] = ['profit_role', '=', $params['profit_role']];
        }

        // 总分润统计
        $statistics['total_profit'] = Db::name('profit_record')
            ->where($where)
            ->where('status', 'approved')
            ->sum('profit_amount');

        // 今日分润统计
        $todayWhere = $where;
        $todayWhere[] = ['createtime', '>=', strtotime(date('Y-m-d'))];
        $statistics['today_profit'] = Db::name('profit_record')
            ->where($todayWhere)
            ->where('status', 'approved')
            ->sum('profit_amount');

        // 本月分润统计
        $monthWhere = $where;
        $monthWhere[] = ['createtime', '>=', strtotime(date('Y-m-01'))];
        $statistics['month_profit'] = Db::name('profit_record')
            ->where($monthWhere)
            ->where('status', 'approved')
            ->sum('profit_amount');

        // 按角色统计
        $roleStats = Db::name('profit_record')
            ->field('profit_role, COUNT(*) as count, SUM(profit_amount) as total_amount')
            ->where($where)
            ->where('status', 'approved')
            ->group('profit_role')
            ->select();
        
        foreach ($roleStats as $stat) {
            $statistics['role_statistics'][$stat['profit_role']] = [
                'count' => $stat['count'],
                'total_amount' => $stat['total_amount']
            ];
        }

        // 按设备统计
        $deviceStats = Db::name('profit_record')
            ->field('device_id, COUNT(*) as count, SUM(profit_amount) as total_amount')
            ->where($where)
            ->where('status', 'approved')
            ->group('device_id')
            ->order('total_amount DESC')
            ->limit(10)
            ->select();
        
        $statistics['device_statistics'] = $deviceStats;

        return $statistics;
    }

    /**
     * 构建分润配置数据
     */
    public function buildProfitConfigData($params)
    {
        $configData = [
            'version' => '2.0', // 配置版本号
            'hierarchy' => [], // 分润层级定义
            'roles' => [], // 角色分润配置
            'inheritance' => [], // 继承关系配置
            'validation' => [ // 验证规则
                'total_percentage' => 100,
                'min_amount' => 0.01,
                'max_roles' => 10
            ]
        ];
        
        // 定义分润层级关系（从上到下）
        $hierarchyLevels = [
            1 => ['key' => 'sheng_daili', 'name' => '省代理', 'parent' => null],
            2 => ['key' => 'shi_daili', 'name' => '市代理', 'parent' => 'sheng_daili'],
            3 => ['key' => 'quxian_daili', 'name' => '区县代理', 'parent' => 'shi_daili'],
            4 => ['key' => 'shebei_goumaizhe', 'name' => '设备购买者', 'parent' => 'quxian_daili'],
            5 => ['key' => 'shebei_pushezhe', 'name' => '设备铺设者', 'parent' => 'shebei_goumaizhe'],
            6 => ['key' => 'shiti_shangjia', 'name' => '实体商家', 'parent' => 'shebei_pushezhe'],
            7 => ['key' => 'jiangpin_gongyingshang', 'name' => '奖品供应商', 'parent' => null]
        ];
        
        $configData['hierarchy'] = $hierarchyLevels;
        
        // 处理角色分润配置
        if (isset($params['role_amounts']) && is_array($params['role_amounts'])) {
            foreach ($params['role_amounts'] as $roleId => $amount) {
                $roleInfo = \app\admin\model\AuthGroup::where('id', $roleId)->find();
                if ($roleInfo && floatval($amount) > 0) {
                    // 根据角色名称匹配层级
                    $roleKey = $this->mapRoleToHierarchy($roleInfo->name);
                    $hierarchyLevel = $this->getHierarchyLevel($roleKey);
                    
                    $configData['roles'][$roleKey] = [
                        'role_id' => $roleId,
                        'role_name' => $roleInfo->name,
                        'role_key' => $roleKey,
                        'amount' => floatval($amount),
                        'percentage' => 0, // 将在后续计算
                        'hierarchy_level' => $hierarchyLevel,
                        'parent_role' => $hierarchyLevels[$hierarchyLevel]['parent'] ?? null,
                        'is_active' => true,
                        'inheritance_enabled' => true
                    ];
                }
            }
        }
        
        // 计算分润百分比
        $totalAmount = array_sum(array_column($configData['roles'], 'amount'));
        if ($totalAmount > 0) {
            foreach ($configData['roles'] as $key => &$role) {
                $role['percentage'] = round(($role['amount'] / $totalAmount) * 100, 2);
            }
        }
        
        // 设置继承规则
        $configData['inheritance'] = [
            'enabled' => true,
            'rules' => [
                'cascade_down' => true, // 向下级联分润
                'cascade_up' => false, // 向上级联分润
                'max_cascade_levels' => 3, // 最大级联层级
                'inheritance_percentage' => 10 // 继承分润百分比
            ]
        ];
        
        return $configData;
    }

    /**
     * 映射角色到层级
     */
    public function mapRoleToHierarchy($roleName)
    {
        $mapping = [
            '省代理' => 'sheng_daili',
            '市代理' => 'shi_daili',
            '区县代理' => 'quxian_daili',
            '设备购买者' => 'shebei_goumaizhe',
            '设备铺设者' => 'shebei_pushezhe',
            '实体商家' => 'shiti_shangjia',
            '奖品供应商' => 'jiangpin_gongyingshang'
        ];
        
        return $mapping[$roleName] ?? 'unknown_role';
    }

    /**
     * 获取层级等级
     */
    public function getHierarchyLevel($roleKey)
    {
        $hierarchyLevels = [
            'sheng_daili' => 1,
            'shi_daili' => 2,
            'quxian_daili' => 3,
            'shebei_goumaizhe' => 4,
            'shebei_pushezhe' => 5,
            'shiti_shangjia' => 6,
            'jiangpin_gongyingshang' => 7
        ];
        
        return $hierarchyLevels[$roleKey] ?? 999; // 未知角色放在最后
    }

    /**
     * 增强分润数据验证
     */
    public function validateProfitData($data, $type = 'config')
    {
        $result = ['valid' => true, 'errors' => [], 'warnings' => []];
        
        switch ($type) {
            case 'config':
                $result = $this->validateProfitConfigData($data);
                break;
            case 'calculation':
                $result = $this->validateProfitCalculation($data);
                break;
            case 'record':
                $result = $this->validateSingleProfitRecord($data);
                break;
            default:
                $result['valid'] = false;
                $result['errors'][] = '未知的验证类型';
        }
        
        return $result;
    }

    /**
     * 验证层级关系完整性
     */
    public function validateHierarchyIntegrity($roles)
    {
        $result = ['valid' => true, 'message' => '', 'warnings' => []];
        
        // 检查是否存在孤立的下级角色（上级角色未配置分润）
        foreach ($roles as $roleKey => $role) {
            if (isset($role['parent_role']) && $role['parent_role'] && !isset($roles[$role['parent_role']])) {
                // 允许跳级配置，但给出警告
                $result['warnings'][] = "分润配置警告：{$role['role_name']} 的上级角色未配置分润，可能影响层级分润计算";
            }
        }
        
        return $result;
    }

    /**
     * 验证分润计算结果
     */
    private function validateProfitCalculation($calculationData)
    {
        $result = ['valid' => true, 'errors' => [], 'warnings' => []];
        
        // 验证必要字段
        $requiredFields = ['order_id', 'device_id', 'total_amount', 'profit_records'];
        foreach ($requiredFields as $field) {
            if (!isset($calculationData[$field])) {
                $result['errors'][] = "缺少必要字段: {$field}";
                $result['valid'] = false;
            }
        }
        
        if (!$result['valid']) {
            return $result;
        }
        
        // 验证分润记录
        $totalProfitAmount = 0;
        $profitRecords = $calculationData['profit_records'];
        
        if (empty($profitRecords)) {
            $result['warnings'][] = '没有分润记录';
            return $result;
        }
        
        foreach ($profitRecords as $record) {
            // 验证分润记录字段
            $recordFields = ['profit_user_id', 'profit_role', 'profit_amount'];
            foreach ($recordFields as $field) {
                if (!isset($record[$field])) {
                    $result['errors'][] = "分润记录缺少字段: {$field}";
                    $result['valid'] = false;
                }
            }
            
            // 验证分润金额
            if (isset($record['profit_amount'])) {
                if ($record['profit_amount'] < 0) {
                    $result['errors'][] = '分润金额不能为负数';
                    $result['valid'] = false;
                }
                $totalProfitAmount += $record['profit_amount'];
            }
        }
        
        // 验证总分润金额不超过订单金额
        if ($totalProfitAmount > $calculationData['total_amount']) {
            $result['errors'][] = "总分润金额({$totalProfitAmount})超过订单金额({$calculationData['total_amount']})";
            $result['valid'] = false;
        }
        
        // 验证分润比例合理性
        $profitPercentage = ($calculationData['total_amount'] > 0) ? 
            ($totalProfitAmount / $calculationData['total_amount']) * 100 : 0;
        
        if ($profitPercentage > 100) {
            $result['errors'][] = "分润比例({$profitPercentage}%)超过100%";
            $result['valid'] = false;
        } elseif ($profitPercentage > 80) {
            $result['warnings'][] = "分润比例({$profitPercentage}%)过高，建议检查配置";
        }
        
        return $result;
    }

    /**
     * 验证单个分润记录数据
     */
    private function validateSingleProfitRecord($recordData)
    {
        $result = ['valid' => true, 'errors' => [], 'warnings' => []];
        
        // 验证必要字段
        $requiredFields = ['order_id', 'device_id', 'user_id', 'total_amount', 
                          'profit_user_id', 'profit_role', 'profit_amount'];
        
        foreach ($requiredFields as $field) {
            if (!isset($recordData[$field]) || $recordData[$field] === '') {
                $result['errors'][] = "缺少必要字段: {$field}";
                $result['valid'] = false;
            }
        }
        
        if (!$result['valid']) {
            return $result;
        }
        
        // 验证数据类型和范围
        if (!is_numeric($recordData['total_amount']) || $recordData['total_amount'] <= 0) {
            $result['errors'][] = '订单总金额必须为正数';
            $result['valid'] = false;
        }
        
        if (!is_numeric($recordData['profit_amount']) || $recordData['profit_amount'] < 0) {
            $result['errors'][] = '分润金额必须为非负数';
            $result['valid'] = false;
        }
        
        // 验证分润金额不超过订单金额
        if ($recordData['profit_amount'] > $recordData['total_amount']) {
            $result['errors'][] = '分润金额不能超过订单总金额';
            $result['valid'] = false;
        }
        
        // 验证用户ID存在性
        if (!$this->validateUserId($recordData['profit_user_id'])) {
            $result['errors'][] = '分润用户不存在';
            $result['valid'] = false;
        }
        
        // 验证设备ID存在性
        if (!$this->validateDeviceId($recordData['device_id'])) {
            $result['errors'][] = '设备不存在';
            $result['valid'] = false;
        }
        
        // 验证角色有效性
        $validRoles = ['sheng_daili', 'shi_daili', 'quxian_daili', 'shebei_goumaizhe', 
                      'shebei_pushezhe', 'shiti_shangjia', 'jiangpin_gongyingshang'];
        
        if (!in_array($recordData['profit_role'], $validRoles)) {
            $result['errors'][] = '无效的分润角色';
            $result['valid'] = false;
        }
        
        return $result;
    }

    /**
     * 验证用户ID是否存在
     */
    private function validateUserId($userId)
    {
        return Db::name('user')->where('id', $userId)->count() > 0;
    }

    /**
     * 验证设备ID是否存在
     */
    private function validateDeviceId($deviceId)
    {
        return Db::name('device')->where('id', $deviceId)->count() > 0;
    }

    /**
     * 验证分润配置完整性
     */
    public function validateProfitConfigIntegrity($configId)
    {
        $result = ['valid' => true, 'errors' => [], 'warnings' => []];
        
        $config = Db::name('profit_config')->where('id', $configId)->find();
        if (!$config) {
            $result['errors'][] = '分润配置不存在';
            $result['valid'] = false;
            return $result;
        }
        
        // 验证配置数据格式
        $configData = json_decode($config['config_data'], true);
        if (!$configData) {
            $result['errors'][] = '分润配置数据格式错误';
            $result['valid'] = false;
            return $result;
        }
        
        // 验证配置数据内容
        $validation = $this->validateProfitConfigData($configData);
        if (!$validation['valid']) {
            $result['errors'] = array_merge($result['errors'], $validation['errors'] ?? [$validation['message']]);
            $result['valid'] = false;
        }
        
        if (isset($validation['warnings'])) {
            $result['warnings'] = array_merge($result['warnings'], $validation['warnings']);
        }
        
        return $result;
    }

    /**
     * 验证分润记录完整性
     * @param int $recordId 分润记录ID
     * @return array 验证结果
     */
    public static function validateProfitRecord($recordId)
    {
        $record = Db::name('profit_record')->where('id', $recordId)->find();
        if (!$record) {
            return [
                'valid' => false,
                'errors' => ['分润记录不存在'],
                'warnings' => [],
                'details' => []
            ];
        }
        
        return self::validateProfitData($record, 'record');
    }
    
    /**
     * 批量验证分润记录
     */
    public static function batchValidateProfitRecords($recordIds)
    {
        $result = ['valid' => true, 'errors' => [], 'warnings' => [], 'details' => []];
        
        $records = Db::name('profit_record')->where('id', 'in', $recordIds)->select();
        
        foreach ($records as $record) {
            $recordValidation = self::validateProfitData($record, 'record');
            
            $result['details'][$record['id']] = $recordValidation;
            
            if (!$recordValidation['valid']) {
                $result['valid'] = false;
                $result['errors'] = array_merge($result['errors'], $recordValidation['errors']);
            }
            
            if (!empty($recordValidation['warnings'])) {
                $result['warnings'] = array_merge($result['warnings'], $recordValidation['warnings']);
            }
        }
        
        return $result;
    }
    
    /**
     * 审核分润记录
     * @param array $recordIds 记录ID数组
     * @param string $action 审核动作 approve/reject
     * @param int $auditUserId 审核人ID
     * @param string $remark 审核备注
     * @return array
     */
    public function auditProfitRecords($recordIds, $action, $auditUserId, $remark = '')
    {
        $successCount = 0;
        $failCount = 0;
        $errors = [];
        
        Db::startTrans();
        try {
            foreach ($recordIds as $recordId) {
                $record = Db::name('profit_record')->where('id', $recordId)->find();
                
                if (!$record) {
                    $failCount++;
                    $errors[] = "记录ID {$recordId} 不存在";
                    continue;
                }
                
                if ($record['status'] !== 'pending') {
                    $failCount++;
                    $errors[] = "记录ID {$recordId} 状态不允许审核";
                    continue;
                }
                
                $newStatus = $action === 'approve' ? 'approved' : 'rejected';
                $updateData = [
                    'status' => $newStatus,
                    'audit_user_id' => $auditUserId,
                    'audit_time' => time(),
                    'audit_remark' => $remark,
                    'updatetime' => time()
                ];
                
                $result = Db::name('profit_record')->where('id', $recordId)->update($updateData);
                
                if ($result) {
                    $successCount++;
                    
                    // 如果是通过审核，可以选择自动更新用户余额
                    if ($action === 'approve') {
                        $this->updateUserBalance($record['profit_user_id'], $record['profit_amount'], 'add', "分润审核通过，订单号：{$record['order_id']}");
                    }
                } else {
                    $failCount++;
                    $errors[] = "记录ID {$recordId} 更新失败";
                }
            }
            
            Db::commit();
            
            return [
                'success' => true,
                'success_count' => $successCount,
                'fail_count' => $failCount,
                'errors' => $errors,
                'message' => "成功处理 {$successCount} 条记录" . ($failCount > 0 ? "，失败 {$failCount} 条" : '')
            ];
            
        } catch (\Exception $e) {
            Db::rollback();
            return [
                'success' => false,
                'message' => '审核失败：' . $e->getMessage()
            ];
        }
    }
    
    /**
     * 支付分润记录
     * @param array $recordIds 记录ID数组
     * @param string $paymentMethod 支付方式
     * @param int $operatorId 操作人ID
     * @param string $remark 支付备注
     * @return array
     */
    public function payProfitRecords($recordIds, $paymentMethod, $operatorId, $remark = '')
    {
        $successCount = 0;
        $failCount = 0;
        $totalAmount = 0;
        $errors = [];
        
        Db::startTrans();
        try {
            foreach ($recordIds as $recordId) {
                $record = Db::name('profit_record')->where('id', $recordId)->find();
                
                if (!$record) {
                    $failCount++;
                    $errors[] = "记录ID {$recordId} 不存在";
                    continue;
                }
                
                if ($record['status'] !== 'approved') {
                    $failCount++;
                    $errors[] = "记录ID {$recordId} 状态不允许支付";
                    continue;
                }
                
                // 更新记录状态为已支付
                $updateData = [
                    'status' => 'paid',
                    'updatetime' => time()
                ];
                
                $result = Db::name('profit_record')->where('id', $recordId)->update($updateData);
                
                if ($result) {
                    $successCount++;
                    $totalAmount += $record['profit_amount'];
                    
                    // 记录支付日志
                    $this->logProfitPayment($record, $paymentMethod, $operatorId, $remark);
                } else {
                    $failCount++;
                    $errors[] = "记录ID {$recordId} 更新失败";
                }
            }
            
            Db::commit();
            
            return [
                'success' => true,
                'success_count' => $successCount,
                'fail_count' => $failCount,
                'total_amount' => $totalAmount,
                'errors' => $errors,
                'message' => "成功支付 {$successCount} 条记录，总金额：{$totalAmount}元" . ($failCount > 0 ? "，失败 {$failCount} 条" : '')
            ];
            
        } catch (\Exception $e) {
            Db::rollback();
            return [
                'success' => false,
                'message' => '支付失败：' . $e->getMessage()
            ];
        }
    }
    
    /**
     * 更新用户余额
     * @param int $userId 用户ID
     * @param float $amount 金额
     * @param string $type 类型 add/subtract
     * @param string $memo 备注
     * @return bool
     */
    private function updateUserBalance($userId, $amount, $type = 'add', $memo = '')
    {
        try {
            $user = Db::name('user')->where('id', $userId)->find();
            if (!$user) {
                return false;
            }
            
            $newBalance = $type === 'add' ? 
                bcadd($user['money'], $amount, 2) : 
                bcsub($user['money'], $amount, 2);
            
            // 更新用户余额
            Db::name('user')->where('id', $userId)->update([
                'money' => $newBalance,
                'updatetime' => time()
            ]);
            
            // 记录余额变动日志
            Db::name('user_money_log')->insert([
                'user_id' => $userId,
                'money' => $type === 'add' ? $amount : -$amount,
                'before' => $user['money'],
                'after' => $newBalance,
                'memo' => $memo,
                'createtime' => time()
            ]);
            
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
    
    /**
     * 记录分润支付日志
     * @param array $record 分润记录
     * @param string $paymentMethod 支付方式
     * @param int $operatorId 操作人ID
     * @param string $remark 备注
     */
    private function logProfitPayment($record, $paymentMethod, $operatorId, $remark)
    {
        try {
            Db::name('profit_payment_log')->insert([
                'profit_record_id' => $record['id'],
                'user_id' => $record['profit_user_id'],
                'amount' => $record['profit_amount'],
                'payment_method' => $paymentMethod,
                'operator_id' => $operatorId,
                'remark' => $remark,
                'createtime' => time()
            ]);
        } catch (\Exception $e) {
            // 日志记录失败不影响主流程
        }
    }

    /**
     * 保存分润配置奖品
     */
    public function saveProfitConfigPrizes($profitConfigId, $prizes, $prizeType, $userId = null)
    {
        // 局部错误处理器：进一步捕获并定位 Illegal offset type（防止上层处理器被覆盖）
        set_error_handler(function($errno, $errstr, $errfile, $errline) use ($profitConfigId) {
            if (stripos($errstr, 'Illegal offset type') !== false) {
                \think\Log::error('ProfitService::saveProfitConfigPrizes 捕获到 Illegal offset type', [
                    'config_id' => $profitConfigId,
                    'errno' => $errno,
                    'errstr' => $errstr,
                    'file' => $errfile,
                    'line' => $errline,
                ]);
                // 抛异常让上层返回明确信息
                throw new \RuntimeException('参数错误：存在非法数组键（保存奖品时）');
            }
            return false; // 其他警告交由框架处理
        });
        \think\Log::error('ProfitService::saveProfitConfigPrizes 参数快照', [
            'profit_config_id' => $profitConfigId,
            'prize_type_raw_type' => gettype($prizeType),
            'prize_type_raw_dump' => is_scalar($prizeType) ? (string)$prizeType : var_export($prizeType, true),
            'prizes_is_array' => is_array($prizes),
            'prizes_count' => is_array($prizes) ? count($prizes) : 0,
        ]);
        if (!$profitConfigId) {
            return ['success' => false, 'message' => '分润配置ID不能为空'];
        }

        if (!is_array($prizes)) {
            return ['success' => false, 'message' => '奖品数据格式错误'];
        }

        // 规范化奖品类型为字符串键，避免非法偏移类型导致错误
        $prizeTypeKey = is_string($prizeType) ? $prizeType : (is_array($prizeType) ? (string)reset($prizeType) : strval($prizeType));
        \think\Log::error('ProfitService::saveProfitConfigPrizes 规范化类型', [
            'prize_type_key' => $prizeTypeKey,
        ]);
        if (!in_array($prizeTypeKey, ['supplier', 'merchant'])) {
            return ['success' => false, 'message' => '奖品类型错误'];
        }

        // 规范化输入奖品数据，补齐必要字段并统一排序
        $prizes = $this->normalizePrizes($prizes, $prizeTypeKey);

        // 提前读取分润配置，避免使用未初始化变量导致金额为0
        $profitConfig = \think\Db::name('profit_config')->where('id', $profitConfigId)->find();
        if (!$profitConfig) {
            return ['success' => false, 'message' => '分润配置不存在'];
        }
        // 配置原始数据快照（截断）
        \think\Log::info('ProfitService::saveProfitConfigPrizes 配置快照', [
            'config_id' => $profitConfigId,
            'config_name' => $profitConfig['config_name'] ?? '',
            'lottery_amount' => $profitConfig['lottery_amount'] ?? null,
            'config_data_len' => !empty($profitConfig['config_data']) ? strlen($profitConfig['config_data']) : 0,
            'config_data_truncated' => !empty($profitConfig['config_data']) ? substr($profitConfig['config_data'], 0, 1500) : '',
        ]);

        // 校验（改为“软校验”）：当配置金额>0或存在价格区间时进行比对，但不阻断保存
        $configAmount = isset($profitConfig['lottery_amount']) ? (float)$profitConfig['lottery_amount'] : 0.0;
        $rangeMin = null; $rangeMax = null; $epsilon = 0.0001;
        $cfgData = [];
        if (!empty($profitConfig['config_data'])) {
            try { $cfgData = json_decode($profitConfig['config_data'], true) ?: []; } catch (\Throwable $e) { $cfgData = []; }
        }
        if (isset($cfgData['price_range']) && is_array($cfgData['price_range'])) {
            $rangeMin = isset($cfgData['price_range']['min']) ? (float)$cfgData['price_range']['min'] : null;
            $rangeMax = isset($cfgData['price_range']['max']) ? (float)$cfgData['price_range']['max'] : null;
        }

        $shouldEnforce = ($configAmount > 0) || ($rangeMin !== null && $rangeMax !== null);
        $invalid = [];
        if ($shouldEnforce) {
            foreach ($prizes as $idx => $p) {
                $pPrice = 0.0;
                if (isset($p['activity_price'])) { $pPrice = (float)$p['activity_price']; }
                elseif (isset($p['price'])) { $pPrice = (float)$p['price']; }
                elseif (isset($p['original_price'])) { $pPrice = (float)$p['original_price']; }

                $ok = false;
                if (abs($pPrice - $configAmount) < $epsilon) { $ok = true; }
                elseif ($rangeMin !== null && $rangeMax !== null && $pPrice >= $rangeMin && $pPrice <= $rangeMax) { $ok = true; }

                if (!$ok) {
                    $invalid[] = [
                        'id' => $p['id'] ?? 0,
                        'name' => $p['name'] ?? '',
                        'price' => $pPrice,
                    ];
                }
            }
            if (!empty($invalid)) {
                $first = $invalid[0];
                $msg = '存在与分润配置金额不匹配的奖品：例如【' . ($first['name'] ?: ('#'.$first['id'])) . '】价格¥' . number_format($first['price'],2) . '，配置金额¥' . number_format($configAmount,2);
                if ($rangeMin !== null && $rangeMax !== null) {
                    $msg .= '（允许区间：[' . number_format($rangeMin,2) . ', ' . number_format($rangeMax,2) . ']）';
                }
                $msg .= '。不匹配数量：' . count($invalid) . '（不再阻止保存，仅记录告警）';
                \think\Log::warning($msg);
            }
        }

        Db::startTrans();
        try {
            // 此处 profitConfig 已提前读取并校验存在

            // 解析现有的配置数据（强制转为纯数组，彻底规避非法键）
            $configData = [];
            if (!empty($profitConfig['config_data'])) {
                $decoded = null;
                try {
                    $decoded = json_decode($profitConfig['config_data'], true);
                } catch (\Throwable $e) {
                    $decoded = [];
                }
                if (!is_array($decoded)) {
                    // 兼容对象/Collection
                    try { $decoded = json_decode(json_encode($decoded), true) ?: []; } catch (\Throwable $e) { $decoded = []; }
                }
                $configData = is_array($decoded) ? $decoded : [];
            }

            // 初始化奖品配置结构（必要时重建）
            if (!isset($configData['prizes']) || !is_array($configData['prizes'])) {
                $configData['prizes'] = [];
            }
            // 保护：清理非标键，避免非法偏移类型
            foreach ($configData['prizes'] as $k => $v) {
                if (!is_string($k) && !is_int($k)) {
                    unset($configData['prizes'][$k]);
                }
            }

            // 保存或删除奖品数据
            if (empty($prizes)) {
                // 如果奖品数组为空，删除该类型的奖品配置
                unset($configData['prizes'][$prizeTypeKey]);
                \think\Log::info('ProfitService::saveProfitConfigPrizes 清空奖品类型', [
                    'config_id' => $profitConfigId,
                    'prize_type' => $prizeTypeKey
                ]);
            } else {
                // 保存奖品数据，按类型区分
                // 再次确保键类型安全
                $safeKey = is_string($prizeTypeKey) ? $prizeTypeKey : strval($prizeTypeKey);

                // 先对现有配置中的供应商/商家奖品做全面清理，移除已删除或禁用的奖品，或不属于此分润配置的奖品
                $sanitizeList = function($list) use ($profitConfigId) {
                    $out = [];
                    foreach ((array)$list as $item) {
                        $pid = intval($item['id'] ?? 0);
                        if ($pid <= 0) { continue; }
                        $row = \think\Db::name('prize')->where('id', $pid)->where('status', 1)->find();
                        if (!$row) { continue; }
                        if (!empty($row['profit_config_id']) && intval($row['profit_config_id']) !== intval($profitConfigId)) { continue; }
                        $out[] = $item;
                    }
                    return $out;
                };
                if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                    $configData['prizes']['supplier']['data'] = $sanitizeList($configData['prizes']['supplier']['data']);
                }
                if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                    $configData['prizes']['merchant']['data'] = $sanitizeList($configData['prizes']['merchant']['data']);
                }

                // 对本次提交的奖品做校验：仅保留存在且启用、并且属于当前分润配置的奖品
                $inputPrizes = is_array($prizes) ? $prizes : [];
                $validPrizes = [];
                $invalidIds = [];
                foreach ($inputPrizes as $it) {
                    $pid = intval($it['id'] ?? 0);
                    if ($pid <= 0) { continue; }
                    $row = \think\Db::name('prize')->where('id', $pid)->where('status', 1)->find();
                    if (!$row) { $invalidIds[] = $pid; continue; }
                    if (!empty($row['profit_config_id']) && intval($row['profit_config_id']) !== intval($profitConfigId)) { $invalidIds[] = $pid; continue; }
                    // 合并必要字段，保证名称与价格不乱码且为最新
                    $rowActivity = isset($row['activity_price']) ? floatval($row['activity_price']) : 0.0;
                    $itActivity  = isset($it['activity_price']) ? floatval($it['activity_price']) : (isset($it['price']) ? floatval($it['price']) : 0.0);
                    // 价格补齐：优先奖品表活动价 > 输入活动价 > 分润配置抽奖金额 > 原价
                    $epsilon = 0.0001;
                    $finalActivity = $rowActivity > 0 ? $rowActivity : ($itActivity > 0 ? $itActivity : (isset($configAmount) && $configAmount > 0 ? $configAmount : (isset($row['original_price']) ? floatval($row['original_price']) : floatval($it['original_price'] ?? 0))));
                    if (isset($configAmount) && $configAmount > 0 && $finalActivity > 0 && abs($finalActivity - $configAmount) > $epsilon) {
                        \think\Log::warning('ProfitService::saveProfitConfigPrizes 活动价与配置金额不一致', [
                            'config_id' => $profitConfigId,
                            'prize_id' => $pid,
                            'final_activity_price' => $finalActivity,
                            'config_amount' => $configAmount,
                        ]);
                    }
                    $validPrizes[] = [
                        'id' => $pid,
                        'name' => (string)($row['prize_name'] ?? ($it['prize_name'] ?? ($it['name'] ?? ''))),
                        'prize_name' => (string)($row['prize_name'] ?? ($it['prize_name'] ?? ($it['name'] ?? ''))),
                        'activity_price' => $finalActivity,
                        // 保留其他字段（权重、库存、图片等）
                        'weight' => isset($it['weight']) ? floatval($it['weight']) : floatval($row['weight'] ?? 0),
                        'inventory' => intval($it['inventory'] ?? ($row['inventory'] ?? 0)),
                        'image' => (string)($row['prize_image'] ?? ($it['prize_image'] ?? ($it['image'] ?? ''))),
                        'prize_image' => (string)($row['prize_image'] ?? ($it['prize_image'] ?? ($it['image'] ?? ''))),
                        'round_quota' => intval($it['round_quota'] ?? 0),
                    ];
                }

                if (empty($validPrizes)) {
                    // 若提交的奖品全部无效，则移除该类型，避免脏数据导致后续抽奖/展示失败
                    unset($configData['prizes'][$safeKey]);
                    \think\Log::warning('ProfitService::saveProfitConfigPrizes 全部无效奖品已剔除', [
                        'config_id' => $profitConfigId,
                        'prize_type' => $safeKey,
                        'invalid_ids' => $invalidIds,
                    ]);

                    // 立即写回配置，保持一致性
                    \think\Db::name('profit_config')->where('id', $profitConfigId)->update([
                        'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE),
                        'updatetime' => time(),
                    ]);

                    restore_error_handler();
                    return [
                        'success' => true,
                        'message' => '保存成功（已剔除全部无效奖品）',
                        'data' => ['removed_invalid_ids' => $invalidIds, 'saved_count' => 0],
                    ];
                }

                $configData['prizes'][$safeKey] = [
                    'type' => $safeKey,
                    'data' => $validPrizes,
                ];

                // 写回配置
                \think\Db::name('profit_config')->where('id', $profitConfigId)->update([
                    'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE),
                    'updatetime' => time(),
                ]);

                \think\Log::info('ProfitService::saveProfitConfigPrizes 已保存并清理无效奖品', [
                    'config_id' => $profitConfigId,
                    'prize_type' => $safeKey,
                    'saved_count' => count($validPrizes),
                    'removed_invalid_ids' => $invalidIds,
                ]);

                restore_error_handler();
                return [
                    'success' => true,
                    'message' => '保存成功',
                    'data' => ['removed_invalid_ids' => $invalidIds, 'saved_count' => count($validPrizes)],
                ];
            }
            try { $cfgData = json_decode($profitConfig['config_data'], true) ?: []; } catch (\Throwable $e) { $cfgData = []; }
        } catch (\Exception $e) {
            Db::rollback();
            \think\Log::error('ProfitService::saveProfitConfigPrizes 异常', [
                'error' => $e->getMessage(),
                'config_id' => $profitConfigId,
                'prize_type' => $prizeTypeKey
            ]);
            return [
                'success' => false,
                'message' => '保存失败：' . $e->getMessage(),
                'data' => null
            ];
        }

        Db::commit();

        return [
            'success' => true,
            'message' => '保存成功',
            'data' => [
                'config_id' => $profitConfigId,
                'prize_type' => $prizeTypeKey,
                'prize_count' => count($prizes)
            ]
        ];

    }

    /**
     * 规范化奖品数组：确保必要字段存在，类型一致，并为缺失的 position 填充顺序索引。
     * @param array $prizes
     * @param string $prizeType
     * @return array
     */
    private function normalizePrizes($prizes, $prizeType)
    {
        if (!is_array($prizes)) { return []; }

        $normalized = [];
        $i = 0;
        foreach ($prizes as $p) {
            if (!is_array($p)) { continue; }

            // 基础字段清洗与类型规范
            $id = isset($p['id']) ? intval($p['id']) : 0;
            $name = isset($p['name']) ? (string)$p['name'] : (isset($p['prize_name']) ? (string)$p['prize_name'] : '');
            $image = isset($p['image']) ? (string)$p['image'] : (isset($p['prize_image']) ? (string)$p['prize_image'] : '');
            $price = isset($p['price']) ? floatval($p['price']) : (isset($p['activity_price']) ? floatval($p['activity_price']) : (isset($p['original_price']) ? floatval($p['original_price']) : 0.0));
            $position = isset($p['position']) ? intval($p['position']) : $i; // 缺失则使用顺序索引
            $probability = isset($p['probability']) ? floatval($p['probability']) : (isset($p['winning_probability']) ? floatval($p['winning_probability']) : 10.0);
            $stockQuantity = isset($p['stock_quantity']) ? intval($p['stock_quantity']) : 0;

            // 允许的字段集合（避免写入脏字段）
            $item = [
                'id' => $id,
                'name' => $name,
                'image' => $image,
                'price' => $price,
                'position' => $position,
                'probability' => $probability,
                'stock_quantity' => $stockQuantity,
                'type' => $prizeType,
            ];

            // 额外兼容字段（可选）
            if (isset($p['original_price'])) { $item['original_price'] = (string)$p['original_price']; }
            if (isset($p['activity_price'])) { $item['activity_price'] = (string)$p['activity_price']; }
            if (isset($p['selected_price_type'])) { $item['selected_price_type'] = (string)$p['selected_price_type']; }
            if (isset($p['selected_price_value'])) { $item['selected_price_value'] = $p['selected_price_value']; }

            $normalized[] = $item;
            $i++;
        }

        // 统一按 position 排序
        return \app\common\library\PrizeSortHelper::sortPrizesByPosition($normalized);
    }

    /**
     * 获取分润配置奖品（带清理）
     */
    public function getProfitConfigPrizes($profitConfigId)
    {
        if (!$profitConfigId) {
            return ['success' => false, 'message' => '分润配置ID不能为空'];
        }

        try {
            $profitConfig = Db::name('profit_config')
                ->where('id', $profitConfigId)
                ->field('id, config_name, config_data')
                ->find();

            if (!$profitConfig) {
                return ['success' => false, 'message' => '分润配置不存在'];
            }

            $configData = [];
            $allPrizes = [];

            if (!empty($profitConfig['config_data'])) {
                $configData = json_decode($profitConfig['config_data'], true);

                if (isset($configData['prizes'])) {
                    $supplierPrizes = [];
                    $merchantPrizes = [];

                    // 获取供应商奖品
                    if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                        $supplierPrizes = $configData['prizes']['supplier']['data'];
                    }

                    // 获取商家奖品
                    if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                        $merchantPrizes = $configData['prizes']['merchant']['data'];
                    }

                    // 清理无效奖品：剔除已删除/禁用或不属于当前分润配置的奖品，并同步名称/图片
                    $sanitize = function($list) use ($profitConfigId) {
                        $out = [];
                        foreach ((array)$list as $it) {
                            $pid = intval($it['id'] ?? 0);
                            if ($pid <= 0) { continue; }
                            $row = Db::name('prize')->where('id', $pid)->field('id,status,profit_config_id,prize_name,prize_image,activity_price,original_price,position')->find();
                            if (!$row) { continue; }
                            if (intval($row['status']) !== 1) { continue; }
                            if (!empty($row['profit_config_id']) && intval($row['profit_config_id']) !== intval($profitConfigId)) { continue; }
                            $out[] = [
                                'id' => $pid,
                                'name' => (string)($row['prize_name'] ?? ($it['name'] ?? '')),
                                'prize_name' => (string)($row['prize_name'] ?? ($it['prize_name'] ?? ($it['name'] ?? ''))),
                                'image' => (string)($row['prize_image'] ?? ($it['image'] ?? '')),
                                'prize_image' => (string)($row['prize_image'] ?? ($it['prize_image'] ?? ($it['image'] ?? ''))),
                                'activity_price' => isset($row['activity_price']) ? (string)$row['activity_price'] : (isset($it['activity_price']) ? (string)$it['activity_price'] : '0.00'),
                                'original_price' => isset($row['original_price']) ? (string)$row['original_price'] : (isset($it['original_price']) ? (string)$it['original_price'] : '0.00'),
                                'position' => isset($row['position']) ? intval($row['position']) : (isset($it['position']) ? intval($it['position']) : null),
                                'type' => isset($it['type']) ? $it['type'] : null,
                            ];
                        }
                        return $out;
                    };

                    $supplierPrizes = $sanitize($supplierPrizes);
                    $merchantPrizes = $sanitize($merchantPrizes);

                    // 使用统一的排序工具类合并并排序所有奖品，并保持分类结构排序
                    if (class_exists('\app\common\library\PrizeSortHelper')) {
                        $allPrizes = \app\common\library\PrizeSortHelper::mergeAndSortPrizes($supplierPrizes, $merchantPrizes);
                        $configData['prizes']['supplier']['data'] = \app\common\library\PrizeSortHelper::sortPrizesByPosition($supplierPrizes);
                        $configData['prizes']['merchant']['data'] = \app\common\library\PrizeSortHelper::sortPrizesByPosition($merchantPrizes);
                        $configData = \app\common\library\PrizeSortHelper::sortConfigPrizes($configData);
                    } else {
                        $allPrizes = array_merge($supplierPrizes, $merchantPrizes);
                    }
                }
            }

            return [
                'success' => true,
                'message' => '获取成功',
                'data' => [
                    'config_id' => $profitConfig['id'],
                    'config_name' => $profitConfig['config_name'],
                    'supplier_prizes' => isset($configData['prizes']['supplier']) ? $configData['prizes']['supplier'] : null,
                    'merchant_prizes' => isset($configData['prizes']['merchant']) ? $configData['prizes']['merchant'] : null,
                    'all_prizes' => $allPrizes
                ]
            ];

        } catch (\Exception $e) {
            \think\Log::error('获取分润配置奖品失败: ' . $e->getMessage());
            return ['success' => false, 'message' => '获取分润配置奖品失败: ' . $e->getMessage()];
        }
    }

    /**
     * 验证分润配置数据完整性
     */
    public function validateProfitConfigData($configData)
    {
        $result = ['valid' => true, 'message' => '', 'warnings' => []];

        // 检查配置数据结构
        if (!is_array($configData)) {
            return ['valid' => false, 'message' => '配置数据格式错误'];
        }

        // 检查版本兼容性
        $version = $configData['version'] ?? '1.0';
        if (!in_array($version, ['1.0', '2.0'])) {
            $result['warnings'][] = '配置版本不受支持: ' . $version;
        }

        // 检查角色配置
        if (isset($configData['roles']) && is_array($configData['roles'])) {
            $totalPercentage = 0;
            $totalAmount = 0;

            foreach ($configData['roles'] as $roleKey => $role) {
                // 检查必要字段
                if (!isset($role['amount']) || !is_numeric($role['amount'])) {
                    return ['valid' => false, 'message' => "角色 {$roleKey} 的分润金额无效"];
                }

                $totalAmount += floatval($role['amount']);

                // 检查百分比配置（如果存在）
                if (isset($role['percentage'])) {
                    $totalPercentage += floatval($role['percentage']);
                }

                // 检查层级关系
                if (isset($role['parent_role']) && $role['parent_role']) {
                    if (!isset($configData['roles'][$role['parent_role']])) {
                        $result['warnings'][] = "角色 {$roleKey} 的上级角色 {$role['parent_role']} 未配置";
                    }
                }
            }

            // 检查总百分比（如果使用百分比模式）
            if ($totalPercentage > 0 && $totalPercentage > 100) {
                return ['valid' => false, 'message' => '总分润百分比不能超过100%'];
            }

            // 检查最小金额限制
            $minAmount = $configData['validation']['min_amount'] ?? 0.01;
            if ($totalAmount < $minAmount) {
                $result['warnings'][] = '总分润金额过低，可能影响分润效果';
            }
        }

        // 检查奖品配置
        if (isset($configData['prizes']) && is_array($configData['prizes'])) {
            foreach ($configData['prizes'] as $prizeType => $prizeConfig) {
                if (!isset($prizeConfig['data']) || !is_array($prizeConfig['data'])) {
                    $result['warnings'][] = "奖品类型 {$prizeType} 的数据格式异常";
                }
            }
        }

        return $result;
    }

    /**
     * 获取分润配置统计信息
     */
    public function getProfitConfigStats($configId = null)
    {
        try {
            $where = [];
            if ($configId) {
                $where['id'] = $configId;
            }

            $configs = Db::name('profit_config')->where($where)->select();
            $stats = [
                'total_configs' => count($configs),
                'active_configs' => 0,
                'total_roles' => 0,
                'total_prizes' => 0,
                'config_details' => []
            ];

            foreach ($configs as $config) {
                $configData = json_decode($config['config_data'], true);
                if (!is_array($configData)) {
                    continue;
                }

                if ($config['status'] == 1) {
                    $stats['active_configs']++;
                }

                $roleCount = isset($configData['roles']) ? count($configData['roles']) : 0;
                $prizeCount = 0;

                if (isset($configData['prizes'])) {
                    foreach ($configData['prizes'] as $prizeType => $prizeConfig) {
                        if (isset($prizeConfig['data']) && is_array($prizeConfig['data'])) {
                            $prizeCount += count($prizeConfig['data']);
                        }
                    }
                }

                $stats['total_roles'] += $roleCount;
                $stats['total_prizes'] += $prizeCount;

                $stats['config_details'][] = [
                    'id' => $config['id'],
                    'name' => $config['config_name'],
                    'status' => $config['status'],
                    'role_count' => $roleCount,
                    'prize_count' => $prizeCount,
                    'lottery_amount' => $config['lottery_amount']
                ];
            }

            return ['success' => true, 'data' => $stats];

        } catch (\Exception $e) {
            \think\Log::error('获取分润配置统计失败: ' . $e->getMessage());
            return ['success' => false, 'message' => '获取统计信息失败'];
        }
    }
}