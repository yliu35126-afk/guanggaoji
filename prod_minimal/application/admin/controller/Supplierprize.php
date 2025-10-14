<?php

namespace app\admin\controller;

use app\common\controller\Backend;

/**
 * 供应商奖品管理
 *
 * @icon fa fa-gift
 */
class Supplierprize extends Backend
{

    /**
     * Prize模型对象
     * @var \app\admin\model\Prize
     */
    protected $model = null;
    protected $dataLimitField = 'id';  // 设置数据权限字段

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Prize;
        // 为视图赋值状态列表，供 index.html 使用
        $this->view->assign("statusList", $this->model->getStatusList());
    }

    /**
     * 供应商用户选择页面 - selectpage接口
     */
    public function selectpage()
    {
        // 获取Admin模型实例
        $adminModel = new \app\admin\model\Admin();
        
        // 获取供应商用户ID列表
        $supplierIds = $adminModel->getSupplierUserIds();
        
        // 设置数据限制
        $this->dataLimitField = 'id';
        
        // 创建Admin模型查询
        $this->model = new \app\admin\model\Admin();
        $this->model = $this->model->where('id', 'in', $supplierIds);
        
        return parent::selectpage();
    }
}