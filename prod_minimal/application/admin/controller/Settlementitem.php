<?php

namespace app\admin\controller;

use app\common\controller\Backend;

/**
 * 结算批次子项列表
 */
class Settlementitem extends Backend
{
    /**
     * @var \app\admin\model\Settlementitem
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Settlementitem;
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

                // 额外批次过滤
                $batchId = (int)$this->request->get('batch_id');
                $query = $this->model->where($where);
                if ($batchId) {
                    $query = $query->where('batch_id', '=', $batchId);
                }

                $list = $query->order($sort, $order)->paginate($limit);
                foreach ($list as $row) {
                    $row->visible(['id','batch_id','role_type','subject_id','subject_name','total_amount','total_count','status','createtime']);
                }
                $result = array("total" => $list->total(), "rows" => $list->items());
                return json($result);
            } catch (\Throwable $e) {
                // 容错：表缺失或查询异常时返回空列表，避免500
                try { \think\Log::warning('Settlementitem@index fallback empty list: ' . $e->getMessage()); } catch (\Throwable $ignore) {}
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }
}