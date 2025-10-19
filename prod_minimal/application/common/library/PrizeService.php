<?php

namespace app\common\library;

use think\Db;
use think\Exception;
use app\admin\model\AuthGroup;
use app\admin\model\AuthGroupAccess;
use app\admin\model\Prize;
use app\admin\model\Admin;
use app\admin\model\Order;

/**
 * 奖品服务类
 * 处理奖品相关的业务逻辑
 */
class PrizeService
{
    /**
     * 获取奖品列表
     * @param array $params 查询参数
     * @param int $userId 当前用户ID
     * @return array
     */
    public function getPrizeList($params, $userId)
    {
        // 添加详细调试日志
        error_log("=== PrizeService getPrizeList Debug ===");
        error_log("Input params: " . json_encode($params, JSON_UNESCAPED_UNICODE));
        error_log("Input userId: " . $userId);
        
        $model = new Prize();
        
        // 调试：记录用户ID和权限检查结果
        $isAdmin = $this->isAdmin($userId);
        $isSupplier = $this->isSupplier($userId);
        $isMerchant = $this->isMerchant($userId);
        
        error_log("User permissions - Admin: " . ($isAdmin ? 'true' : 'false') . 
                 ", Supplier: " . ($isSupplier ? 'true' : 'false') . 
                 ", Merchant: " . ($isMerchant ? 'true' : 'false'));
        
        // 写入调试日志
        \think\Log::write("用户ID: {$userId}, 是否管理员: " . ($isAdmin ? '是' : '否') . 
                         ", 是否供应商: " . ($isSupplier ? '是' : '否') . 
                         ", 是否商家: " . ($isMerchant ? '是' : '否'), 'debug');
        
        // 构建查询条件
        error_log("Building where conditions...");
        $where = $this->buildWhereConditions($params, true);
        
        // 调试：记录查询条件
        error_log("Built where conditions: " . json_encode($where, JSON_UNESCAPED_UNICODE));
        \think\Log::write("构建的查询条件: " . json_encode($where), 'debug');
        
        // 分页参数
        $page = isset($params['page']) ? intval($params['page']) : 1;
        $limit = isset($params['limit']) ? intval($params['limit']) : 10;
        $offset = ($page - 1) * $limit;
        
        error_log("Pagination - Page: {$page}, Limit: {$limit}, Offset: {$offset}");
        
        // 排序 - 添加表别名前缀
        $sort = isset($params['sort']) ? $params['sort'] : 'id';
        $order = isset($params['order']) ? $params['order'] : 'desc';
        
        // 为排序字段添加表别名前缀（如果不是已经包含别名的字段）
        if (strpos($sort, '.') === false) {
            $sort = 'p.' . $sort;
        }
        
        error_log("Sorting - Sort: {$sort}, Order: {$order}");
        
        // 先计算总数 - 使用单独的模型实例避免JOIN影响
        error_log("Calculating total count...");
        $countModel = new Prize();
        
        // 为计算总数创建不带表别名的where条件
        $countWhere = $this->buildWhereConditions($params, false);
        error_log("Count where conditions: " . json_encode($countWhere, JSON_UNESCAPED_UNICODE));
        
        // 应用权限过滤（不使用表别名）
        $this->applyUserPermissionFilter($countModel, $userId, false, $params);
        
        // 逐个应用where条件
        foreach ($countWhere as $condition) {
            $countModel->where($condition[0], $condition[1], $condition[2]);
        }
        
        $total = $countModel->count();
        error_log("Total count: {$total}");
        
        // 查询数据 - 先设置别名，再应用权限过滤
        error_log("Executing database query...");
        $model->alias('p');
        
        // 权限过滤 - 在设置别名后应用，使用表别名
        error_log("Applying user permission filter with table alias...");
        $this->applyUserPermissionFilter($model, $userId, true, $params);
        
        // 逐个应用where条件到主查询
        foreach ($where as $condition) {
            $model->where($condition[0], $condition[1], $condition[2]);
        }
        
        $list = $model
            ->field('p.*, 
                     su.nickname as supplier_user_text, su.username as supplier_username,
                     mu.nickname as merchant_user_text, mu.username as merchant_username,
                     pc.config_name as price_pool_name, pc.lottery_amount as price_pool_amount,
                     CONCAT("￥", FORMAT(p.original_price, 2)) as original_price_text,
                     CONCAT("￥", FORMAT(p.activity_price, 2)) as activity_price_text')
            ->join('fa_admin su', 'p.supplier_user_id = su.id', 'LEFT')
            ->join('fa_admin mu', 'p.merchant_user_id = mu.id', 'LEFT')
            ->join('fa_profit_config pc', 'p.price_pool = pc.id', 'LEFT')
            ->order($sort, $order)
            ->limit($offset, $limit)
            ->select();
            
        // 处理价格池显示名称
        foreach ($list as &$item) {
            if (empty($item['price_pool_name'])) {
                $item['price_pool_name'] = '待分类';
                $item['price_pool_display'] = '待分类';
            } else {
                $item['price_pool_display'] = $item['price_pool_name'] . ' (￥' . number_format($item['price_pool_amount'], 2) . ')';
            }
        }
        
        // 调试：记录查询结果和SQL
        error_log("Query results - Total: {$total}, Rows count: " . count($list));
        error_log("Last SQL: " . $model->getLastSql());
        
        // 记录每个奖品的详细信息
        foreach ($list as $index => $prize) {
            error_log("Prize {$index}: " . json_encode([
                'id' => $prize->id,
                'prize_name' => $prize->prize_name,
                'supplier_user_id' => $prize->supplier_user_id ?? 'null',
                'merchant_user_id' => $prize->merchant_user_id ?? 'null',
                'status' => $prize->status ?? 'null'
            ], JSON_UNESCAPED_UNICODE));
        }
        
        \think\Log::write("查询到的奖品数量: {$total}", 'debug');
        \think\Log::write("最终执行的SQL: " . $model->getLastSql(), 'debug');
        
        $result = [
            'code' => 1,
            'msg' => '获取成功',
            'data' => [
                'total' => $total,
                'rows' => $list  // 直接返回数组
            ]
        ];
        
        error_log("Final result: " . json_encode($result, JSON_UNESCAPED_UNICODE));
        error_log("=== End PrizeService getPrizeList Debug ===");
        
        return $result;
    }
    
    /**
     * 添加奖品
     * @param array $params 奖品数据
     * @param int $userId 当前用户ID
     * @return array
     */
    public function addPrize($params, $userId)
    {
        // 数据验证
        $this->validatePrizeData($params);
        
        // 设置用户权限相关字段
        $this->setUserPermissionFields($params, $userId);
        
        // 设置默认值
        $params['createtime'] = time();
        $params['updatetime'] = time();

        // 禁止在奖品中引用系统兜底图片目录（仅设备编辑允许调用）
        if (isset($params['prize_image'])) {
            $img = (string)$params['prize_image'];
            if ($this->isFallbackAssetPath($img)) {
                throw new Exception('系统兜底图片仅允许在设备编辑中调用');
            }
        }

        // 兜底：确保 price_pool / profit_config_id 不为 NULL（线上 DB 可能 NOT NULL）
        if (!isset($params['price_pool']) || $params['price_pool'] === null) {
            if (isset($params['activity_price'])) {
                $poolId = \app\common\service\PricePoolService::assignPricePool($params['activity_price']);
                $params['price_pool'] = $poolId ?: 0;
            } else {
                $params['price_pool'] = 0;
            }
        }
        if (!isset($params['profit_config_id']) || $params['profit_config_id'] === null) {
            $params['profit_config_id'] = $params['price_pool'];
        }
        
        Db::startTrans();
        try {
            $model = new Prize();
            $result = $model->allowField(true)->save($params);
            
            if (!$result) {
                throw new Exception('添加奖品失败');
            }
            
            // 获取新创建的奖品ID
            $newPrizeId = $model->id;
            
            // 自动同步到分润配置的config_data中
            if (isset($params['profit_config_id']) && $params['profit_config_id'] > 0) {
                $this->syncPrizeToConfig($newPrizeId, $params['profit_config_id'], $userId);
            }
            
            Db::commit();
            return ['code' => 1, 'msg' => '添加成功', 'data' => null];
        } catch (\Exception $e) {
            Db::rollback();
            throw new Exception('添加奖品失败：' . $e->getMessage());
        }
    }
    
    /**
     * 更新奖品
     * @param int $id 奖品ID
     * @param array $params 更新数据
     * @param int $userId 当前用户ID
     * @return array
     */
    public function updatePrize($id, $params, $userId)
    {
        $model = Prize::get($id);
        if (!$model) {
            throw new Exception('奖品不存在');
        }
        
        // 权限检查
        if (!$this->canEditPrize($model, $userId)) {
            throw new Exception('无权限编辑此奖品');
        }
        
        // 兜底测试奖品锁定：不可修改价格与价池
        try {
            $isFallback = $this->isFallbackConfigId((int)$model->profit_config_id);
            $isTestPrize = preg_match('/^测试奖品([1-9]|1[0-6])$/u', (string)$model->prize_name) === 1;
            if ($isFallback && $isTestPrize) {
                if (isset($params['activity_price']) || isset($params['original_price']) || isset($params['profit_config_id']) || isset($params['price_pool'])) {
                    throw new Exception('系统兜底测试奖品禁止修改价格与价池');
                }
            }
        } catch (\Throwable $e) {
            // 如果是保护异常，直接抛出
            if (strpos($e->getMessage(), '兜底') !== false || strpos($e->getMessage(), '测试奖品') !== false || strpos($e->getMessage(), '不可删除') !== false) {
                throw $e;
            }
            // 其他异常忽略，避免影响非兜底场景
        }
        
        // 放宽：允许在奖品编辑中使用兜底图片路径
        if (isset($params['prize_image'])) {
            $img = (string)$params['prize_image'];
        }
        
        // 禁止在兜底分润模板下新增任何奖品
        if (isset($params['profit_config_id']) && $this->isFallbackConfigId((int)$params['profit_config_id'])) {
            throw new Exception('系统默认分润模板不可新增奖品');
        }
        
        // 数据验证
        $this->validatePrizeData($params, $id);
        
        // 过滤不允许修改的字段
        $this->filterUpdateFields($params, $userId);
        
        // 规范化概率取值，避免越界（数据库类型限制导致的 22003 错误）
        if (isset($params['stock_probability'])) {
            $params['stock_probability'] = $this->normalizeProbability($params['stock_probability']);
        }
        if (isset($params['random_probability'])) {
            $params['random_probability'] = $this->normalizeProbability($params['random_probability']);
        }

        $params['updatetime'] = time();
        
        // 记录更新前的分润配置ID（用于更新后比较与同步）
        $oldConfigId = intval($model->profit_config_id);

        Db::startTrans();
        try {
            $result = $model->allowField(true)->save($params);
            
            if ($result === false) {
                throw new Exception('更新奖品失败');
            }
            
            // 如果分润配置ID发生变化，需要同步更新配置数据
            $newConfigId = isset($params['profit_config_id']) ? intval($params['profit_config_id']) : $oldConfigId;
            
            if ($oldConfigId != $newConfigId) {
                // 从旧配置中移除
                if ($oldConfigId > 0) {
                    $this->removePrizeFromConfig($id, $oldConfigId);
                }
                // 添加到新配置中
                if ($newConfigId > 0) {
                    $this->syncPrizeToConfig($id, $newConfigId, $userId);
                }
            } else if ($newConfigId > 0) {
                // 配置ID未变化，但可能奖品信息有更新，需要同步更新配置数据
                $this->updatePrizeInConfig($id, $newConfigId);
            }
            
            Db::commit();
            
            // 更新后立即触发自动一致性检查，确保分润配置与奖品同步
            try {
                $newConfigIdLocal = isset($params['profit_config_id']) ? intval($params['profit_config_id']) : $oldConfigId;
                if ($newConfigIdLocal > 0) {
                    \app\common\library\DataConsistencyService::autoCheckAfterPrizeOperation(intval($id), $newConfigIdLocal);
                }
            } catch (\Throwable $ce) {
                \think\Log::warning('更新后自动一致性检查失败: ' . $ce->getMessage(), ['prize_id' => intval($id)]);
            }
            
            return ['code' => 1, 'msg' => '更新成功', 'data' => null];
        } catch (\Exception $e) {
            Db::rollback();
            throw new Exception('更新奖品失败：' . $e->getMessage());
        }
    }

    /**
     * 规范化概率值：保留两位小数并限制在 0.01 - 100 区间（数值）
     * @param mixed $value
     * @return float|null
     */
    private function normalizeProbability($value)
    {
        if ($value === null || $value === '') {
            return null;
        }
        $v = floatval($value);
        if ($v < 0.01) $v = 0.01;
        if ($v > 100) $v = 100;
        return round($v, 2);
    }
    
    /**
     * 删除奖品
     * @param int $id 奖品ID
     * @param int $userId 当前用户ID
     * @return array
     */
    public function deletePrize($id, $userId)
    {
        $model = Prize::get($id);
        if (!$model) {
            throw new Exception('奖品不存在');
        }
        
        // 权限检查
        if (!$this->canEditPrize($model, $userId)) {
            throw new Exception('无权限删除此奖品');
        }

        // 硬性保护：配置ID为26的奖品禁止删除（演示/系统保护）
        try {
            if (intval($model->profit_config_id) === 26) {
                throw new Exception('配置ID为26的奖品不可删除');
            }
        } catch (\Throwable $e) {
            // 明确的保护异常直接抛出
            if (strpos($e->getMessage(), '不可删除') !== false) {
                throw $e;
            }
        }
        
        // 兜底设备默认奖品锁定：只有真正的系统测试奖品不可删除
        try {
            $isFallbackConfig = $this->isFallbackConfigId((int)$model->profit_config_id);
            $isTestPrize = preg_match('/^测试奖品([1-9]|1[0-6])$/u', (string)$model->prize_name) === 1;
            
            // 只有同时满足兜底配置且是测试奖品命名的才不可删除
            if ($isFallbackConfig && $isTestPrize) {
                throw new Exception('系统兜底测试奖品不可删除');
            }
        } catch (\Throwable $e) {
            // 如果是保护异常，直接抛出
            if (strpos($e->getMessage(), '兜底') !== false || strpos($e->getMessage(), '测试奖品') !== false || strpos($e->getMessage(), '不可删除') !== false) {
                throw $e;
            }
            // 其他异常忽略，避免影响非兜底场景
        }
        
        // 检查是否有关联订单
        $orderCount = Order::where('prize_id', $id)->count();
        if ($orderCount > 0) {
            throw new Exception('该奖品已有订单记录，无法删除');
        }
        
        // 新增：设备绑定与分润配置引用检查（已上设备的奖品禁止删除）
        try {
            $pid = intval($id);
            // 先用 LIKE 预筛，减少解析量（兼容有空格的场景）
            $candidateConfigs = Db::name('profit_config')
                ->field('id, config_name, config_data')
                ->where(function($q) use ($pid) {
                    $q->where('config_data', 'like', '%"id":' . $pid . '%')
                      ->whereOr('config_data', 'like', '%"id": ' . $pid . '%');
                })
                ->select();

            $blockedConfigIds = [];
            $blockedDeviceCodes = [];
            foreach ($candidateConfigs as $cfg) {
                $cfgId = intval($cfg['id']);
                $data = [];
                try { $data = json_decode($cfg['config_data'], true) ?: []; } catch (\Throwable $e) { $data = []; }
                $found = false;
                if (isset($data['prizes'])) {
                    foreach (['supplier','merchant'] as $t) {
                        if (isset($data['prizes'][$t]['data']) && is_array($data['prizes'][$t]['data'])) {
                            foreach ($data['prizes'][$t]['data'] as $item) {
                                if (intval($item['id'] ?? 0) === $pid) { $found = true; break 2; }
                            }
                        }
                    }
                }
                if ($found) {
                    // 检查设备挂载该配置
                    $devices = Db::name('device')
                        ->where('profit_config_id', $cfgId)
                        ->field('id, device_code')
                        ->limit(5)
                        ->select();
                    if ($devices && count($devices) > 0) {
                        $blockedConfigIds[] = $cfgId;
                        foreach ($devices as $dv) {
                            $blockedDeviceCodes[] = isset($dv['device_code']) && $dv['device_code'] !== '' ? $dv['device_code'] : ('#' . intval($dv['id'] ?? 0));
                        }
                    }
                }
            }
            if (!empty($blockedConfigIds)) {
                $sampleDevices = implode(',', array_slice($blockedDeviceCodes, 0, 5));
                throw new Exception('该奖品已配置到分润方案（ID：' . implode(',', $blockedConfigIds) . '）并被设备使用，禁止删除。示例设备：' . $sampleDevices);
            }
        } catch (\Throwable $e) {
            // 解析或查询异常不影响非绑定场景，但保留安全：若异常明确表示在设备中使用则阻断
            if (stripos($e->getMessage(), '禁止删除') !== false) { throw $e; }
        }

        Db::startTrans();
        try {
            $result = $model->delete();

            if (!$result) {
                throw new Exception('删除奖品失败');
            }

            Db::commit();
            
            // 删除后触发自动一致性检查，按历史配置ID重建
            try {
                $configIdLocal = intval($model->profit_config_id);
                if ($configIdLocal > 0) {
                    \app\common\library\DataConsistencyService::autoCheckAfterPrizeOperation(intval($id), $configIdLocal);
                }
            } catch (\Throwable $ce) {
                \think\Log::warning('删除后自动一致性检查失败: ' . $ce->getMessage(), ['prize_id' => intval($id)]);
            }
            
            return ['code' => 1, 'msg' => '删除成功', 'data' => null];
        } catch (\Exception $e) {
            Db::rollback();
            throw new Exception('删除奖品失败：' . $e->getMessage());
        }
    }
    
    /**
     * 获取选择页面数据
     * @param array $params 查询参数
     * @param int $userId 当前用户ID
     * @return array
     */
    public function getSelectPageData($params, $userId)
    {
        $model = new Prize();
        
        // 权限过滤
        $this->applyUserPermissionFilter($model, $userId, false, $params);
        
        // 构建查询条件
        $where = $this->buildWhereConditions($params, false);
        
        // 关键字搜索
        if (isset($params['q']) && !empty($params['q'])) {
            $where[] = ['prize_name', 'like', '%' . $params['q'] . '%'];
        }
        
        $list = $model->where($where)
            ->field('id,prize_name,original_price,activity_price,supplier')
            ->order('id desc')
            ->limit(20)
            ->select();
            
        $result = [];
        foreach ($list as $item) {
            $result[] = [
                'id' => $item->id,
                'name' => $item->prize_name,
                'original_price' => $item->original_price,
                'activity_price' => $item->activity_price,
                'supplier' => $item->supplier
            ];
        }
        
        return [
            'code' => 1,
            'msg' => '获取成功',
            'data' => ['list' => $result]
        ];
    }
    
    /**
     * 获取供应商产品使用情况
     * @param array $params 请求参数
     * @return array
     */
    public function getSupplierProductUsage($params = [])
    {
        try {
            $page = isset($params['page']) ? intval($params['page']) : 1;
            $limit = isset($params['limit']) ? intval($params['limit']) : 10;
            $offset = ($page - 1) * $limit;
            
            // 构建查询条件
            $where = [];
            
            // 如果是供应商用户，只能查看自己的产品
            if ($this->isSupplier($this->getCurrentUserId())) {
                $where['supplier_user_id'] = $this->getCurrentUserId();
            }
            
            // 搜索条件
            if (!empty($params['search'])) {
                $search = $params['search'];
                if (isset($search['prize_name']) && $search['prize_name'] !== '') {
                    $where['prize_name'] = ['like', '%' . $search['prize_name'] . '%'];
                }
                if (isset($search['original_price']) && $search['original_price'] !== '') {
                    $priceRange = explode(' - ', $search['original_price']);
                    if (count($priceRange) == 2) {
                        $where['original_price'] = ['between', [$priceRange[0], $priceRange[1]]];
                    }
                }
                if (isset($search['activity_price']) && $search['activity_price'] !== '') {
                    $priceRange = explode(' - ', $search['activity_price']);
                    if (count($priceRange) == 2) {
                        $where['activity_price'] = ['between', [$priceRange[0], $priceRange[1]]];
                    }
                }
            }
            
            // 排序
            $sort = isset($params['sort']) ? $params['sort'] : 'prize_id';
            $order = isset($params['order']) ? $params['order'] : 'desc';
            
            // 获取奖品列表
            $prizeModel = new \app\admin\model\Prize();
            $total = $prizeModel->where($where)->count();
            $list = $prizeModel->where($where)
                ->order($sort . ' ' . $order)
                ->limit($offset, $limit)
                ->select();
            
            $rows = [];
            foreach ($list as $prize) {
                // 获取使用该奖品的商家
                $merchants = $prize->getUsedByMerchants();
                
                $row = [
                    'prize_id' => $prize->id,
                    'prize_name' => $prize->prize_name,
                    'original_price' => $prize->original_price,
                    'activity_price' => $prize->activity_price,
                    'merchant_count' => count($merchants),
                    'merchants' => $merchants
                ];
                
                $rows[] = $row;
            }
            
            return [
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'total' => $total,
                    'rows' => $rows
                ]
            ];
            
        } catch (\Exception $e) {
            return [
                'code' => 0,
                'msg' => '获取失败：' . $e->getMessage(),
                'data' => null
            ];
        }
    }
    
