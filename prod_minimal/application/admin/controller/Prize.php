<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use app\common\library\PermissionService;
use think\Request;
use app\common\library\PrizeService;

/**
 * 奖品管理
 *
 * @icon fa fa-circle-o
 */
class Prize extends Backend
{
    
    /**
     * 无需登录的方法,同时也就不需要鉴权了
     * @var array
     */
    // protected $noNeedLogin = [];
       protected $noNeedLogin = ['checkconsistency'];

    /**
     * 登录后无需权限的方法（用于前端筛选与分润相关操作）
     * @var array
     */
    protected $noNeedRight = [
        'index',
        'previewPricePool',
        'getPriceRangeStats',
        'getProfitAssociation',
        'updateProfitAssociation',
        'getBatchProfitManageData',
        'batchProfitManage',
        'useSupplierProduct',
        'getProfitConfigs',
        'batchAddToMyProducts',
        'checkConsistency'
    ];
    
    /**
     * Prize模型对象
     * @var \app\admin\model\Prize
     */
    protected $model = null;
    
    /**
     * 奖品服务层
     * @var PrizeService
     */
    protected $prizeService = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Prize;
        $this->prizeService = new PrizeService();
        
        // 分配状态列表
        $this->view->assign("statusList", $this->model->getStatusList());
        
        // 移除未使用的价格范围列表变量
        
