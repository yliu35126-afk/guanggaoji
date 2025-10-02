<?php

namespace app\admin\controller;

use app\common\controller\Backend;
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
       protected $noNeedLogin = [];
    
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
}
