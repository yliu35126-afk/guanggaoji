<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use app\common\library\DataConsistencyService;
use think\Db;
use Exception;

/**
 * 分润配置管理
 *
 * @icon fa fa-circle-o
 */
class Profitconfig extends Backend
{

    /**
     * Profitconfig模型对象
     * @var \app\admin\model\Profitconfig
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Profitconfig;
        
        // 检查是否为管理员
        $isAdmin = \app\common\library\PermissionService::isAdmin($this->auth->id);
        $this->view->assign("isAdmin", $isAdmin);
        
        // 获取所有正常状态的角色组
        $roleGroups = \app\admin\model\AuthGroup::where('status', 'normal')->select();
        $roleGroupList = [];
        foreach ($roleGroups as $group) {
            $roleGroupList[$group->id] = $group->name;
        }
        $this->view->assign("roleGroupList", $roleGroupList);
    }

    /**
     * 添加
     */
    public function add()
    {
        // 权限检查：只有管理员可以添加分润配置
        if (!\app\common\library\PermissionService::isAdmin($this->auth->id)) {
            $this->error('只有管理员可以添加分润配置');
        }
        
        if ($this->request->isPost()) {
            $params = $this->request->post();
            
            if (!isset($params['row']['config_name']) || !$params['row']['config_name']) {
                $this->error('请输入配置名称');
            }
            
            // 放宽校验：角色分润金额可选，允许仅保存基础信息与奖品配置
            // 若未提供角色分润金额，则按空角色集构建配置
            if (!isset($params['role_amounts']) || !is_array($params['role_amounts'])) {
                $params['role_amounts'] = [];
            }
            
            // 构建优化的分润配置数据结构
            $configData = $this->buildProfitConfigData($params);
            
            // 验证分润配置的完整性
            $validation = $this->validateProfitConfig($configData);
            if (!$validation['valid']) {
                $this->error($validation['message']);
            }
            
            $data = [
                'config_name' => $params['row']['config_name'],
                'lottery_amount' => floatval($params['row']['lottery_amount'] ?? 0),
                'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE),
                'status' => 1,
                'createtime' => time(),
                'updatetime' => time()
            ];
            
            if ($this->model->save($data)) {
                $this->success();
            } else {
                $this->error('保存失败');
            }
        }
        
        return $this->view->fetch();
    }

    /**
     * 构建优化的分润配置数据结构
     * 支持多层级分润关系和继承机制
     */
    private function buildProfitConfigData($params)
    {
        // 使用分润服务构建配置数据
        $profitService = new \app\admin\service\ProfitService();
        return $profitService->buildProfitConfigData($params);
    }
    
    /**
     * 映射角色名称到层级键值
     */
    private function mapRoleToHierarchy($roleName)
    {
        // 使用分润服务映射角色层级
        $profitService = new \app\admin\service\ProfitService();
        return $profitService->mapRoleToHierarchy($roleName);
    }
    
    /**
     * 获取角色在层级中的级别
     */
    private function getHierarchyLevel($roleKey, $hierarchyLevels)
    {
        // 使用分润服务获取层级等级
        $profitService = new \app\admin\service\ProfitService();
        return $profitService->getHierarchyLevel($roleKey, $hierarchyLevels);
    }
    
    /**
     * 验证分润配置的完整性
     */
    private function validateProfitConfig($configData)
    {
        // 使用分润服务验证配置
        $profitService = new \app\admin\service\ProfitService();
        return $profitService->validateProfitConfigData($configData);
    }
    
    /**
     * 验证层级关系完整性
     */
    private function validateHierarchyIntegrity($roles, &$result)
    {
        // 使用分润服务验证层级关系
        $profitService = new \app\admin\service\ProfitService();
        $validation = $profitService->validateHierarchyIntegrity($roles);
        
        if (!$validation['valid']) {
            $result['valid'] = false;
            $result['message'] = $validation['message'];
        }
        
        if (!empty($validation['warnings'])) {
            foreach ($validation['warnings'] as $warning) {
                \think\Log::warning($warning);
            }
        }
    }

