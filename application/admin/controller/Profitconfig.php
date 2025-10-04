<?php

namespace app\admin\controller;

use app\common\controller\Backend;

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
            
            if (!isset($params['role_amounts']) || !is_array($params['role_amounts'])) {
                $this->error('请设置角色分润金额');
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
        
        if ($this->request->isPost()) {
            $params = $this->request->post();
            
            if (!isset($params['row']['config_name']) || !$params['row']['config_name']) {
                $this->error('请输入配置名称');
            }
            
            if (!isset($params['role_amounts']) || !is_array($params['role_amounts'])) {
                $this->error('请设置角色分润金额');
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


}
