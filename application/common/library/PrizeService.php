<?php

namespace app\common\library;

use app\admin\model\Prize;
use app\admin\model\Admin;
use app\admin\model\AuthGroup;
use app\admin\model\AuthGroupAccess;
use app\admin\model\Order;
use think\Db;
use think\Exception;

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
        
        // 权限过滤
        error_log("Applying user permission filter...");
        $this->applyUserPermissionFilter($model, $userId);
        
        // 构建查询条件
        error_log("Building where conditions...");
        $where = $this->buildWhereConditions($params);
        
        // 调试：记录查询条件
        error_log("Built where conditions: " . json_encode($where, JSON_UNESCAPED_UNICODE));
        \think\Log::write("构建的查询条件: " . json_encode($where), 'debug');
        
        // 分页参数
        $page = isset($params['page']) ? intval($params['page']) : 1;
        $limit = isset($params['limit']) ? intval($params['limit']) : 10;
        $offset = ($page - 1) * $limit;
        
        error_log("Pagination - Page: {$page}, Limit: {$limit}, Offset: {$offset}");
        
        // 排序
        $sort = isset($params['sort']) ? $params['sort'] : 'id';
        $order = isset($params['order']) ? $params['order'] : 'desc';
        
        error_log("Sorting - Sort: {$sort}, Order: {$order}");
        
        // 查询数据
        error_log("Executing database query...");
        $list = $model->field('*, IFNULL(price_pool, "未分类") as price_pool')
            ->where($where)
            ->order($sort, $order)
            ->limit($offset, $limit)
            ->select();
            
        $total = $model->where($where)->count();
        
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
                'rows' => $list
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
        
        Db::startTrans();
        try {
            $model = new Prize();
            $result = $model->allowField(true)->save($params);
            
            if (!$result) {
                throw new Exception('添加奖品失败');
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
        
        Db::startTrans();
        try {
            $result = $model->allowField(true)->save($params);
            
            if ($result === false) {
                throw new Exception('更新奖品失败');
            }
            
            Db::commit();
            return ['code' => 1, 'msg' => '更新成功', 'data' => null];
        } catch (\Exception $e) {
            Db::rollback();
            throw new Exception('更新奖品失败：' . $e->getMessage());
        }
    }

    /**
     * 规范化概率值：保留两位小数并限制在 0.01 - 999.99 区间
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
        if ($v > 999.99) $v = 999.99;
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
        
        // 检查是否有关联订单
        $orderCount = Order::where('prize_id', $id)->count();
        if ($orderCount > 0) {
            throw new Exception('该奖品已有订单记录，无法删除');
        }
        
        Db::startTrans();
        try {
            $result = $model->delete();
            
            if (!$result) {
                throw new Exception('删除奖品失败');
            }
            
            Db::commit();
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
        $this->applyUserPermissionFilter($model, $userId);
        
        // 构建查询条件
        $where = $this->buildWhereConditions($params);
        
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
        // 管理员可以编辑所有奖品
        if ($this->isAdmin($userId)) {
            return true;
        }
        
        $can = false;
        if ($this->isSupplier($userId)) {
            $can = $can || ($prize->supplier_user_id == $userId);
        }
        if ($this->isMerchant($userId)) {
            $can = $can || ($prize->merchant_user_id == $userId);
        }
        
        return $can;
    }

    /**
     * 检查用户是否为奖品供应商
     * @param int $userId 用户ID
     * @return bool
     */
    public function isSupplier($userId)
    {
        return \app\common\library\PermissionService::isSupplier($userId);
    }

    /**
     * 检查用户是否为实体商家
     * @param int $userId 用户ID
     * @return bool
     */
    public function isMerchant($userId)
    {
        return \app\common\library\PermissionService::isMerchant($userId);
    }

    /**
     * 应用用户权限过滤
     * @param Prize $model 奖品模型
     * @param int $userId 用户ID
     */
    private function applyUserPermissionFilter($model, $userId)
    {
        // 如果是系统管理员，不应用任何权限过滤
        if ($this->isAdmin($userId)) {
            return;
        }
        
        $isSupplier = $this->isSupplier($userId);
        $isMerchant = $this->isMerchant($userId);
        
        if ($isMerchant && $isSupplier) {
            // 多角色账户：看到所有启用的供应商公开产品 + 自己的商家产品
            $model->where(function($query) use ($userId) {
                $query->where('merchant_user_id', $userId)
                      ->whereOr(function($subQuery) {
                          // 供应商公开产品：supplier_user_id > 0 且状态为启用
                          $subQuery->where('supplier_user_id', '>', 0)
                                  ->where('status', 1);
                      });
            });
        } elseif ($isMerchant) {
            // 商家：看到所有启用的供应商公开产品 + 自己的商家产品
            $model->where(function($query) use ($userId) {
                $query->where('merchant_user_id', $userId)
                      ->whereOr(function($subQuery) {
                          // 供应商公开产品：supplier_user_id > 0 且状态为启用
                          $subQuery->where('supplier_user_id', '>', 0)
                                  ->where('status', 1);
                      });
            });
        } elseif ($isSupplier) {
            // 供应商：仅看到自己的供应商产品
            $model->where('supplier_user_id', $userId);
        } else {
            // 其他角色：仅可见启用的供应商公开产品
            $model->where('supplier_user_id', '>', 0)
                  ->where('status', 1);
        }
    }
    
    /**
     * 构建查询条件
     * @param array $params 查询参数
     * @return array
     */
    private function buildWhereConditions($params)
    {
        $where = [];
        
        // 基础字段搜索
        $searchFields = ['id', 'supplier', 'prize_name', 'status', 'supplier_user_id', 'merchant_user_id'];
        foreach ($searchFields as $field) {
            if (isset($params[$field]) && $params[$field] !== '') {
                if ($field == 'prize_name' || $field == 'supplier') {
                    $where[] = [$field, 'like', '%' . $params[$field] . '%'];
                } else {
                    $where[] = [$field, '=', $params[$field]];
                }
            }
        }
        
        // 价格范围搜索
        if (isset($params['min_price']) && $params['min_price'] !== '') {
            $where[] = ['activity_price', '>=', $params['min_price']];
        }
        if (isset($params['max_price']) && $params['max_price'] !== '') {
            $where[] = ['activity_price', '<=', $params['max_price']];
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

        // 概率字段验证（百分比，范围 0.01 - 100）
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
        return \app\common\library\PermissionService::isAdmin($userId);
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
            $info = $auth->getUserInfo();
            if (is_array($info) && isset($info['id'])) {
                return (int)$info['id'];
            }
        }
        
        return 0;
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
}