    /**
     * 编辑
     */
    public function edit($ids = null)
    {
        // 权限检查：只有管理员可以编辑分润配置
        if (!\app\common\library\PermissionService::isAdmin($this->auth->id)) {
            $this->error('只有管理员可以编辑分润配置');
        }
        
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        
        // 系统兜底保护：名称或被兜底设备引用的模板不可编辑
        try {
            $fallbackIds = [];
            $fallbackDeviceId = \think\Config::get('default_fallback.fallback_device_id') ?: 'DEV_TEST_DEFAULT';
            $fallback = \think\Db::name('device')
                ->where('device_id', $fallbackDeviceId)
                ->field('profit_config_ids')
                ->find();
            if ($fallback && !empty($fallback['profit_config_ids'])) {
                $arr = json_decode($fallback['profit_config_ids'], true);
                if (is_array($arr)) {
                    $fallbackIds = array_map('intval', $arr);
                }
            }
            $isFallbackName = (stripos($row['config_name'], '兜底') !== false) || (stripos($row['config_name'], '系统兜底') !== false) || (stripos($row['config_name'], 'fallback') !== false);
            $isReferencedByFallback = in_array(intval($row['id']), $fallbackIds, true);
            if ($isFallbackName || $isReferencedByFallback) {
                $this->error('系统兜底模板不可编辑');
            }
        } catch (\Throwable $ignore) { /* noop */ }
        
        if ($this->request->isPost()) {
            $params = $this->request->post();
            
            if (!isset($params['row']['config_name']) || !$params['row']['config_name']) {
                $this->error('请输入配置名称');
            }
            
            // 放宽校验：角色分润金额可选
            if (!isset($params['role_amounts']) || !is_array($params['role_amounts'])) {
                $params['role_amounts'] = [];
            }
            
            // 构建优化的分润配置数据结构
            $configData = $this->buildProfitConfigData($params);
            
            // 验证分润配置的完整性
            $validation = $this->validateProfitConfig($configData);
            if (!$validation['valid']) {
                $this->error($validation['message']);
            }
            
            $data = [
                'config_name' => $params['row']['config_name'],
                'lottery_amount' => floatval($params['row']['lottery_amount'] ?? 0),
                'config_data' => json_encode($configData, JSON_UNESCAPED_UNICODE)
            ];
            
            if ($row->save($data)) {
                $this->success();
            } else {
                $this->error('保存失败');
            }
        }
        
        // 解析配置数据用于编辑
        $configData = json_decode($row->config_data, true);
        $roleAmounts = [];
        
        if ($configData) {
            // 兼容新旧数据格式
            if (isset($configData['version']) && $configData['version'] === '2.0') {
                // 新格式：从roles中提取数据
                if (isset($configData['roles'])) {
                    foreach ($configData['roles'] as $roleKey => $role) {
                        if (isset($role['role_id']) && isset($role['amount'])) {
                            $roleAmounts[$role['role_id']] = $role['amount'];
                        }
                    }
                }
            } else {
                // 旧格式：兼容处理
                foreach ($configData as $key => $item) {
                    // 跳过非角色配置的数据（如奖品数据）
                    if ($key === 'prizes' || !is_array($item)) {
                        continue;
                    }
                    
                    // 检查是否包含角色配置字段
                    if (isset($item['role_id']) && isset($item['amount'])) {
                        $roleAmounts[$item['role_id']] = $item['amount'];
                    }
                }
            }
        }
        
        $this->view->assign("row", $row);
        $this->view->assign("roleAmounts", $roleAmounts);
        return $this->view->fetch();
    }