    /**
     * 根据价格范围筛选奖品
     * @param float $minPrice 最低价格
     * @param float $maxPrice 最高价格
     * @param int $merchantId 商家ID
     * @param int $userId 当前用户ID
     * @return array
     */
    public function filterPrizesByPriceRange($minPrice, $maxPrice, $merchantId, $userId)
    {
        $model = new Prize();
        
        $where = [];
        
        // 价格范围筛选
        if ($minPrice > 0) {
            $where[] = ['activity_price', '>=', $minPrice];
        }
        if ($maxPrice > 0) {
            $where[] = ['activity_price', '<=', $maxPrice];
        }
        
        // 商家只能看到可用的奖品
        if ($this->isMerchant($userId)) {
            // 与数据库实际状态枚举保持一致：1=启用，0=禁用
            $where[] = ['status', '=', 1];
        }
        
        $list = $model->where($where)
            ->field('id,prize_name,original_price,activity_price,supplier,prize_image')
            ->order('activity_price asc')
            ->select();
            
        return [
            'code' => 1,
            'msg' => '筛选成功',
            'data' => $list
        ];
    }

    /**
     * 获取供应商用户列表
     * @return array
     */
    public function getSupplierUsers()
    {
        try {
            $adminModel = new Admin();
            $supplierIds = $adminModel->getSupplierUserIds();
            return $adminModel->getUsersByIds($supplierIds);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * 获取实体商家用户列表
     * @return array
     */
    public function getMerchantUsers()
    {
        try {
            $adminModel = new Admin();
            $merchantIds = $adminModel->getMerchantUserIds();
            return $adminModel->getUsersByIds($merchantIds);
        } catch (\Exception $e) {
            return [];
        }
    }

    /**
     * 检查用户是否可以编辑奖品
     * @param Prize $prize 奖品模型
     * @param int $userId 用户ID
     * @return bool
     */
    public function canEditPrize($prize, $userId)
    {
        return \app\common\library\PermissionService::canEditPrize($prize, $userId);
    }

    /**
     * 检查用户是否为奖品供应商
     * @param int $userId 用户ID
     * @return bool
     */
    public function isSupplier($userId)
    {
        return PermissionService::isSupplier($userId);
    }

    /**
     * 检查用户是否为实体商家
     * @param int $userId 用户ID
     * @return bool
     */
    public function isMerchant($userId)
    {
        return PermissionService::isMerchant($userId);
    }

    /**
     * 应用用户权限过滤
     * @param Prize $model 奖品模型
     * @param int $userId 用户ID
     * @param bool $useTableAlias 是否使用表别名
     * @param array $params 查询参数
     */
    private function applyUserPermissionFilter($model, $userId, $useTableAlias = false, $params = [])
    {
        // 如果是系统管理员，不应用任何权限过滤
        if ($this->isAdmin($userId)) {
            return;
        }

        $isSupplier = $this->isSupplier($userId);
        $isMerchant = $this->isMerchant($userId);

        // 根据是否使用表别名来决定字段名
        $merchantField = $useTableAlias ? 'p.merchant_user_id' : 'merchant_user_id';
        $supplierField = $useTableAlias ? 'p.supplier_user_id' : 'supplier_user_id';
        $statusField = $useTableAlias ? 'p.status' : 'status';

        // 动态检查 prize 表是否存在相关字段，避免引用不存在字段导致 SQL 异常
        $fields = [];
        try {
            $fields = \think\Db::name('prize')->getTableFields();
        } catch (\Throwable $e) {
            $fields = [];
        }
        $hasMerchant = empty($fields) || in_array('merchant_user_id', $fields);
        $hasSupplier = empty($fields) || in_array('supplier_user_id', $fields);
        $hasStatus   = empty($fields) || in_array('status', $fields);

        // 检查是否是特定的筛选请求
        $merchantOnly = isset($params['merchant_only']) && $params['merchant_only'] == '1';
        $supplierOnly = isset($params['supplier_only']) && $params['supplier_only'] == '1';

        if ($merchantOnly) {
            // "我的奖品"：只显示当前用户作为商家的产品
            if ($isMerchant && $hasMerchant) {
                $model->where($merchantField, $userId);
            } elseif (!$isMerchant) {
                // 非商家用户无法查看商家奖品
                $model->where('1', '=', '0'); // 返回空结果
            }
            // 如果表里没有 merchant 字段，则不添加条件，避免异常
        } elseif ($supplierOnly) {
            // 供应商产品池：
            // - 供应商用户：只看自己的供应商产品
            // - 实体商家/其他角色：查看所有启用的供应商公开产品
            if ($isSupplier) {
                if ($hasSupplier) {
                    $model->where($supplierField, $userId);
                }
            } else {
                // 商家或其他角色：显示 supplier_user_id > 0 的公开产品，并且状态为启用（如有）
                if ($hasSupplier) {
                    $model->where($supplierField, '>', 0);
                }
                if ($hasStatus) {
                    $model->where($statusField, 'in', ['normal', 1]);
                }
            }
            // 如果缺少 supplier/status 字段，则相应条件会被安全跳过
        } else {
            // 默认权限逻辑：根据用户角色显示相应的奖品
            if ($isMerchant && $isSupplier) {
                // 多角色账户：看到所有启用的供应商公开产品 + 自己的商家产品
                if ($hasMerchant && $hasSupplier && $hasStatus) {
                    $model->where(function($query) use ($userId, $merchantField, $supplierField, $statusField) {
                        $query->where($merchantField, $userId)
                              ->whereOr(function($subQuery) use ($supplierField, $statusField) {
                                  // 供应商公开产品：supplier_user_id > 0 且状态为启用
                                  $subQuery->where($supplierField, '>', 0)
                                          ->where($statusField, 'in', ['normal', 1]);
                              });
                    });
                } elseif ($hasMerchant) {
                    // 仅能保证商家自有产品条件
                    $model->where($merchantField, $userId);
                } elseif ($hasSupplier) {
                    // 退化为仅展示供应商公开产品（若有 status 字段则加状态）
                    $model->where($supplierField, '>', 0);
                    if ($hasStatus) {
                        $model->where($statusField, 'in', ['normal', 1]);
                    }
                }
            } elseif ($isMerchant) {
                // 商家：看到所有启用的供应商公开产品 + 自己的商家产品
                if ($hasMerchant) {
                    $model->where($merchantField, $userId);
                }
                if ($hasSupplier) {
                    $model->whereOr(function($subQuery) use ($supplierField, $statusField, $hasStatus) {
                        $subQuery->where($supplierField, '>', 0);
                        if ($hasStatus) {
                            $subQuery->where($statusField, 'in', ['normal', 1]);
                        }
                    });
                }
            } elseif ($isSupplier) {
                // 供应商：仅看到自己的供应商产品
                if ($hasSupplier) {
                    $model->where($supplierField, $userId);
                }
            } else {
                // 其他角色：仅可见启用的供应商公开产品
                if ($hasSupplier) {
                    $model->where($supplierField, '>', 0);
                }
                if ($hasStatus) {
                    // 兼容枚举字符串与数字状态：normal 或 1 视为启用
                    $model->where($statusField, 'in', ['normal', 1]);
                }
            }
        }
    }
    
    /**
     * 构建查询条件
     * @param array $params 查询参数
     * @param bool $useTableAlias 是否使用表别名
     * @return array
     */
    private function buildWhereConditions($params, $useTableAlias = true)
    {
        $where = [];
        
        // 安全：获取一次 prize 表字段，避免引用不存在字段导致SQL异常
        $fields = [];
        try {
            $fields = \think\Db::name('prize')->getTableFields();
        } catch (\Throwable $e) {
            // 获取失败则保持为空数组，后续仅构建通用字段条件
            $fields = [];
        }
        
        // 基础字段搜索
        $searchFields = ['id', 'supplier', 'prize_name', 'status', 'supplier_user_id', 'merchant_user_id'];
        foreach ($searchFields as $field) {
            // 仅当表中含有该字段时才构建条件
            if (isset($params[$field]) && $params[$field] !== '' && (empty($fields) || in_array($field, $fields))) {
                $fieldWithAlias = $useTableAlias ? 'p.' . $field : $field;
                if ($field == 'prize_name' || $field == 'supplier') {
                    $where[] = [$fieldWithAlias, 'like', '%' . $params[$field] . '%'];
                } else {
                    $where[] = [$fieldWithAlias, '=', $params[$field]];
                }
            }
        }
        
        // 价格范围搜索
        if (empty($fields) || in_array('activity_price', $fields)) {
            $priceField = $useTableAlias ? 'p.activity_price' : 'activity_price';
            if (isset($params['min_price']) && $params['min_price'] !== '') {
                $where[] = [$priceField, '>=', $params['min_price']];
            }
            if (isset($params['max_price']) && $params['max_price'] !== '') {
                $where[] = [$priceField, '<=', $params['max_price']];
            }
        }
        
        // 商家奖池过滤：只显示有merchant_user_id的奖品
        if (isset($params['merchant_only']) && $params['merchant_only'] == '1') {
            if (empty($fields) || in_array('merchant_user_id', $fields)) {
                $merchantField = $useTableAlias ? 'p.merchant_user_id' : 'merchant_user_id';
                $where[] = [$merchantField, '>', 0];
            }
        }
        
        // 供应商奖池过滤：只显示有supplier_user_id的奖品
        if (isset($params['supplier_only']) && $params['supplier_only'] == '1') {
            if (empty($fields) || in_array('supplier_user_id', $fields)) {
                $supplierField = $useTableAlias ? 'p.supplier_user_id' : 'supplier_user_id';
                $where[] = [$supplierField, '>', 0];
            }
        }
        
        // 分润配置筛选：根据profit_config_id筛选产品
        if (isset($params['profit_config_id']) && $params['profit_config_id'] !== '' && is_numeric($params['profit_config_id'])) {
            if (empty($fields) || in_array('profit_config_id', $fields)) {
                $profitConfigField = $useTableAlias ? 'p.profit_config_id' : 'profit_config_id';
                $where[] = [$profitConfigField, '=', intval($params['profit_config_id'])];
            }
        }
        
        // 基础过滤：仅展示正常且未删除的奖品
        // status = 1
        if (empty($fields) || in_array('status', $fields)) {
            $statusField = $useTableAlias ? 'p.status' : 'status';
            $where[] = [$statusField, '=', 1];
        }
        // deletetime IS NULL 或等于0
        if (empty($fields) || in_array('deletetime', $fields)) {
            $deleteTimeField = $useTableAlias ? 'p.deletetime' : 'deletetime';
            $where[] = [$deleteTimeField, 'in', [0, null]];
        }
        
        return $where;
    }
    
    /**
     * 验证奖品数据
     * @param array $params 奖品数据
     * @param int $id 奖品ID（编辑时使用）
     */
    private function validatePrizeData($params, $id = null)
    {
        // 必填字段验证
        $requiredFields = ['prize_name', 'original_price', 'activity_price'];
        foreach ($requiredFields as $field) {
            if (!isset($params[$field]) || $params[$field] === '') {
                throw new Exception($field . '不能为空');
            }
        }
        
        // 价格验证
        if ($params['original_price'] < 0 || $params['activity_price'] < 0) {
            throw new Exception('价格不能为负数');
        }
        
        if ($params['activity_price'] > $params['original_price']) {
            throw new Exception('活动价格不能高于原始价格');
        }

        // 概率字段验证（数值范围 0.01 - 100）
        if (isset($params['stock_probability']) && $params['stock_probability'] !== '') {
            if (!is_numeric($params['stock_probability'])) {
                throw new Exception('库存概率必须是数字');
            }
            $sp = floatval($params['stock_probability']);
            if ($sp < 0.01 || $sp > 100) {
                throw new Exception('库存概率必须在0.01-100之间');
            }
        }
        if (isset($params['random_probability']) && $params['random_probability'] !== '') {
            if (!is_numeric($params['random_probability'])) {
                throw new Exception('随机概率必须是数字');
            }
            $rp = floatval($params['random_probability']);
            if ($rp < 0.01 || $rp > 100) {
                throw new Exception('随机概率必须在0.01-100之间');
            }
        }
    }
    
    /**
     * 设置用户权限相关字段
     * @param array &$params 奖品数据
     * @param int $userId 用户ID
     */
    private function setUserPermissionFields(&$params, $userId)
    {
        // 管理员不强制设置归属，尊重表单提交
        if ($this->isAdmin($userId)) {
            // 清理不需要的辅助字段
            if (isset($params['role_context'])) unset($params['role_context']);
            return;
        }
        
        $isSupplier = $this->isSupplier($userId);
        $isMerchant = $this->isMerchant($userId);
        
        if ($isSupplier && $isMerchant) {
            // 多角色：根据选择的发布身份设置归属字段
            $context = isset($params['role_context']) ? $params['role_context'] : 'supplier';
            if ($context === 'merchant') {
                $params['merchant_user_id'] = $userId;
                unset($params['supplier_user_id']);
            } else {
                $params['supplier_user_id'] = $userId;
                unset($params['merchant_user_id']);
            }
        } elseif ($isSupplier) {
            $params['supplier_user_id'] = $userId;
            unset($params['merchant_user_id']);
        } elseif ($isMerchant) {
            $params['merchant_user_id'] = $userId;
            unset($params['supplier_user_id']);
        }
        
        // 清理不需要的辅助字段
        if (isset($params['role_context'])) unset($params['role_context']);
    }
    
    /**
     * 过滤更新字段
     * @param array &$params 更新数据
     * @param int $userId 用户ID
     */
    private function filterUpdateFields(&$params, $userId)
    {
        // 供应商不能修改supplier_user_id
        if ($this->isSupplier($userId)) {
            unset($params['supplier_user_id']);
        }
        
        // 商家不能修改merchant_user_id
        if ($this->isMerchant($userId)) {
            unset($params['merchant_user_id']);
        }
        
        // 多角色情况下（同时具备两种身份），同样不允许直接修改归属字段
        if (!$this->isAdmin($userId)) {
            unset($params['supplier_user_id']);
            unset($params['merchant_user_id']);
        }
    }
    
    /**
     * 检查用户是否为管理员
     * @param int $userId 用户ID
     * @return bool
     */
    private function isAdmin($userId)
    {
        return PermissionService::isAdmin($userId);
    }
    
    /**
     * 获取当前用户ID
     * @return int
     */
    private function getCurrentUserId()
    {
        // 首选从 Session 获取，避免动态属性导致的IDE告警
        $sessionUserId = session('admin.id');
        if ($sessionUserId) {
            return (int)$sessionUserId;
        }
        
        // 备用方案：通过 Auth 获取当前用户信息，然后取 id
        if (class_exists('\\app\\admin\\library\\Auth')) {
            $auth = \app\admin\library\Auth::instance();
            if (method_exists($auth, 'getUserInfo')) {
                $info = call_user_func([$auth, 'getUserInfo']);
                if (is_array($info) && isset($info['id'])) {
                    return (int)$info['id'];
                }
            }
            // 兼容可能的获取ID方法，避免访问未定义的动态属性导致IDE告警
            foreach (['getId','getUserId'] as $m) {
                if (method_exists($auth, $m)) {
                    $sid = (int)call_user_func([$auth, $m]);
                    if ($sid > 0) {
                        return $sid;
                    }
                }
            }
            // 最后回退：尝试从 Session 读取 id
            $sid = session('admin.id');
            if ($sid) {
                return (int)$sid;
            }
        }
        
        // 进一步回退：前台通用 Auth（存在 getUserinfo 方法，注意大小写）
        if (class_exists('\\app\\common\\library\\Auth')) {
            try {
                $uAuth = \app\common\library\Auth::instance();
                if (method_exists($uAuth, 'getUserinfo')) {
                    $info = $uAuth->getUserinfo();
                    if (is_array($info) && isset($info['id'])) {
                        return (int)$info['id'];
                    }
                }
            } catch (\Throwable $e) {
                // 忽略前台 Auth 的异常
            }
        }
        
        return 0;
    }

    /**
     * 获取价格池配置列表
     * @return array
     */
    public function getPricePoolConfigs()
    {
        return \app\common\service\PricePoolService::getPricePoolConfigs();
    }

    /**
     * 获取价格池名称
     * @param int $pricePoolId 价格池ID
     * @return string
     */
    public function getPricePoolName($pricePoolId)
    {
        return \app\common\service\PricePoolService::getPricePoolName($pricePoolId);
    }

    /**
     * 根据活动价格分配价格池
     * @param float $activityPrice 活动价格
     * @return int|null
     */
    public function assignPricePool($activityPrice)
    {
        return \app\common\service\PricePoolService::assignPricePool($activityPrice);
    }

    /**
     * 获取价格区间分类
     * @param float $activityPrice 活动价格
     * @return array
     */
    public function getPriceRangeCategory($activityPrice)
    {
        return \app\common\service\PricePoolService::getPriceRangeCategory($activityPrice);
    }

    /**
     * 获取所有价格区间分类
     * @return array
     */
    public function getAllPriceRangeCategories()
    {
        return \app\common\service\PricePoolService::getAllPriceRangeCategories();
    }

    /**
     * 获取价格区间统计
     * @return array
     */
    public function getPrizeStatsByPriceRange()
    {
        return \app\common\service\PricePoolService::getPrizeStatsByPriceRange();
    }

    /**
     * 批量更新奖品的价格池分类
     * @param array $prizeIds 奖品ID数组
     * @return array
     */
    public function batchUpdatePricePool($prizeIds = [])
    {
        try {
            $model = new Prize();
            $where = [];
            
            if (!empty($prizeIds)) {
                $where['id'] = ['in', $prizeIds];
            }
            
            $prizes = $model->where($where)->field('id, activity_price')->select();
            $updateCount = 0;
            
            Db::startTrans();
            foreach ($prizes as $prize) {
                $newPricePool = $this->assignPricePool($prize->activity_price);
                if ($newPricePool !== null) {
                    $model->where('id', $prize->id)->update(['price_pool' => $newPricePool]);
                    $updateCount++;
                }
            }
            Db::commit();
            
            return [
                'code' => 1,
                'msg' => "成功更新 {$updateCount} 个奖品的价格池分类",
                'data' => ['updated_count' => $updateCount]
            ];
            
        } catch (\Exception $e) {
            Db::rollback();
            return [
                'code' => 0,
                'msg' => '批量更新失败：' . $e->getMessage(),
                'data' => null
            ];
        }
    }

    /**
     * 计算轮次模式下的概率分布
     * @param array $prizeConfigs 奖品配置数组
     * @return array
     */
    public function calculateRoundModeProbability($prizeConfigs)
    {
        if (empty($prizeConfigs)) {
            return ['code' => 0, 'msg' => '奖品配置不能为空', 'data' => null];
        }

        try {
            $totalQuota = 0;
            $validConfigs = [];

            foreach ($prizeConfigs as $config) {
                if (isset($config['round_quota']) && $config['round_quota'] > 0) {
                    $totalQuota += $config['round_quota'];
                    $validConfigs[] = $config;
                }
            }

            if ($totalQuota == 0) {
                return ['code' => 0, 'msg' => '总份额不能为0', 'data' => null];
            }

            $probabilities = [];
            foreach ($validConfigs as $config) {
                $probability = ($config['round_quota'] / $totalQuota) * 100;
                $probabilities[] = [
                    'prize_id' => $config['prize_id'],
                    'round_quota' => $config['round_quota'],
                    'probability' => round($probability, 2)
                ];
            }

            return [
                'code' => 1,
                'msg' => '计算成功',
                'data' => [
                    'total_quota' => $totalQuota,
                    'probabilities' => $probabilities
                ]
            ];

        } catch (\Exception $e) {
            return ['code' => 0, 'msg' => '计算失败：' . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * 计算随机模式下的概率分布
     * @param array $prizeConfigs 奖品配置数组
     * @return array
     */
    public function calculateRandomModeProbability($prizeConfigs)
    {
        if (empty($prizeConfigs)) {
            return ['code' => 0, 'msg' => '奖品配置不能为空', 'data' => null];
        }

        try {
            $totalWeight = 0;
            $validConfigs = [];

            foreach ($prizeConfigs as $config) {
                if (isset($config['weight']) && $config['weight'] > 0) {
                    $totalWeight += $config['weight'];
                    $validConfigs[] = $config;
                }
            }

            if ($totalWeight == 0) {
                return ['code' => 0, 'msg' => '总权重不能为0', 'data' => null];
            }

            $probabilities = [];
            foreach ($validConfigs as $config) {
                $probability = ($config['weight'] / $totalWeight) * 100;
                $probabilities[] = [
                    'prize_id' => $config['prize_id'],
                    'weight' => $config['weight'],
                    'probability' => round($probability, 2)
                ];
            }

            return [
                'code' => 1,
                'msg' => '计算成功',
                'data' => [
                    'total_weight' => $totalWeight,
                    'probabilities' => $probabilities
                ]
            ];

        } catch (\Exception $e) {
            return ['code' => 0, 'msg' => '计算失败：' . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * 验证奖池配置
     * @param array $poolConfig 奖池配置
     * @param string $mode 模式：round 或 random
     * @return array
     */
    public function validatePoolConfig($poolConfig, $mode = 'random')
    {
        if (empty($poolConfig)) {
            return ['code' => 0, 'msg' => '奖池配置不能为空', 'data' => null];
        }

        try {
            $errors = [];
            $totalStock = 0;
            $totalValue = 0;

            foreach ($poolConfig as $index => $config) {
                if (!isset($config['prize_id']) || !$config['prize_id']) {
                    $errors[] = "第" . ($index + 1) . "个配置缺少奖品ID";
                    continue;
                }

                if (!isset($config['stock']) || $config['stock'] < 0) {
                    $errors[] = "第" . ($index + 1) . "个配置库存数量无效";
                } else {
                    $totalStock += $config['stock'];
                }

                if ($mode === 'round') {
                    if (!isset($config['round_quota']) || $config['round_quota'] <= 0) {
                        $errors[] = "第" . ($index + 1) . "个配置轮次份额无效";
                    } else {
                        $totalValue += $config['round_quota'];
                    }
                } else {
                    if (!isset($config['weight']) || $config['weight'] <= 0) {
                        $errors[] = "第" . ($index + 1) . "个配置权重无效";
                    } else {
                        $totalValue += $config['weight'];
                    }
                }
            }

            if ($totalStock > 1000) {
                $errors[] = "总库存超出限制，最大允许1000，当前：{$totalStock}";
            }

            if ($totalValue > 1000) {
                $valueName = $mode === 'round' ? '份额' : '权重';
                $errors[] = "总{$valueName}超出限制，最大允许1000，当前：{$totalValue}";
            }

            if (!empty($errors)) {
                return ['code' => 0, 'msg' => '配置验证失败', 'data' => ['errors' => $errors]];
            }

            return [
                'code' => 1,
                'msg' => '配置验证通过',
                'data' => [
                    'total_stock' => $totalStock,
                    'total_value' => $totalValue,
                    'mode' => $mode
                ]
            ];

        } catch (\Exception $e) {
            return ['code' => 0, 'msg' => '验证失败：' . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * 商家使用供应商产品
     * @param int $supplierPrizeId 供应商产品ID
     * @param int $merchantUserId 商家用户ID
     * @return array
     */
    public function useSupplierProduct($supplierPrizeId, $merchantUserId)
    {
        try {
            // 验证商家权限
            if (!$this->isMerchant($merchantUserId)) {
                return ['code' => 0, 'msg' => '只有商家用户才能使用此功能'];
            }

            // 获取供应商产品信息
            $supplierPrize = Db::name('prize')
                ->where('id', $supplierPrizeId)
                ->where('supplier_user_id', '>', 0)
                // 兼容状态枚举与数字
                ->where('status', 'in', ['normal', 1])
                ->find();

            if (!$supplierPrize) {
                return ['code' => 0, 'msg' => '供应商产品不存在或已禁用'];
            }

            // 检查商家是否已经使用过这个供应商产品
            $existingPrize = Db::name('prize')
                ->where('merchant_user_id', $merchantUserId)
                ->where('supplier_prize_id', $supplierPrizeId)
                ->find();

            if ($existingPrize) {
                return ['code' => 0, 'msg' => '您已经使用过这个供应商产品'];
            }

            Db::startTrans();
            try {
                // 复制供应商产品到商家产品库
                // 根据供应商产品的活动价分配价格池ID
                $assignedPricePoolId = \app\common\service\PricePoolService::assignPricePool((float)$supplierPrize['activity_price']);
                $newPrizeData = [
                    'prize_name' => $supplierPrize['prize_name'],
                    'original_price' => $supplierPrize['original_price'],
                    'activity_price' => $supplierPrize['activity_price'],
                    'prize_image' => isset($supplierPrize['prize_image']) ? $supplierPrize['prize_image'] : '',
                    'stock_quantity' => $supplierPrize['stock_quantity'],
                    'stock_probability' => $supplierPrize['stock_probability'],
                    'random_probability' => $supplierPrize['random_probability'],
                    'merchant_user_id' => $merchantUserId,
                    'supplier_user_id' => $supplierPrize['supplier_user_id'],
                    'supplier_prize_id' => $supplierPrizeId, // 记录原始供应商产品ID
                    // 同步写入价池关联
                    'profit_config_id' => $assignedPricePoolId,
                    'price_pool' => $assignedPricePoolId,
                    'status' => 1,
                    'createtime' => time(),
                    'updatetime' => time()
                ];

                $newPrizeId = Db::name('prize')->insertGetId($newPrizeData);

                if (!$newPrizeId) {
                    throw new \Exception('创建商家产品失败');
                }

                // 同步奖品到分润配置
                if ($assignedPricePoolId) {
                    $this->syncPrizeToConfig($newPrizeId, $assignedPricePoolId, $merchantUserId);
                }

                Db::commit();

                return [
                    'code' => 1,
                    'msg' => '成功使用供应商产品：' . $supplierPrize['prize_name'],
                    'data' => [
                        'new_prize_id' => $newPrizeId,
                        'supplier_prize_name' => $supplierPrize['prize_name']
                    ]
                ];

            } catch (\Exception $e) {
                Db::rollback();
                throw $e;
            }

        } catch (\Exception $e) {
            return ['code' => 0, 'msg' => '操作失败：' . $e->getMessage()];
        }
    }


/**
 * 判断是否为系统兜底设备绑定的分润配置ID
 * @param int $configId
 * @return bool
 */
private function isFallbackConfigId($configId)
{
    if (!$configId) return false;
    try {
        $fallbackDeviceId = \think\Config::get('default_fallback.fallback_device_id') ?: 'DEV_TEST_DEFAULT';
        $device = Db::name('device')
            ->where('device_id', $fallbackDeviceId)
            ->field('profit_config_id, profit_config_ids')
            ->find();
        if (!$device) return false;
        
        // 检查单个配置ID字段
        if (!empty($device['profit_config_id']) && intval($device['profit_config_id']) === intval($configId)) {
            return true;
        }
        
        // 检查配置ID数组字段
        if (!empty($device['profit_config_ids'])) {
            $arr = json_decode($device['profit_config_ids'], true);
            if (is_array($arr)) {
                $ids = array_map('intval', $arr);
                return in_array((int)$configId, $ids, true);
            }
        }
        
        return false;
    } catch (\Throwable $e) {
        return false;
    }
}

/**
 * 从分润配置中移除奖品
 * @param int $prizeId 奖品ID
 * @param int $configId 分润配置ID
 * @return void
 */
public function removePrizeFromConfig($prizeId, $configId)
{
    try {
        // 获取分润配置
        $config = Db::name('profit_config')->where('id', $configId)->find();
        if (!$config) {
            return;
        }
        
        // 解析配置数据
        $configData = [];
        if (!empty($config['config_data'])) {
            $configData = json_decode($config['config_data'], true);
            if (!is_array($configData)) {
                return;
            }
        }
        
        if (!isset($configData['prizes'])) {
            return;
        }
        
        $updated = false;
        
        // 从供应商奖品中移除
        if (isset($configData['prizes']['supplier']['data'])) {
            $originalCount = count($configData['prizes']['supplier']['data']);
            $configData['prizes']['supplier']['data'] = array_filter(
                $configData['prizes']['supplier']['data'],
                function($prize) use ($prizeId) {
                    return !isset($prize['id']) || intval($prize['id']) !== intval($prizeId);
                }
            );
            $configData['prizes']['supplier']['data'] = array_values($configData['prizes']['supplier']['data']);
            if (count($configData['prizes']['supplier']['data']) !== $originalCount) {
                $updated = true;
                $configData['prizes']['supplier']['updated_time'] = time();
            }
        }
        
        // 从商户奖品中移除
        if (isset($configData['prizes']['merchant']['data'])) {
            $originalCount = count($configData['prizes']['merchant']['data']);
            $configData['prizes']['merchant']['data'] = array_filter(
                $configData['prizes']['merchant']['data'],
                function($prize) use ($prizeId) {
                    return !isset($prize['id']) || intval($prize['id']) !== intval($prizeId);
                }
            );
            $configData['prizes']['merchant']['data'] = array_values($configData['prizes']['merchant']['data']);
            if (count($configData['prizes']['merchant']['data']) !== $originalCount) {
                $updated = true;
                $configData['prizes']['merchant']['updated_time'] = time();
            }
        }
        
        // 如果有更新，保存配置
        if ($updated) {
            Db::name('profit_config')->where('id', $configId)->update([
                'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE),
                'updatetime' => time()
            ]);
        }
        
    } catch (\Exception $e) {
        \think\Log::error('从分润配置中移除奖品失败: ' . $e->getMessage());
    }
}

/**
 * 更新分润配置中的奖品信息
 * @param int $prizeId 奖品ID
 * @param int $configId 分润配置ID
 * @return void
 */
private function updatePrizeInConfig($prizeId, $configId)
{
    try {
        // 获取奖品详细信息
        $prize = Db::name('prize')->where('id', $prizeId)->find();
        if (!$prize) {
            return;
        }
        
        // 获取分润配置
        $config = Db::name('profit_config')->where('id', $configId)->find();
        if (!$config) {
            return;
        }
        
        // 解析配置数据
        $configData = [];
        if (!empty($config['config_data'])) {
            $configData = json_decode($config['config_data'], true);
            if (!is_array($configData)) {
                return;
            }
        }
        
        if (!isset($configData['prizes'])) {
            return;
        }
        
        $updated = false;
        
        // 更新供应商奖品信息
        if (isset($configData['prizes']['supplier']['data'])) {
            foreach ($configData['prizes']['supplier']['data'] as &$configPrize) {
                if (isset($configPrize['id']) && intval($configPrize['id']) === intval($prizeId)) {
                    $configPrize['name'] = (string)($prize['prize_name'] ?? '');
                    $configPrize['image'] = (string)($prize['prize_image'] ?? '');
                    $configPrize['original_price'] = (float)($prize['original_price'] ?? 0);
                    $configPrize['activity_price'] = (float)($prize['activity_price'] ?? 0);
                    $updated = true;
                    break;
                }
            }
            if ($updated) {
                $configData['prizes']['supplier']['updated_time'] = time();
            }
        }
        
        // 更新商户奖品信息
        if (isset($configData['prizes']['merchant']['data'])) {
            foreach ($configData['prizes']['merchant']['data'] as &$configPrize) {
                if (isset($configPrize['id']) && intval($configPrize['id']) === intval($prizeId)) {
                    $configPrize['name'] = (string)($prize['prize_name'] ?? '');
                    $configPrize['image'] = (string)($prize['prize_image'] ?? '');
                    $configPrize['original_price'] = (float)($prize['original_price'] ?? 0);
                    $configPrize['activity_price'] = (float)($prize['activity_price'] ?? 0);
                    $updated = true;
                    break;
                }
            }
            if ($updated) {
                $configData['prizes']['merchant']['updated_time'] = time();
            }
        }
        
        // 如果有更新，保存配置
        if ($updated) {
            Db::name('profit_config')->where('id', $configId)->update([
                'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE),
                'updatetime' => time()
            ]);
        }
        
    } catch (\Exception $e) {
        \think\Log::error('更新分润配置中的奖品信息失败: ' . $e->getMessage());
    }
}

private function isFallbackAssetPath($path)
{
    if (!$path) return false;
    // 统一成相对路径判断，兼容含域名的完整URL
    $p = strtolower((string)$path);
    // 允许两种形式：/assets/fallback_prizes/... 或 http(s)://domain/assets/fallback_prizes/...
    if (strpos($p, '/assets/fallback_prizes/') !== false) {
        return true;
    }
    // 兼容 Windows 路径或反斜杠情况（理论上不会暴露到DB，但稳妥处理）
    if (strpos($p, '\\assets\\fallback_prizes\\') !== false) {
        return true;
    }
    return false;
}

/**
 * 同步奖品到分润配置的config_data中
 * @param int $prizeId 奖品ID
 * @param int $configId 分润配置ID
 * @param int $userId 用户ID (可选，默认为1)
 * @return bool 同步是否成功
 * @throws Exception
 */
public function syncPrizeToConfig($prizeId, $configId, $userId = 1)
{
    try {
        // 获取奖品详细信息
        $prize = Db::name('prize')->where('id', $prizeId)->find();
        if (!$prize) {
            throw new Exception('奖品不存在');
        }
        
        // 获取分润配置
        $config = Db::name('profit_config')->where('id', $configId)->find();
        if (!$config) {
            throw new Exception('分润配置不存在');
        }
        
        // 解析配置数据
        $configData = [];
        if (!empty($config['config_data'])) {
            $configData = json_decode($config['config_data'], true);
            if (!is_array($configData)) {
                $configData = [];
            }
        }
        
        // 初始化奖品配置结构
        if (!isset($configData['prizes'])) {
            $configData['prizes'] = [];
        }
        
        // 判断奖品类型（供应商或商户）
        $prizeType = 'merchant'; // 默认为商户奖品
        if (!empty($prize['supplier_user_id']) && empty($prize['merchant_user_id'])) {
            $prizeType = 'supplier';
        }
        
        if (!isset($configData['prizes'][$prizeType])) {
            $configData['prizes'][$prizeType] = ['type' => $prizeType, 'data' => []];
        }
        
        // 检查奖品是否已存在
        $existingPrizes = $configData['prizes'][$prizeType]['data'] ?? [];
        foreach ($existingPrizes as $existingPrize) {
            if (isset($existingPrize['id']) && intval($existingPrize['id']) === intval($prizeId)) {
                // 奖品已存在，无需重复添加
                return;
            }
        }
        
        // 添加奖品到配置
        $prizeData = [
            'id' => intval($prize['id']),
            'name' => (string)($prize['prize_name'] ?? ''),
            'image' => (string)($prize['prize_image'] ?? ''),
            'original_price' => (float)($prize['original_price'] ?? 0),
            'activity_price' => (float)($prize['activity_price'] ?? 0),
            'probability' => 10.0, // 默认概率
            'weight' => 1, // 默认权重
            'round_quota' => 0, // 默认轮次配额
            'added_time' => time()
        ];
        
        $configData['prizes'][$prizeType]['data'][] = $prizeData;
        $configData['prizes'][$prizeType]['updated_time'] = time();
        
        // 更新分润配置
        Db::name('profit_config')->where('id', $configId)->update([
            'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE),
            'updatetime' => time()
        ]);
        
        // 同步成功后，自动检查数据一致性
        \app\common\library\DataConsistencyService::autoCheckAfterPrizeOperation($prizeId, $configId);
        
        return true; // 同步成功
        
    } catch (\Exception $e) {
        // 记录错误但不中断主流程
        \think\Log::error('同步奖品到分润配置失败: ' . $e->getMessage());
        return false; // 同步失败
    }
}
}
