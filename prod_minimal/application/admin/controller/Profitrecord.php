<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use app\admin\service\ProfitService;

/**
 * 分润记录管理
 *
 * @icon fa fa-money
 */
class Profitrecord extends Backend
{

    /**
     * Profitrecord模型对象
     * @var \app\admin\model\Profitrecord
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Profitrecord;
        
        $this->view->assign("statusList", $this->model->getStatusList());
        $this->view->assign("roleList", $this->getRoleList());
    }

    /**
     * 审核分润记录
     */
    public function audit()
    {
        $params = $this->request->param();
        
        if ($this->request->isPost()) {
            $id = $params['id'] ?? 0;
            $action = $params['action'] ?? '';
            $remark = $params['remark'] ?? '';
            
            if (!$id || !in_array($action, ['approve', 'reject'])) {
                $this->error(__('参数错误'));
            }
            
            $record = $this->model->get($id);
            if (!$record) {
                $this->error(__('记录不存在'));
            }
            
            if (!$record->canAudit()) {
                $this->error(__('该记录不能审核'));
            }
            
            // 使用分润服务处理审核
            $profitService = new \app\admin\service\ProfitService();
            
            try {
                $result = $profitService->auditProfitRecords([$id], $action, $this->auth->id, $remark);
                
                if ($result['success']) {
                    $this->success(__('审核成功'));
                } else {
                    $this->error($result['message'] ?? __('审核失败'));
                }
            } catch (\Exception $e) {
                $this->error($e->getMessage());
            }
        }
        
        $id = $params['id'] ?? 0;
        $record = $this->model->get($id);
        if (!$record) {
            $this->error(__('记录不存在'));
        }
        
        $this->view->assign('record', $record);
        return $this->view->fetch();
    }
    
    /**
     * 批量审核分润记录
     */
    public function batchAudit()
    {
        if ($this->request->isPost()) {
            $ids = $this->request->param('ids');
            $action = $this->request->param('action');
            $remark = $this->request->param('remark', '');
            
            if (empty($ids) || !in_array($action, ['approve', 'reject'])) {
                $this->error(__('参数错误'));
            }
            
            $ids = is_array($ids) ? $ids : explode(',', $ids);
            
            // 使用分润服务处理批量审核
            $profitService = new \app\admin\service\ProfitService();
            
            try {
                $result = $profitService->auditProfitRecords($ids, $action, $this->auth->id, $remark);
                
                if ($result['success']) {
                    $this->success(__('批量审核成功'), '', [
                        'success_count' => $result['success_count'],
                        'fail_count' => $result['fail_count']
                    ]);
                } else {
                    $this->error($result['message'] ?? __('批量审核失败'));
                }
            } catch (\Exception $e) {
                $this->error($e->getMessage());
            }
        }
    }
    
    /**
     * 支付分润记录
     */
    public function pay()
    {
        if ($this->request->isPost()) {
            $ids = $this->request->param('ids');
            $payment_method = $this->request->param('payment_method', 'balance');
            $remark = $this->request->param('remark', '');
            
            if (empty($ids)) {
                $this->error(__('参数错误'));
            }
            
            $ids = is_array($ids) ? $ids : explode(',', $ids);
            
            // 使用分润服务处理支付
            $profitService = new \app\admin\service\ProfitService();
            
            try {
                $result = $profitService->payProfitRecords($ids, $payment_method, $this->auth->id, $remark);
                
                if ($result['success']) {
                    $this->success(__('支付成功'), '', [
                        'success_count' => $result['success_count'],
                        'fail_count' => $result['fail_count'],
                        'total_amount' => $result['total_amount']
                    ]);
                } else {
                    $this->error($result['message'] ?? __('支付失败'));
                }
            } catch (\Exception $e) {
                $this->error($e->getMessage());
            }
        }
    }
    
    /**
     * 获取角色列表
     */
    private function getRoleList()
    {
        return [
            'sheng_daili' => '省代理',
            'shi_daili' => '市代理', 
            'quxian_daili' => '区县代理',
            'shebei_goumaizhe' => '设备购买者',
            'shebei_pushezhe' => '设备铺设者',
            'shiti_shangjia' => '实体商家',
            'jiangpin_gongyingshang' => '奖品供应商'
        ];
    }