    /**
     * 默认生成的控制器所继承的父类中有index/add/edit/del/multi五个基础方法、destroy/restore/recyclebin三个回收站方法
     * 因此在当前控制器中可不用编写增删改查的代码,除外需要自己控制这部分逻辑
     * 需要将application/admin/library/traits/Backend.php中对应的方法复制到当前控制器,然后进行修改
     */
     
    /**
     * 获取分润配置详情
     */
    public function detail()
    {
        $id = $this->request->get('id');
        if (empty($id)) {
            $this->error('参数错误');
        }
        
        $config = $this->model->get($id);
        if (!$config) {
            $this->error('配置不存在');
        }
        
        $this->success('获取成功', null, [
            'id' => $config->id,
            'config_name' => $config->config_name,
            'lottery_amount' => $config->lottery_amount,
            'config_data' => $config->config_data,
            'status' => $config->status
        ]);
    }

    /**
     * 删除（加兜底保护）
     * 后台关于系统兜底的分润模板不可删除：
     * - 名称包含“兜底/系统兜底/fallback”的模板
     * - 被系统兜底设备 DEV_TEST_DEFAULT 引用的模板
     */
    public function del($ids = null)
    {
        // 确保系统演示模板(ID=26)处于可见状态（若被软删则自动恢复）
        $this->ensureSystemDemoConfig26();
        if (!$this->request->isPost()) {
            $this->error(__("Invalid parameters"));
        }
        $ids = $ids ?: $this->request->post("ids");
        if (empty($ids)) {
            $this->error(__('Parameter %s can not be empty', 'ids'));
        }

        // 硬性保护：ID为26的系统分润配置禁止删除（无论单删或批量）
        try {
            $rawIds = is_array($ids) ? $ids : explode(',', (string)$ids);
            $intIds = array_map(function($v){ return intval($v); }, $rawIds);
            if (in_array(26, $intIds, true)) {
                $this->error('系统分润配置不可删除');
            }
        } catch (\Throwable $e) {
            // 忽略解析异常，继续后续保护逻辑
        }

        $pk = $this->model->getPk();
        $list = $this->model->where($pk, 'in', $ids)->select();

        // 读取兜底设备绑定的模板IDs
        $fallbackIds = [];
        try {
            $fallback = Db::name('device')
                ->where('device_id', \think\Config::get('default_fallback.fallback_device_id') ?: 'DEV_TEST_DEFAULT')
                ->field('profit_config_ids')
                ->find();
            if ($fallback && !empty($fallback['profit_config_ids'])) {
                $arr = json_decode($fallback['profit_config_ids'], true);
                if (is_array($arr)) {
                    // 统一为整型，便于比较
                    $fallbackIds = array_map('intval', $arr);
                }
            }
        } catch (\Throwable $e) {
            // 忽略读取失败，fallbackIds 为空则仅基于名称保护
            $fallbackIds = [];
        }

        // 兜底保护：名称/引用命中即禁止删除
        foreach ($list as $config) {
            $id = isset($config[$pk]) ? intval($config[$pk]) : 0;
            $name = isset($config['config_name']) ? (string)$config['config_name'] : '';
            $isFallbackName = (stripos($name, '兜底') !== false) || (stripos($name, '系统兜底') !== false) || (stripos($name, 'fallback') !== false);
            $isReferencedByFallback = $id > 0 && in_array($id, $fallbackIds, true);
            if ($isFallbackName || $isReferencedByFallback) {
                $this->error('系统分润配置不可删除');
            }
        }

        // 执行删除
        $count = 0;
        Db::startTrans();
        try {
            foreach ($list as $item) {
                $count += $item->delete();
            }
            Db::commit();
        } catch (Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }

        $this->success("删除成功" . $count . "条");
    }