        // 分配供应商和商家列表
        $this->view->assign("supplierList", $this->prizeService->getSupplierUsers());
        $this->view->assign("merchantList", $this->prizeService->getMerchantUsers());
    }

    /**
     * 默认生成的控制器所继承的父类中有index/add/edit/del/multi五个基础方法、destroy/restore/recyclebin三个回收站方法
     * 因此在当前控制器中可不用编写增删改查的代码,除非需要自己控制这部分逻辑
     * 需要将application/admin/library/traits/Backend.php中对应的方法复制到当前控制器,然后进行修改
     */

    /**
     * 查看
     * @return string|\think\Response
     */
    public function index()
    {
        
        // 获取请求参数
        $params = $this->request->param();
        
        // 添加调试日志 - 记录请求参数
        error_log("=== Prize Controller Index Debug ===");
        error_log("Request params: " . json_encode($params, JSON_UNESCAPED_UNICODE));
        error_log("Current user ID: " . $this->auth->id);
        error_log("Current user info: " . json_encode([
            'id' => $this->auth->id,
            'username' => $this->auth->username,
            'nickname' => $this->auth->nickname,
            'group_id' => $this->auth->group_id ?? 'null'
        ], JSON_UNESCAPED_UNICODE));
        // 兼容 Ajax-like 判定：某些浏览器 GET 请求设置了 Accept: application/json 或 X-Requested-With
        $accept = $this->request->header('accept');
        $xrw = $this->request->header('x-requested-with');
        $isAjaxLike = $this->request->isAjax() 
            || (is_string($xrw) && strtolower($xrw) === 'xmlhttprequest') 
            || (is_string($accept) && stripos($accept, 'application/json') !== false);
        error_log("Is AJAX request: " . ($this->request->isAjax() ? 'true' : 'false'));
        error_log("Is AJAX-like: " . ($isAjaxLike ? 'true' : 'false'));
        
        try {
            // 处理角色筛选参数
            if (isset($params['merchant_only']) && $params['merchant_only'] == '1') {
                // 我的产品：只显示当前用户作为商家的产品
                $params['filter'] = json_decode($params['filter'] ?? '{}', true);
                $params['filter']['merchant_user_id'] = $this->auth->id;
                $params['filter'] = json_encode($params['filter']);
                
                $params['op'] = json_decode($params['op'] ?? '{}', true);
                $params['op']['merchant_user_id'] = '=';
                $params['op'] = json_encode($params['op']);
            } elseif (isset($params['supplier_only']) && $params['supplier_only'] == '1') {
                // 供应商产品：只显示当前用户作为供应商的产品
                $params['filter'] = json_decode($params['filter'] ?? '{}', true);
                $params['filter']['supplier_user_id'] = $this->auth->id;
                $params['filter'] = json_encode($params['filter']);
                
                $params['op'] = json_decode($params['op'] ?? '{}', true);
                $params['op']['supplier_user_id'] = '=';
                $params['op'] = json_encode($params['op']);
            }

            // 分润配置筛选：根据 profit_config_id 过滤列表
            if (isset($params['profit_config_id']) && $params['profit_config_id'] !== '' && $params['profit_config_id'] !== null) {
                $filter = json_decode($params['filter'] ?? '{}', true);
                $op = json_decode($params['op'] ?? '{}', true);
                
                $filter['profit_config_id'] = intval($params['profit_config_id']);
                $op['profit_config_id'] = '=';
                
                $params['filter'] = json_encode($filter);
                $params['op'] = json_encode($op);
            }
            
            // 使用服务层获取奖品列表
            $result = $this->prizeService->getPrizeList($params, $this->auth->id);
            
            // 添加调试日志 - 记录服务层返回结果
            error_log("Service result: " . json_encode($result, JSON_UNESCAPED_UNICODE));
            error_log("Result code: " . ($result['code'] ?? 'null'));
            error_log("Result data count: " . (isset($result['data']['rows']) ? count($result['data']['rows']) : 'null'));
            
            // Ajax 或 Ajax-like 请求统一返回 JSON
            if ($isAjaxLike) {
                return json($result);
            }
            
            // 将当前角色与用户ID渲染到视图，便于前端操作列判定
            $role = $this->getRoleType();
            $this->view->assign("CURRENT_ROLE", $role);
            $this->view->assign("CURRENT_UID", $this->auth->id);
            
            return $this->view->fetch();
        } catch (\Exception $e) {
            // 添加调试日志 - 记录异常信息
            error_log("Exception in Prize index: " . $e->getMessage());
            error_log("Exception trace: " . $e->getTraceAsString());
            
            if ($isAjaxLike) {
                return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
            }
            $this->error($e->getMessage());
        }
    }

    /**
     * 添加
     * @return string|\think\Response
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                // 自动按活动价归槽到价池（profit_config_id）
                if (isset($params['activity_price']) && $params['activity_price'] > 0) {
                    $poolId = \app\common\service\ProfitConfigService::assignByPrice($params['activity_price']);
                    if ($poolId) {
                        $params['price_pool'] = $poolId; // 兼容旧字段
                        $params['profit_config_id'] = $poolId; // 统一口径
                    }
                }
                
                try {
                    $result = $this->prizeService->addPrize($params, $this->auth->id);
                    return json($result);
                } catch (\Exception $e) {
                    return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
                }
            }
            return json(['code' => 0, 'msg' => __('Parameter %s can not be empty', ''), 'data' => null]);
        }
        
        // 设置用户权限相关变量
        $this->view->assign("isSupplier", $this->prizeService->isSupplier($this->auth->id));
        $this->view->assign("isMerchant", $this->prizeService->isMerchant($this->auth->id));
        $this->view->assign("currentUserName", $this->auth->nickname ?: $this->auth->username);
        
        return $this->view->fetch();
    }

    /**
     * 编辑
     * @param mixed $ids
     * @return string|\think\Response
     */
    public function edit($ids = null)
    {
        $ids = $ids ?: $this->request->param("ids");
        $row = $this->model->get($ids);
        if (!$row) {
            return json(['code' => 0, 'msg' => __('No Results were found'), 'data' => null]);
        }
        
        // 权限检查
        if (!$this->prizeService->canEditPrize($row, $this->auth->id)) {
            return json(['code' => 0, 'msg' => __('You have no permission'), 'data' => null]);
        }
        
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                // 活动价变更时重新归槽
                if (isset($params['activity_price']) && $params['activity_price'] > 0) {
                    $poolId = \app\common\service\ProfitConfigService::assignByPrice($params['activity_price']);
                    if ($poolId) {
                        $params['price_pool'] = $poolId; // 兼容旧字段
                        $params['profit_config_id'] = $poolId; // 统一口径
                    }
                }
                
                try {
                    $result = $this->prizeService->updatePrize($ids, $params, $this->auth->id);
                    return json($result);
                } catch (\Exception $e) {
                    return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
                }
            }
            return json(['code' => 0, 'msg' => __('Parameter %s can not be empty', ''), 'data' => null]);
        }
        
        // 设置用户权限相关变量
        $this->view->assign("isSupplier", $this->prizeService->isSupplier($this->auth->id));
        $this->view->assign("isMerchant", $this->prizeService->isMerchant($this->auth->id));
        $this->view->assign("currentUserName", $this->auth->nickname ?: $this->auth->username);
        
        $this->view->assign("row", $row);
        return $this->view->fetch();
    }

    /**
     * 删除
     * @param mixed $ids
     * @return \think\Response
     */
    public function del($ids = null)
    {
        $ids = $ids ?: $this->request->param("ids");
        if (empty($ids)) {
            return json(['code' => 0, 'msg' => __('Parameter %s can not be empty', 'ids'), 'data' => null]);
        }
        
        $pk = $this->model->getPk();
        $adminIds = $this->getDataLimitAdminIds();
        if (is_array($adminIds)) {
            $this->model->where($this->dataLimitField, 'in', $adminIds);
        }
        
        $list = $this->model->where($pk, 'in', $ids)->select();
        $count = 0;
        $errors = [];
        
        foreach ($list as $item) {
            try {
                $result = $this->prizeService->deletePrize($item->id, $this->auth->id);
                if ($result['code'] == 1) {
                    $count++;
                }
            } catch (\Exception $e) {
                // 记录错误信息
                $errors[] = "奖品ID {$item->id}: " . $e->getMessage();
                continue;
            }
        }
        
        if ($count > 0) {
            return json(['code' => 1, 'msg' => "成功删除 {$count} 个奖品", 'data' => null]);
        } else {
            $errorMsg = empty($errors) ? '没有奖品被删除' : '删除失败: ' . implode('; ', $errors);
            return json(['code' => 0, 'msg' => $errorMsg, 'data' => null]);
        }
    }

    /**
     * 选择页面
     * @return string|\think\Response
     */
    public function selectpage()
    {
        try {
            $result = $this->prizeService->getSelectPageData($this->request->param(), $this->auth->id);
            return json($result);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 供应商产品使用情况页面
     */
    public function supplier_usage()
    {
        return $this->view->fetch();
    }

    /**
     * 获取供应商产品使用情况API
     */
    public function getSupplierProductUsage()
    {
        if (!$this->request->isAjax()) {
            $this->error(__('Invalid request'));
        }

        try {
            $result = $this->prizeService->getSupplierProductUsage($this->request->param());
            return json($result);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 根据价格范围筛选奖品
     * @return \think\Response
     */
    public function filterByPriceRange()
    {
        $minPrice = $this->request->param('min_price', 0);
        $maxPrice = $this->request->param('max_price', 0);
        $merchantId = $this->request->param('merchant_id');
        
        try {
            $result = $this->prizeService->filterPrizesByPriceRange($minPrice, $maxPrice, $merchantId, $this->auth->id);
            return json($result);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 获取价格池配置列表
     * @return \think\Response
     */
    public function getPricePoolConfigs()
    {
        try {
            $configs = $this->prizeService->getPricePoolConfigs();
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => $configs
            ]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 批量更新奖品价格池分类
     * @return \think\Response
     */
    public function batchUpdatePricePool()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 0, 'msg' => '请求方法错误', 'data' => null]);
        }

        $prizeIds = $this->request->param('prize_ids', []);
        
        try {
            $result = $this->prizeService->batchUpdatePricePool($prizeIds);
            return json($result);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 批量自动归池（别名接口，与 batchUpdatePricePool 等价）
     * POST: prize_ids[]
     * 返回：委托 PrizeService::batchUpdatePricePool 实现
     */
    public function batchAssignPool()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 0, 'msg' => '请求方法错误', 'data' => null]);
        }

        $prizeIds = $this->request->param('prize_ids', []);

        try {
            $result = $this->prizeService->batchUpdatePricePool($prizeIds);
            return json($result);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 根据活动价格预览价格池分配
     * @return \think\Response
     */
    public function previewPricePool()
    {
        $activityPrice = $this->request->param('activity_price', 0);
        
        try {
            $pricePoolId = $this->prizeService->assignPricePool($activityPrice);
            $pricePoolName = $this->prizeService->getPricePoolName($pricePoolId);
            $priceRangeCategory = $this->prizeService->getPriceRangeCategory($activityPrice);
            
            return json([
                'code' => 1,
                'msg' => '预览成功',
                'data' => [
                    'price_pool_id' => $pricePoolId,
                    // 同步返回 profit_config_id，便于前端统一使用
                    'profit_config_id' => $pricePoolId,
                    'price_pool_name' => $pricePoolName,
                    'activity_price' => $activityPrice,
                    'price_range_category' => $priceRangeCategory
                ]
            ]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 获取价格区间分类列表
     * @return \think\Response
     */
    public function getPriceRangeCategories()
    {
        try {
            $categories = $this->prizeService->getAllPriceRangeCategories();
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => $categories
            ]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 获取价格区间统计
     * @return \think\Response
     */
    public function getPriceRangeStats()
    {
        try {
            $stats = $this->prizeService->getPrizeStatsByPriceRange();
            $categories = $this->prizeService->getAllPriceRangeCategories();
            
            // 合并统计数据和分类信息
            $result = [];
            foreach ($categories as $key => $category) {
                $result[$key] = array_merge($category, $stats[$key]);
            }
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => $result
            ]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 获取奖品的分润配置关联信息
     */
    public function getProfitConfigAssociation()
    {
        $prizeId = $this->request->param('prize_id', 0, 'intval');
        
        if (!$prizeId) {
            return json(['code' => 0, 'msg' => '奖品ID不能为空']);
        }
        
        try {
            // 获取奖品信息
            $prize = \think\Db::name('prize')->where('id', $prizeId)->find();
            if (!$prize) {
                return json(['code' => 0, 'msg' => '奖品不存在']);
            }
            
            // 查找包含此奖品的分润配置
            $profitConfigs = \think\Db::name('profit_config')
                ->where('status', 1)
                ->field('id, config_name, lottery_amount, config_data')
                ->select();
            
            $associatedConfigs = [];
            
            foreach ($profitConfigs as $config) {
                if (empty($config['config_data'])) continue;
                
                $configData = json_decode($config['config_data'], true);
                if (!is_array($configData) || !isset($configData['prizes'])) continue;
                
                $found = false;
                $prizeType = '';
                
                // 检查供应商奖品
                if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                    foreach ($configData['prizes']['supplier']['data'] as $configPrize) {
                        if (isset($configPrize['id']) && intval($configPrize['id']) === $prizeId) {
                            $found = true;
                            $prizeType = 'supplier';
                            break;
                        }
                    }
                }
                
                // 检查商家奖品
                if (!$found && isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                    foreach ($configData['prizes']['merchant']['data'] as $configPrize) {
                        if (isset($configPrize['id']) && intval($configPrize['id']) === $prizeId) {
                            $found = true;
                            $prizeType = 'merchant';
                            break;
                        }
                    }
                }
                
                if ($found) {
                    $associatedConfigs[] = [
                        'config_id' => $config['id'],
                        'config_name' => $config['config_name'],
                        'lottery_amount' => $config['lottery_amount'],
                        'prize_type' => $prizeType,
                        'prize_type_text' => $prizeType === 'supplier' ? '供应商奖品' : '商家奖品'
                    ];
                }
            }
            
            return json([
                'code' => 1, 
                'msg' => '获取成功', 
                'data' => [
                    'prize_id' => $prizeId,
                    'prize_name' => $prize['name'],
                    'associated_configs' => $associatedConfigs,
                    'total_configs' => count($associatedConfigs)
                ]
            ]);
            
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 批量更新奖品的分润配置关联
     */
    public function batchUpdateProfitAssociation()
    {
        $prizeIds = $this->request->param('prize_ids', []);
        $configId = $this->request->param('config_id', 0, 'intval');
        $prizeType = $this->request->param('prize_type', '');
        $action = $this->request->param('action', ''); // add 或 remove
        
        if (empty($prizeIds) || !is_array($prizeIds)) {
            return json(['code' => 0, 'msg' => '请选择奖品']);
        }
        
        if (!$configId) {
            return json(['code' => 0, 'msg' => '请选择分润配置']);
        }
        
        if (!in_array($prizeType, ['supplier', 'merchant'])) {
            return json(['code' => 0, 'msg' => '奖品类型错误']);
        }
        
        if (!in_array($action, ['add', 'remove'])) {
            return json(['code' => 0, 'msg' => '操作类型错误']);
        }
        
        try {
            $profitService = new \app\admin\service\ProfitService();
            $successCount = 0;
            $errorMessages = [];
            
            foreach ($prizeIds as $prizeId) {
                $prizeId = intval($prizeId);
                if ($prizeId <= 0) continue;
                
                // 获取奖品信息
                $prize = \think\Db::name('prize')->where('id', $prizeId)->find();
                if (!$prize) {
                    $errorMessages[] = "奖品ID {$prizeId} 不存在";
                    continue;
                }
                
                if ($action === 'add') {
                    // 添加到分润配置
                    $result = $this->addPrizeToConfig($configId, $prize, $prizeType);
                } else {
                    // 从分润配置移除
                    $result = $this->removePrizeFromConfig($configId, $prizeId, $prizeType);
                }
                
                if ($result['success']) {
                    $successCount++;
                } else {
                    $errorMessages[] = "奖品 {$prize['name']}: " . $result['message'];
                }
            }
            
            $message = "成功处理 {$successCount} 个奖品";
            if (!empty($errorMessages)) {
                $message .= "，失败: " . implode('; ', $errorMessages);
            }
            
            return json([
                'code' => $successCount > 0 ? 1 : 0,
                'msg' => $message,
                'data' => [
                    'success_count' => $successCount,
                    'error_count' => count($errorMessages),
                    'errors' => $errorMessages
                ]
            ]);
            
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '批量更新失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 添加奖品到分润配置
     */
    public function addPrizeToConfig($configId, $prize, $prizeType)
    {
        try {
            // 获取分润配置
            $config = \think\Db::name('profit_config')->where('id', $configId)->find();
            if (!$config) {
                return ['success' => false, 'message' => '分润配置不存在'];
            }
            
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
            if (!isset($configData['prizes'][$prizeType])) {
                $configData['prizes'][$prizeType] = ['type' => $prizeType, 'data' => []];
            }
            
            // 检查奖品是否已存在
            $existingPrizes = $configData['prizes'][$prizeType]['data'] ?? [];
            foreach ($existingPrizes as $existingPrize) {
                if (isset($existingPrize['id']) && intval($existingPrize['id']) === intval($prize['id'])) {
                    return ['success' => false, 'message' => '奖品已存在于此配置中'];
                }
            }
            
            // 添加奖品
            $prizeData = [
                'id' => intval($prize['id']),
                'name' => (string)($prize['prize_name'] ?? ($prize['name'] ?? '')),
                'image' => (string)($prize['prize_image'] ?? ($prize['image'] ?? '')),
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
            \think\Db::name('profit_config')->where('id', $configId)->update([
                'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE),
                'updatetime' => time()
            ]);
            
            return ['success' => true, 'message' => '添加成功'];
            
        } catch (\Exception $e) {
            return ['success' => false, 'message' => '添加失败: ' . $e->getMessage()];
        }
    }

    /**
     * 从分润配置移除奖品
     */
    private function removePrizeFromConfig($configId, $prizeId, $prizeType)
    {
        try {
            // 获取分润配置
            $config = \think\Db::name('profit_config')->where('id', $configId)->find();
            if (!$config) {
                return ['success' => false, 'message' => '分润配置不存在'];
            }
            
            $configData = [];
            if (!empty($config['config_data'])) {
                $configData = json_decode($config['config_data'], true);
                if (!is_array($configData)) {
                    return ['success' => false, 'message' => '配置数据格式错误'];
                }
            }
            
            if (!isset($configData['prizes'][$prizeType]['data'])) {
                return ['success' => false, 'message' => '配置中没有此类型的奖品'];
            }
            
            // 移除奖品
            $prizes = $configData['prizes'][$prizeType]['data'];
            $newPrizes = [];
            $found = false;
            
            foreach ($prizes as $prize) {
                if (isset($prize['id']) && intval($prize['id']) === intval($prizeId)) {
                    $found = true;
                    continue; // 跳过要删除的奖品
                }
                $newPrizes[] = $prize;
            }
            
            if (!$found) {
                return ['success' => false, 'message' => '奖品不在此配置中'];
            }
            
            $configData['prizes'][$prizeType]['data'] = $newPrizes;
            $configData['prizes'][$prizeType]['updated_time'] = time();
            
            // 更新分润配置
            \think\Db::name('profit_config')->where('id', $configId)->update([
                'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE),
                'updatetime' => time()
            ]);
            
            return ['success' => true, 'message' => '移除成功'];
            
        } catch (\Exception $e) {
            return ['success' => false, 'message' => '移除失败: ' . $e->getMessage()];
        }
    }

    /**
     * 构建查询参数
     * @param string|null $searchfields
     * @param bool|null $relationSearch
     * @return array
     */
    protected function buildparams($searchfields = null, $relationSearch = null)
    {
        // 调用父类方法获取基础参数
        $result = parent::buildparams($searchfields, $relationSearch);
        
        // 可以在这里添加自定义的查询逻辑
        return $result;
    }

    /**
     * 获取奖品分润配置关联信息
     */
    public function getProfitAssociation()
    {
        $prizeId = $this->request->get('prize_id');
        if (empty($prizeId)) {
            return json(['code' => 0, 'msg' => '奖品ID不能为空']);
        }

        try {
            // 获取奖品信息
            $prize = $this->model->get($prizeId);
            if (!$prize) {
                return json(['code' => 0, 'msg' => '奖品不存在']);
            }

            // 获取分润配置关联信息
            $associations = $this->getProfitConfigAssociation();
            
            // 获取可用的分润配置列表
            $availableConfigs = \think\Db::name('profit_config')
                ->where('status', 1)
                ->field('id,config_name as name,lottery_amount')
                ->select();

            $result = [
                'prize_id' => $prizeId,
                'prize_name' => $prize->name,
                'associations' => $associations,
                'available_configs' => $availableConfigs
            ];

            return json(['code' => 1, 'msg' => '获取成功', 'data' => $result]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 更新奖品分润配置关联
     */
    public function updateProfitAssociation()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 0, 'msg' => '请求方法错误']);
        }

        $prizeId = $this->request->post('prize_id');
        $configId = $this->request->post('profit_config_id');

        if (empty($prizeId)) {
            return json(['code' => 0, 'msg' => '奖品ID不能为空']);
        }

        if (empty($configId)) {
            return json(['code' => 0, 'msg' => '分润配置ID不能为空']);
        }

        try {
            // 验证奖品是否存在
            $prize = $this->model->get($prizeId);
            if (!$prize) {
                return json(['code' => 0, 'msg' => '奖品不存在']);
            }

            // 验证分润配置是否存在
            $config = \think\Db::name('profit_config')->where('id', $configId)->find();
            if (!$config) {
                return json(['code' => 0, 'msg' => '分润配置不存在']);
            }

            // 更新关联
            \think\Db::name('prize')->where('id', $prizeId)->update([
                'profit_config_id' => $configId,
                'updatetime' => time()
            ]);

            return json(['code' => 1, 'msg' => '更新成功']);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '更新失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 获取批量分润管理数据
     */
    public function getBatchProfitManageData()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 0, 'msg' => '请求方法错误']);
        }

        $prizeIds = $this->request->post('prize_ids');
        if (empty($prizeIds) || !is_array($prizeIds)) {
            return json(['code' => 0, 'msg' => '请选择要管理的奖品']);
        }

        try {
            // 获取可用的分润配置列表
            $availableConfigs = \think\Db::name('profit_config')
                ->where('status', 1)
                ->field('id,config_name as name,lottery_amount')
                ->select();

            // 获取选中奖品的当前分润配置信息
            $currentConfigs = \think\Db::name('prize')
                ->where('id', 'in', $prizeIds)
                ->field('id,name,profit_config_id')
                ->select();

            $result = [
                'prize_count' => count($prizeIds),
                'available_configs' => $availableConfigs,
                'current_configs' => $currentConfigs
            ];

            return json(['code' => 1, 'msg' => '获取成功', 'data' => $result]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 批量分润管理
     */
    public function batchProfitManage()
    {
        if (!$this->request->isPost()) {
            return json(['code' => 0, 'msg' => '请求方法错误']);
        }

        $prizeIds = $this->request->post('prize_ids');
        $action = $this->request->post('action');
        $configId = $this->request->post('profit_config_id');

        if (empty($prizeIds) || !is_array($prizeIds)) {
            return json(['code' => 0, 'msg' => '请选择要管理的奖品']);
        }

        if (!in_array($action, ['associate', 'remove'])) {
            return json(['code' => 0, 'msg' => '操作类型参数错误']);
        }

        if ($action === 'associate' && empty($configId)) {
            return json(['code' => 0, 'msg' => '请选择分润配置']);
        }

        \think\Db::startTrans();
        try {
            $updateData = [];
            if ($action === 'associate') {
                // 验证分润配置是否存在
                $config = \think\Db::name('profit_config')->where('id', $configId)->find();
                if (!$config) {
                    return json(['code' => 0, 'msg' => '分润配置不存在']);
                }
                $updateData['profit_config_id'] = $configId;
            } else {
                $updateData['profit_config_id'] = null;
            }
            
            $updateData['updatetime'] = time();

            // 批量更新
            $result = \think\Db::name('prize')
                ->where('id', 'in', $prizeIds)
                ->update($updateData);

            if ($result !== false) {
                \think\Db::commit();
                $actionText = $action === 'associate' ? '关联' : '移除';
                return json(['code' => 1, 'msg' => "成功{$actionText}分润配置，影响 " . count($prizeIds) . " 个奖品"]);
            } else {
                \think\Db::rollback();
                return json(['code' => 0, 'msg' => '批量操作失败']);
            }

        } catch (\Exception $e) {
            \think\Db::rollback();
            return json(['code' => 0, 'msg' => '批量操作失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 使用供应商产品
     */
    public function useSupplierProduct()
    {
        $supplierPrizeId = $this->request->post('supplier_prize_id');
        
        if (empty($supplierPrizeId)) {
            return json(['code' => 0, 'msg' => '参数错误']);
        }

        try {
            $result = $this->prizeService->useSupplierProduct($supplierPrizeId, $this->auth->id);
            
            if ($result['code'] === 1) {
                return json(['code' => 1, 'msg' => $result['msg'], 'data' => $result['data']]);
            } else {
                return json(['code' => 0, 'msg' => $result['msg']]);
            }
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '操作失败: ' . $e->getMessage()]);
        }
    }

    /**
     * 获取分润配置列表
     */
    public function getProfitConfigs()
    {
        try {
            // 权限检查：允许超级管理员或拥有全局访问权；否则要求管理员/奖品供应商/实体商家访问
            if (!$this->auth->isSuperAdmin() && !$this->auth->hasFullAccess()) {
                $isAdmin = \app\common\library\PermissionService::isAdmin($this->auth->id);
                $isSupplier = \app\common\library\PermissionService::isSupplier($this->auth->id);
                $isMerchant = \app\common\library\PermissionService::isMerchant($this->auth->id);
                if (!$isAdmin && !$isSupplier && !$isMerchant) {
                    return json(['code' => 0, 'msg' => '没有权限访问此功能', 'data' => []]);
                }
            }
            
            $configs = \think\Db::name('profit_config')
                ->whereIn('status', ['normal', 1])
                ->field('id, config_name, lottery_amount, config_data')
                ->order('lottery_amount ASC')
                ->select();

            // 过滤演示/兜底类配置，避免在下拉列表造成混淆
            // 规则：名称命中“默认演示/兜底/fallback”的配置不参与下拉展示
            if (is_array($configs) && !empty($configs)) {
                $filtered = [];
                foreach ($configs as $cfg) {
                    $name = isset($cfg['config_name']) ? $cfg['config_name'] : '';
                    if (preg_match('/(默认演示|兜底|fallback)/i', $name)) {
                        continue;
                    }
                    $filtered[] = $cfg;
                }
                $configs = $filtered;
            }
            
            // 为每个配置添加产品数量统计（改为按“活动价自动归集”规则统计，避免仅靠 profit_config_id 导致口径不准）
            foreach ($configs as &$config) {
                $isSupplier = \app\common\library\PermissionService::isSupplier($this->auth->id);
                $isMerchant = \app\common\library\PermissionService::isMerchant($this->auth->id);
                $isAdmin = \app\common\library\PermissionService::isAdmin($this->auth->id);

                // 基础查询：仅统计启用产品
                $query = \think\Db::name('prize')->where('status', 'in', ['normal', 1]);

                // 角色过滤
                if ($this->auth->isSuperAdmin() || $isAdmin) {
                    // 查看全部，无需附加过滤
                } elseif ($isMerchant) {
                    $query = $query->where('merchant_user_id', $this->auth->id);
                } elseif ($isSupplier) {
                    $query = $query->where('supplier_user_id', $this->auth->id);
                } else {
                    $config['product_count'] = 0;
                    unset($config['config_data']);
                    continue;
                }

                // 解析配置的 price_range（如存在），否则按等值金额统计
                $configData = [];
                if (!empty($config['config_data'])) {
                    $tmp = json_decode($config['config_data'], true);
                    if (is_array($tmp)) { $configData = $tmp; }
                }

                if (isset($configData['price_range']) && is_array($configData['price_range']) && isset($configData['price_range']['min']) && isset($configData['price_range']['max'])) {
                    $min = (float)$configData['price_range']['min'];
                    $max = (float)$configData['price_range']['max'];
                    $query = $query->where('activity_price', 'between', [$min, $max]);
                } else {
                    // 等值匹配，容差处理（如数据库端无 between 容差，改用精确等值）
                    $amount = (float)$config['lottery_amount'];
                    $query = $query->where('activity_price', $amount);
                }

                $config['product_count'] = (int)$query->count();
                // 移除config_data字段，减少数据传输量
                unset($config['config_data']);
            }
                
            return json(['code' => 1, 'msg' => '获取成功', 'data' => $configs]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage()]);
        }
    }

    /**
     * 批量添加产品到我的产品
     */
    public function batchAddToMyProducts()
    {
        $request = $this->request;
        $prizeIds = $request->param('prize_ids');
        
        if (empty($prizeIds)) {
            return json(['code' => 0, 'msg' => '请选择要添加的产品']);
        }
        
        if (!is_array($prizeIds)) {
            $prizeIds = explode(',', $prizeIds);
        }
        
        try {
            $currentUserId = $this->auth->id;
            $successCount = 0;
            $errorMessages = [];
            
            \think\Db::startTrans();
            
            foreach ($prizeIds as $prizeId) {
                // 检查产品是否存在
                $prize = \think\Db::name('prize')->where('id', $prizeId)->find();
                if (!$prize) {
                    $errorMessages[] = "产品ID {$prizeId} 不存在";
                    continue;
                }
                
                // 检查是否已经是我的产品
                if ($prize['merchant_user_id'] == $currentUserId) {
                    $errorMessages[] = "产品 {$prize['prize_name']} 已经是您的产品";
                    continue;
                }
                
                // 计算该产品的价池（分润配置）ID，基于活动价自动归类
                $assignedPoolId = \app\common\service\PricePoolService::assignPricePool((float)($prize['activity_price'] ?? 0));
                
                // 检查是否是供应商产品（供应商产品不能被添加到商家产品）
                if (!empty($prize['supplier_user_id']) && empty($prize['merchant_user_id'])) {
                    // 将供应商产品复制为商家产品
                    $newPrizeData = $prize;
                    unset($newPrizeData['id']);
                    $newPrizeData['merchant_user_id'] = $currentUserId;
                    $newPrizeData['supplier_user_id'] = $prize['supplier_user_id']; // 保留供应商信息
                    $newPrizeData['prize_name'] = $prize['prize_name'] . '（我的产品）';
                    // 同步写入价池与分润配置
                    $newPrizeData['profit_config_id'] = $assignedPoolId ?: 0;
                    $newPrizeData['price_pool'] = $assignedPoolId ?: 0;
                    $newPrizeData['createtime'] = time();
                    $newPrizeData['updatetime'] = time();
                    
                    $result = \think\Db::name('prize')->insertGetId($newPrizeData);
                    if ($result) {
                        $successCount++;
                        // 同步写入分润配置的奖品展示（商户奖品）
                        if ($assignedPoolId && intval($assignedPoolId) > 0) {
                            $newPrizeParam = $newPrizeData;
                            $newPrizeParam['id'] = intval($result);
                            $syncRes = $this->addPrizeToConfig(intval($assignedPoolId), $newPrizeParam, 'merchant');
                            if (!$syncRes['success']) {
                                $errorMessages[] = "复制产品 {$prize['prize_name']} 成功，但写入分润配置失败：" . $syncRes['message'];
                            }
                        }
                    } else {
                        $errorMessages[] = "复制产品 {$prize['prize_name']} 失败";
                    }
                } else {
                    // 直接将产品分配给当前用户，并按活动价归池
                    $result = \think\Db::name('prize')
                        ->where('id', $prizeId)
                        ->update([
                            'merchant_user_id' => $currentUserId,
                            'profit_config_id' => $assignedPoolId ?: 0,
                            'price_pool' => $assignedPoolId ?: 0,
                            'updatetime' => time()
                        ]);
                    
                    if ($result) {
                        $successCount++;
                        // 同步写入分润配置的奖品展示（商户奖品）
                        if ($assignedPoolId && intval($assignedPoolId) > 0) {
                            $syncRes = $this->addPrizeToConfig(intval($assignedPoolId), $prize, 'merchant');
                            if (!$syncRes['success']) {
                                // 重复存在视为可接受，不影响主流程
                                if (stripos($syncRes['message'], '已存在') === false) {
                                    $errorMessages[] = "添加产品 {$prize['prize_name']} 成功，但写入分润配置失败：" . $syncRes['message'];
                                }
                            }
                        }
                    } else {
                        $errorMessages[] = "添加产品 {$prize['prize_name']} 失败";
                    }
                }
            }
            
            \think\Db::commit();
            
            $message = "成功添加 {$successCount} 个产品到我的产品";
            if (!empty($errorMessages)) {
                $message .= "，失败信息：" . implode('；', $errorMessages);
            }
            
            return json(['code' => 1, 'msg' => $message]);
            
        } catch (\Exception $e) {
            \think\Db::rollback();
            return json(['code' => 0, 'msg' => '批量添加失败：' . $e->getMessage()]);
        }
    }

    /**
     * 获取当前后台用户的角色类型
     * 返回：admin | supplier | merchant | guest
     */
    protected function getRoleType(): string
    {
        try {
            $uid = (int)$this->auth->id;
            if ($uid <= 0) {
                return 'guest';
            }
            if (\app\common\library\PermissionService::isAdmin($uid)) {
                return 'admin';
            }
            if (\app\common\library\PermissionService::isSupplier($uid)) {
                return 'supplier';
            }
            if (\app\common\library\PermissionService::isMerchant($uid)) {
                return 'merchant';
            }
        } catch (\Throwable $e) {
            // ignore
        }
        return 'guest';
    }

    /**
     * 数据一致性检查
     * @return \think\Response
     */
    public function checkConsistency()
    {
        try {
            // 只允许超级管理员访问
            if (!$this->auth->isSuperAdmin()) {
                return json(['code' => 0, 'msg' => '权限不足，只有超级管理员可以执行数据一致性检查']);
            }

            // 调用数据一致性服务检查所有配置
            $inconsistencies = \app\common\library\DataConsistencyService::checkConsistency();
            
            $issues = [];
            $fixed = [];
            $summary = [];
            
            if (!empty($inconsistencies)) {
                // 发现不一致问题，尝试自动修复
                foreach ($inconsistencies as $inconsistency) {
                    $configId = $inconsistency['config_id'];
                    $configName = $inconsistency['config_name'];
                    
                    // 记录问题
                    foreach ($inconsistency['issues'] as $issue) {
                        $issues[] = "配置{$configId}({$configName}): {$issue}";
                    }
                    
                    // 尝试自动修复
                    $fixResult = \app\common\library\DataConsistencyService::autoFix($configId);
                    if ($fixResult) {
                        $fixed[] = "配置{$configId}({$configName}): 已自动修复数据不一致问题";
                    }
                }
                
                // 再次检查修复结果
                $remainingIssues = \app\common\library\DataConsistencyService::checkConsistency();
                
                $message = '数据一致性检查完成';
                $message .= '，发现 ' . count($issues) . ' 个问题';
                if (!empty($fixed)) {
                    $message .= '，已自动修复 ' . count($fixed) . ' 个问题';
                }
                if (!empty($remainingIssues)) {
                    $message .= '，仍有 ' . count($remainingIssues) . ' 个问题需要手动处理';
                }
                
                $summary['检查的配置数量'] = count($inconsistencies);
                $summary['发现的问题数量'] = count($issues);
                $summary['修复的问题数量'] = count($fixed);
                $summary['剩余问题数量'] = count($remainingIssues);
                
            } else {
                $message = '数据一致性检查完成，所有配置数据一致性良好';
                $summary['检查结果'] = '所有配置数据一致';
            }
            
            return json([
                'code' => 1, 
                'msg' => $message,
                'data' => [
                    'issues' => $issues,
                    'fixed' => $fixed,
                    'summary' => $summary
                ]
            ]);
            
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '数据一致性检查异常：' . $e->getMessage()]);
        }
    }
}