    /**
     * 查看
     */
    public function index()
    {
        // 设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);
        if ($this->request->isAjax()) {
            // 如果发送的来源是Selectpage，则转发到Selectpage
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }

            try {
                list($where, $sort, $order, $offset, $limit) = $this->buildparams();
                
                // 获取提现状态筛选参数
                $withdrawStatus = $this->request->param('withdraw_status', '');

                // 构建查询并应用权限过滤：非管理员仅查看自己的分润记录
                $query = $this->model->with(['device', 'profituser']);
                $service = new \app\common\library\ProfitRecordService();
                $service->applyPermissionFilter($query);
                
                // 根据提现状态筛选
                if ($withdrawStatus === 'pending') {
                    // 待提现：已审核通过但订单未核销的分润记录
                    $query->alias('pr')
                        ->join('fa_order o', 'pr.order_id = o.id', 'LEFT')
                        ->where('pr.status', 'approved')
                        ->where('o.verification_status', 0);
                } elseif ($withdrawStatus === 'available') {
                    // 可提现：已审核通过且订单已核销的分润记录
                    $query->alias('pr')
                        ->join('fa_order o', 'pr.order_id = o.id', 'LEFT')
                        ->where('pr.status', 'approved')
                        ->where('o.verification_status', 1);
                }

                $list = $query
                    ->where($where)
                    ->order($sort, $order)
                    ->paginate($limit);

                foreach ($list as $row) {
                    $row->getRelation('device')->visible(['device_id', 'install_location']);
                    $row->getRelation('profituser')->visible(['username', 'nickname']);
                    
                    // 添加提现状态字段
                    if (isset($row->order_id)) {
                        $order = \app\admin\model\Order::get($row->order_id);
                        if ($order) {
                            $row->withdraw_status = ($row->status === 'approved' && $order->verification_status == 1) ? 'available' : 'pending';
                            $row->verification_status = $order->verification_status;
                        } else {
                            $row->withdraw_status = 'unknown';
                            $row->verification_status = 0;
                        }
                    } else {
                        $row->withdraw_status = 'unknown';
                        $row->verification_status = 0;
                    }
                }

                $result = array("total" => $list->total(), "rows" => $list->items());
                return json($result);
            } catch (\Throwable $e) {
                // 兜底：异常时返回空数据，避免前端出现“未知的数据格式”
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }

    /**
     * 统计分润数据
     */
    public function statistics()
    {
        if ($this->request->isAjax()) {
            $startDate = $this->request->param('start_date');
            $endDate = $this->request->param('end_date');
            $role = $this->request->param('role');
            
            $where = [];
            
            if ($startDate) {
                $where['createtime'] = ['>=', strtotime($startDate)];
            }
            if ($endDate) {
                $where['createtime'] = ['<=', strtotime($endDate . ' 23:59:59')];
            }
            if ($role) {
                $where['profit_role'] = $role;
            }
            
            // 总分润金额
            $totalAmount = floatval($this->model->where($where)->sum('profit_amount') ?: 0);
            
            // 按角色统计
            $roleStats = $this->model->field('profit_role, sum(profit_amount) as total_amount, count(*) as count')
                ->where($where)
                ->group('profit_role')
                ->select();
            
            // 转换数值类型
            foreach ($roleStats as &$item) {
                $item['total_amount'] = floatval($item['total_amount'] ?: 0);
                $item['count'] = intval($item['count'] ?: 0);
            }
            
            // 按用户统计前10名
            $userStats = $this->model->field('profit_user_id, sum(profit_amount) as total_amount, count(*) as count')
                ->with('profituser')
                ->where($where)
                ->group('profit_user_id')
                ->order('total_amount', 'desc')
                ->limit(10)
                ->select();
                
            // 转换数值类型
            foreach ($userStats as &$item) {
                $item['total_amount'] = floatval($item['total_amount'] ?: 0);
                $item['count'] = intval($item['count'] ?: 0);
            }
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'total_amount' => $totalAmount,
                    'role_stats' => $roleStats,
                    'user_stats' => $userStats
                ]
            ]);
        }
        
        return $this->view->fetch();
    }

    /**
     * 验证分润记录页面
     */
    public function validateRecord()
    {
        if ($this->request->isPost()) {
            $ids = $this->request->post('ids');
            $type = $this->request->post('type', 'record');
            
            if (empty($ids)) {
                $this->error('请提供要验证的记录ID');
            }
            
            // 确保ids是数组格式
            if (!is_array($ids)) {
                $ids = explode(',', $ids);
            }
            $ids = array_map('trim', $ids);
            $ids = array_filter($ids);
            
            try {
                if ($type === 'batch') {
                    $result = ProfitService::batchValidateProfitRecords($ids);
                } else {
                    $result = ProfitService::validateProfitRecord($ids[0]);
                }
                
                $this->success('验证完成', null, $result);
            } catch (\Exception $e) {
                $this->error('验证失败：' . $e->getMessage());
            }
        }
        
        return $this->view->fetch();
    }
    public function export()
    {
        $ids = $this->request->param("ids");
        $list = $this->model->with(['device', 'profituser'])->where('id', 'in', $ids)->select();
        
        $header = ['订单ID', '设备ID', '用户ID', '总金额', '分润用户', '分润角色', '分润比例', '分润金额', '状态', '创建时间'];
        $data = [];
        
        foreach ($list as $item) {
            $data[] = [
                $item->order_id,
                $item->device_id,
                $item->user_id,
                $item->total_amount,
                $item->profituser ? $item->profituser->nickname : '',
                $item->profit_role,
                $item->profit_percentage . '%',
                $item->profit_amount,
                $item->status ? '已结算' : '未结算',
                date('Y-m-d H:i:s', $item->createtime)
            ];
        }
        
        // 这里需要实现Excel导出功能，简单起始返回CSV格式
        $filename = '分润记录_' . date('Y-m-d_H-i-s') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);
        
        $output = fopen('php://output', 'w');
        fputcsv($output, $header);
        foreach ($data as $row) {
            fputcsv($output, $row);
        }
        fclose($output);
        exit;
    }

    /**
     * 详情
     */
    public function detail($ids = null)
    {
        $row = $this->model->with(['device', 'profituser'])->get($ids);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        
        $this->view->assign("row", $row);
        return $this->view->fetch();
    }

}