    /**
     * 真实删除（永久删除，含兜底保护与ID=26硬保护）
     */
    public function destroy($ids = null)
    {
        // 确保系统演示模板(ID=26)处于可见状态（若被软删则自动恢复）
        $this->ensureSystemDemoConfig26();
        if (!$this->request->isPost()) {
            $this->error(__("Invalid parameters"));
        }
        $ids = $ids ?: $this->request->post('ids');
        if (empty($ids)) {
            $this->error(__('Parameter %s can not be empty', 'ids'));
        }

        // 硬性保护：ID为26禁止彻底删除
        try {
            $rawIds = is_array($ids) ? $ids : explode(',', (string)$ids);
            $intIds = array_map(function($v){ return intval($v); }, $rawIds);
            if (in_array(26, $intIds, true)) {
                $this->error('系统分润配置不可彻底删除');
            }
        } catch (\Throwable $e) { /* noop */ }

        $pk = $this->model->getPk();
        // 预取仅在回收站中的记录，且限定在本次选择的IDs
        $list = $this->model->onlyTrashed()->where($pk, 'in', $ids)->select();

        // 读取兜底设备绑定的模板IDs，用于保护被引用的模板
        $fallbackIds = [];
        try {
            $fallback = Db::name('device')
                ->where('device_id', \think\Config::get('default_fallback.fallback_device_id') ?: 'DEV_TEST_DEFAULT')
                ->field('profit_config_ids')
                ->find();
            if ($fallback && !empty($fallback['profit_config_ids'])) {
                $arr = json_decode($fallback['profit_config_ids'], true);
                if (is_array($arr)) {
                    $fallbackIds = array_map('intval', $arr);
                }
            }
        } catch (\Throwable $e) { /* noop */ }

        // 兜底保护：名称/引用命中即禁止彻底删除
        foreach ($list as $config) {
            $id = isset($config[$pk]) ? intval($config[$pk]) : 0;
            $name = isset($config['config_name']) ? (string)$config['config_name'] : '';
            $isFallbackName = (stripos($name, '兜底') !== false) || (stripos($name, '系统兜底') !== false) || (stripos($name, 'fallback') !== false);
            $isReferencedByFallback = $id > 0 && in_array($id, $fallbackIds, true);
            if ($isFallbackName || $isReferencedByFallback) {
                $this->error('系统分润配置不可彻底删除');
            }
        }

        // 执行永久删除
        $count = 0;
        Db::startTrans();
        try {
            foreach ($list as $item) {
                $count += $item->delete(true);
            }
            Db::commit();
        } catch (Exception $e) {
            Db::rollback();
            $this->error($e->getMessage());
        }

        if ($count) {
            $this->success('彻底删除成功' . $count . '条');
        }
        $this->error(__('No rows were deleted'));
    }

    /**
     * 查看（隐藏系统兜底模板）
     */
    public function index()
    {
        if ($this->request->isAjax()) {
            // 列表加载前确保系统演示模板(ID=26)可见（软删自动恢复）
            $this->ensureSystemDemoConfig26();
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();
            $model = $this->model;
            
            // 隐藏系统兜底模板：名称包含“兜底/系统兜底/fallback”的不展示
            // 特例：始终包含ID=26，便于验证演示配置
            $model = $model->where(function($q) {
                $q->where(function($q2){
                    $q2->where('config_name', 'not like', '%兜底%')
                       ->where('config_name', 'not like', '%系统兜底%')
                       ->where('config_name', 'not like', '%fallback%');
                })->whereOr('id', 26);
            });
            
            // 隐藏被系统兜底设备 DEV_TEST_DEFAULT 引用的模板
            try {
                $fallback = \think\Db::name('device')
                    ->where('device_id', \think\Config::get('default_fallback.fallback_device_id') ?: 'DEV_TEST_DEFAULT')
                    ->field('profit_config_ids')
                    ->find();
                if ($fallback && !empty($fallback['profit_config_ids'])) {
                    $arr = json_decode($fallback['profit_config_ids'], true);
                    if (is_array($arr) && !empty($arr)) {
                        $ids = array_map('intval', $arr);
                        // 过滤兜底设备引用的模板，但保留ID=26作为可见特例
                        $model = $model->where(function($q) use ($ids) {
                            $q->where('id', 'not in', $ids)
                              ->whereOr('id', 26);
                        });
                    }
                }
            } catch (\Throwable $ignore) { /* noop */ }
            
            $list = $model->where($where)->order($sort, $order)->paginate($limit);
            $items = $list->items();
            // 新增：为每个配置添加产品数量统计（仅统计启用状态的奖品）
            foreach ($items as &$row) {
                $idVal = 0;
                if (is_array($row)) {
                    $idVal = isset($row['id']) ? intval($row['id']) : 0;
                } elseif (is_object($row)) {
                    $idVal = isset($row->id) ? intval($row->id) : 0;
                }
                try {
                    $row['prize_count'] = (int)\think\Db::name('prize')
                        ->where('profit_config_id', $idVal)
                        ->where('status', 1)
                        ->count();
                } catch (\Throwable $e) {
                    $row['prize_count'] = 0;
                }
            }
            $result = array('total' => $list->total(), 'rows' => $items);
            return json($result);
        }
        return $this->view->fetch();
    }

