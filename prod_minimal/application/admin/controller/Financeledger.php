<?php

namespace app\admin\controller;

use app\common\controller\Backend;

/**
 * 资金流水
 *
 * @icon fa fa-file-text
 */
class Financeledger extends Backend
{
    /**
     * @var \app\admin\model\FinanceLedger
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\FinanceLedger;
    }

    /**
     * 列表
     */
    public function index()
    {
        $this->request->filter(['strip_tags', 'trim']);
        if ($this->request->isAjax()) {
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            try {
                list($where, $sort, $order, $offset, $limit) = $this->buildparams();

                // 非超级管理员：仅查看自己的流水
                $isSuperAdmin = $this->auth->isSuperAdmin();
                $currentUid = (int)$this->auth->id;
                $query = $this->model->where($where);
                if (!$isSuperAdmin && $currentUid) {
                    $query = $query->where('admin_id', '=', $currentUid);
                }

                $list = $query->order($sort, $order)->paginate($limit);

                foreach ($list as $row) {
                    $row->visible(['id','admin_id','type','amount','source_type','source_id','balance_after','remark','createtime']);
                }

                $result = array("total" => $list->total(), "rows" => $list->items());
                return json($result);
            } catch (\Throwable $e) {
                // 容错：缺表或查询异常时返回空列表，避免500
                try { \think\Log::warning('Financeledger@index fallback empty list: ' . $e->getMessage()); } catch (\Throwable $ignore) {}
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }
}