    /**
     * 批量补齐分润配置中的奖品活动价
     * GET /admin/profitconfig/fixActivityPrice
     */
    public function fixActivityPrice()
    {
        if (!$this->auth || !$this->auth->isSuperAdmin()) {
            return json(['code' => 0, 'msg' => '没有权限执行此维护操作']);
        }

        $updatedConfigs = 0;
        $updatedPrizes = 0;
        $summary = [];

        try {
            $configs = \think\Db::name('profit_config')
                ->field('id, config_name, lottery_amount, config_data, status')
                ->select();

            foreach ($configs as $cfg) {
                $cfgId = intval($cfg['id']);
                $lotteryAmount = isset($cfg['lottery_amount']) ? floatval($cfg['lottery_amount']) : 0.0;
                $data = [];
                try { $data = !empty($cfg['config_data']) ? json_decode($cfg['config_data'], true) : []; } catch (\Throwable $e) { $data = []; }
                if (!is_array($data)) { $data = []; }

                $changed = false;
                $fixItem = function (&$item) use ($lotteryAmount, $cfgId, &$changed, &$updatedPrizes) {
                    $pid = intval($item['id'] ?? 0);
                    if ($pid <= 0) { return; }
                    $row = \think\Db::name('prize')->where('id', $pid)->find();
                    $rowActivity = isset($row['activity_price']) ? floatval($row['activity_price']) : 0.0;
                    $itemActivity = isset($item['activity_price']) ? floatval($item['activity_price']) : (isset($item['price']) ? floatval($item['price']) : 0.0);
                    $final = $rowActivity > 0 ? $rowActivity : ($itemActivity > 0 ? $itemActivity : ($lotteryAmount > 0 ? $lotteryAmount : (isset($row['original_price']) ? floatval($row['original_price']) : floatval($item['original_price'] ?? 0))));
                    if (!isset($item['activity_price']) || abs(floatval($item['activity_price']) - $final) > 0.0001) {
                        $item['activity_price'] = $final;
                        $changed = true;
                        $updatedPrizes++;
                    }
                    // 同步标准字段
                    if (!isset($item['name']) && isset($row['prize_name'])) { $item['name'] = (string)$row['prize_name']; $changed = true; }
                    if (!isset($item['image']) && isset($row['prize_image'])) { $item['image'] = (string)$row['prize_image']; $changed = true; }
                };

                if (isset($data['prizes']['supplier']['data']) && is_array($data['prizes']['supplier']['data'])) {
                    foreach ($data['prizes']['supplier']['data'] as &$it) { $fixItem($it); }
                    unset($it);
                }
                if (isset($data['prizes']['merchant']['data']) && is_array($data['prizes']['merchant']['data'])) {
                    foreach ($data['prizes']['merchant']['data'] as &$it) { $fixItem($it); }
                    unset($it);
                }

                if ($changed) {
                    \think\Db::name('profit_config')->where('id', $cfgId)->update([
                        'config_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                        'updatetime' => time(),
                    ]);
                    $updatedConfigs++;
                    $summary[] = ['config_id' => $cfgId, 'config_name' => $cfg['config_name']];
                }
            }

            return json([
                'code' => 1,
                'msg' => '补齐完成',
                'data' => [
                    'updated_configs' => $updatedConfigs,
                    'updated_prizes' => $updatedPrizes,
                    'configs' => $summary
                ]
            ]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '维护异常：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 确保系统演示模板(ID=26)存在且未被软删；若处于回收站则自动 restore
     */
    protected function ensureSystemDemoConfig26()
    {
        try {
            $pk = $this->model->getPk();
            // 尝试在包含软删除的集合中查询
            $row = $this->model->withTrashed()->where($pk, 26)->find();
            if ($row) {
                // 如果存在且处于软删除状态，自动恢复
                if (method_exists($row, 'getAttr')) {
                    $deletetime = $row->getAttr('deletetime');
                } else {
                    $deletetime = isset($row['deletetime']) ? $row['deletetime'] : null;
                }
                if (!empty($deletetime)) {
                    try { $row->restore(); } catch (\Throwable $e) { /* noop */ }
                }
                // 已存在：确保抽奖金额为0.01，补全必要的配置结构
                try {
                    $lotteryAmount = method_exists($row, 'getAttr') ? $row->getAttr('lottery_amount') : (isset($row['lottery_amount']) ? $row['lottery_amount'] : null);
                    $configDataRaw = method_exists($row, 'getAttr') ? $row->getAttr('config_data') : (isset($row['config_data']) ? $row['config_data'] : null);
                    $cfg = [];
                    if (!empty($configDataRaw)) {
                        try { $cfg = json_decode($configDataRaw, true) ?: []; } catch (\Throwable $e) { $cfg = []; }
                    }
                    $needUpdate = false;
                    if ((string)$lotteryAmount !== '0.01') {
                        $needUpdate = true;
                    }
                    if (!isset($cfg['roles'])) { $cfg['roles'] = []; $needUpdate = true; }
                    if (!isset($cfg['prizes'])) {
                        $cfg['prizes'] = [
                            'supplier' => ['data' => []],
                            'merchant' => ['data' => []],
                        ];
                        $needUpdate = true;
                    }
                    if ($needUpdate) {
                        \think\Db::name('profit_config')->where('id', 26)->update([
                            'lottery_amount' => 0.01,
                            'config_data' => json_encode($cfg, JSON_UNESCAPED_UNICODE),
                            'updatetime' => time(),
                            'status' => 1,
                        ]);
                    }
                } catch (\Throwable $e) { /* noop */ }
                return; // 已存在则不再插入新记录
            }

            // 若不存在（可能被彻底删除），尝试以最小必需字段重建一个演示模板
            // 注意：若表结构中有非空约束字段，请按默认值插入；失败将被静默忽略
            try {
                \think\Db::name('profit_config')->insert([
                    'id' => 26,
                    'config_name' => '系统演示模板',
                    'lottery_amount' => 0.01,
                    'config_data' => json_encode([
                        'roles' => [],
                        'prizes' => [
                            'supplier' => ['data' => []],
                            'merchant' => ['data' => []],
                        ],
                    ], JSON_UNESCAPED_UNICODE),
                    'status' => 1,
                ]);
            } catch (\Throwable $e) { /* noop */ }
        } catch (\Throwable $ignore) { /* noop */ }
    }

    /**
     * 设为默认（同价位仅允许一个默认，其他清除 isDefault 标记）
     */
    public function setdefault($ids = null)
    {
        // 权限检查：只有管理员可以操作
        if (!\app\common\library\PermissionService::isAdmin($this->auth->id)) {
            return json(['code' => 0, 'msg' => '只有管理员可以执行此操作', 'data' => null]);
        }
        $id = intval($ids);
        $row = $this->model->get($id);
        if (!$row) {
            return json(['code' => 0, 'msg' => '配置不存在', 'data' => null]);
        }
        try {
            $lotteryAmount = isset($row['lottery_amount']) ? $row['lottery_amount'] : null;
            // 将当前配置标记为默认
            $cfgData = [];
            if (!empty($row['config_data'])) {
                try { $cfgData = json_decode($row['config_data'], true) ?: []; } catch (\Throwable $e) { $cfgData = []; }
            }
            $cfgData['isDefault'] = true;
            \think\Db::name('profit_config')->where('id', $id)->update([
                'config_data' => json_encode($cfgData, JSON_UNESCAPED_UNICODE),
                'updatetime' => time(),
                'status' => 1, // 设为默认时自动启用
            ]);
            // 清除同价位其他配置的默认标记
            if ($lotteryAmount !== null) {
                $others = \think\Db::name('profit_config')
                    ->where('id', 'neq', $id)
                    ->where('lottery_amount', $lotteryAmount)
                    ->field('id, config_data')
                    ->select();
                foreach ($others as $o) {
                    $data = [];
                    if (!empty($o['config_data'])) {
                        try { $data = json_decode($o['config_data'], true) ?: []; } catch (\Throwable $e) { $data = []; }
                    }
                    if (isset($data['isDefault'])) {
                        unset($data['isDefault']);
                        \think\Db::name('profit_config')->where('id', intval($o['id']))->update([
                            'config_data' => json_encode($data, JSON_UNESCAPED_UNICODE),
                            'updatetime' => time(),
                        ]);
                    }
                }
            }
            return json(['code' => 1, 'msg' => '已设为默认', 'data' => ['id' => $id]]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '设为默认失败: ' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 下架（禁用配置）
     */
    public function disable($ids = null)
    {
        // 禁用/启用功能已移除，统一返回提示
        return json(['code' => 0, 'msg' => '禁用功能已移除', 'data' => null]);
    }

    /**
     * 启用配置
     */
    public function enable($ids = null)
    {
        // 禁用/启用功能已移除，统一返回提示
        return json(['code' => 0, 'msg' => '启用功能已移除', 'data' => null]);
    }

    /**
     * 完整性检查：返回启用奖品数量是否满足16个
     */
    public function checkintegrity($ids = null)
    {
        // 权限检查：管理员、供应商、商家均可查看
        $id = intval($ids);
        if ($id <= 0) {
            return json(['code' => 0, 'msg' => '参数错误', 'data' => null]);
        }
        try {
            $config = $this->model->get($id);
            if (!$config) {
                return json(['code' => 0, 'msg' => '配置不存在', 'data' => null]);
            }
            $count = (int)\think\Db::name('prize')
                ->where('profit_config_id', $id)
                ->where('status', 1)
                ->count();
            return json(['code' => 1, 'msg' => 'ok', 'data' => ['id' => $id, 'prize_count' => $count, 'ok' => $count >= 16, 'need' => 16]]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '检查失败: ' . $e->getMessage(), 'data' => null]);
        }
    }
    
    /**
     * 检查数据一致性
     */
    public function checkDataConsistency()
    {
        if ($this->request->isPost()) {
            $ids = $this->request->post('ids');
            
            if (empty($ids)) {
                $this->error('请选择要检查的配置');
            }
            
            $configIds = explode(',', $ids);
            $results = [];
            
            foreach ($configIds as $configId) {
                $inconsistencies = DataConsistencyService::checkConsistency($configId);
                if (!empty($inconsistencies)) {
                    $results[] = $inconsistencies[0];
                }
            }
            
            if (empty($results)) {
                $this->success('数据一致性检查通过');
            } else {
                $this->error('发现数据不一致', null, $results);
            }
        }
        
        $this->error('非法请求');
    }
    
    /**
     * 自动修复数据不一致
     */
    public function autofix()
    {
        if ($this->request->isPost()) {
            $ids = $this->request->post('ids');
            
            if (empty($ids)) {
                $this->error('请选择要修复的配置');
            }
            
            $configIds = explode(',', $ids);
            $successCount = 0;
            $failCount = 0;
            
            foreach ($configIds as $configId) {
                if (DataConsistencyService::autoFix($configId)) {
                    $successCount++;
                } else {
                    $failCount++;
                }
            }
            
            if ($failCount > 0) {
                $this->error("修复完成，成功{$successCount}个，失败{$failCount}个");
            } else {
                $this->success("成功修复{$successCount}个配置的数据不一致问题");
            }
        }
        
        $this->error('非法请求');
    }
    
    /**
     * 获取配置的奖品统计
     */
    public function getprizesstats()
    {
        $configId = $this->request->get('config_id');
        
        if (empty($configId)) {
            $this->error('配置ID不能为空');
        }
        
        try {
            // 获取数据库中的奖品统计
            $dbPrizes = Db::name('prize')
                ->where('profit_config_id', $configId)
                ->where('status', 1)
                ->field('id,activity_price,merchant_user_id,supplier_user_id')
                ->select();
            
            $dbStats = [
                'total' => count($dbPrizes),
                'merchant' => 0,
                'supplier' => 0,
                'by_price' => []
            ];
            
            foreach ($dbPrizes as $prize) {
                $price = floatval($prize['activity_price']);
                if (!isset($dbStats['by_price'][$price])) {
                    $dbStats['by_price'][$price] = 0;
                }
                $dbStats['by_price'][$price]++;
                
                if (!empty($prize['merchant_user_id'])) {
                    $dbStats['merchant']++;
                }
                if (!empty($prize['supplier_user_id'])) {
                    $dbStats['supplier']++;
                }
            }
            
            // 获取配置数据中的奖品统计
            $config = Db::name('profit_config')->where('id', $configId)->find();
            $configData = json_decode($config['config_data'], true) ?: [];
            
            $configStats = [
                'total' => 0,
                'merchant' => 0,
                'supplier' => 0,
                'by_price' => []
            ];
            
            if (isset($configData['prizes']['merchant']['data'])) {
                $merchantPrizes = $configData['prizes']['merchant']['data'];
                $configStats['merchant'] = count($merchantPrizes);
                $configStats['total'] += $configStats['merchant'];
                
                foreach ($merchantPrizes as $prize) {
                    $price = floatval($prize['activity_price'] ?? 0);
                    if (!isset($configStats['by_price'][$price])) {
                        $configStats['by_price'][$price] = 0;
                    }
                    $configStats['by_price'][$price]++;
                }
            }
            
            if (isset($configData['prizes']['supplier']['data'])) {
                $supplierPrizes = $configData['prizes']['supplier']['data'];
                $configStats['supplier'] = count($supplierPrizes);
                $configStats['total'] += $configStats['supplier'];
                
                foreach ($supplierPrizes as $prize) {
                    $price = floatval($prize['activity_price'] ?? 0);
                    if (!isset($configStats['by_price'][$price])) {
                        $configStats['by_price'][$price] = 0;
                    }
                    $configStats['by_price'][$price]++;
                }
            }
            
            $this->success('获取成功', null, [
                'config_id' => $configId,
                'config_name' => $config['config_name'],
                'db_stats' => $dbStats,
                'config_stats' => $configStats,
                'consistent' => $dbStats['total'] === $configStats['total'] && 
                              $dbStats['merchant'] === $configStats['merchant'] && 
                              $dbStats['supplier'] === $configStats['supplier']
            ]);
            
        } catch (\Exception $e) {
            $this->error('获取统计失败: ' . $e->getMessage());
        }
    }

}
