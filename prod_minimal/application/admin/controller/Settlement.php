<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

/**
 * 结算管理
 *
 * @icon fa fa-calculator
 */
class Settlement extends Backend
{
    /**
     * @var \app\admin\model\Settlementbatch
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Settlementbatch;
        $this->view->assign('statusList', $this->model->getStatusList());
    }

    /**
     * 批次列表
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
                $list = $this->model->where($where)->order($sort, $order)->paginate($limit);
                $result = array("total" => $list->total(), "rows" => $list->items());
                return json($result);
            } catch (\Throwable $e) {
                // 容错：表缺失或查询异常时返回空列表，避免500
                try { \think\Log::warning('Settlement@index fallback empty list: ' . $e->getMessage()); } catch (\Throwable $ignore) {}
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }

    /**
     * 生成结算批次
     */
    public function generate()
    {
        if (!$this->request->isPost()) {
            $this->error('非法请求');
        }

        $roleType = $this->request->post('role_type'); // merchant|agent
        $start = strtotime($this->request->post('start')) ?: 0;
        $end = strtotime($this->request->post('end')) ?: 0;
        if (!$roleType || !$start || !$end || $end < $start) {
            $this->error('参数不合法');
        }

        // 聚合分润记录（示例：已核销为可结算条件）
        $where = [
            ['createtime', '>=', $start],
            ['createtime', '<=', $end],
        ];
        // 角色过滤：示例用 profit_role 存储的文本或枚举，若字段不同可后续调整
        try {
            $query = Db::name('profit_record')->where($where);
            if ($roleType === 'merchant') {
                $query = $query->where('profit_role', 'merchant');
            } elseif ($roleType === 'agent') {
                $query = $query->where('profit_role', 'agent');
            }
            // 可结算口径：分润记录已审核通过且订单已核销
            // pr.status = 'approved' 且 join fa_order.verification_status = 1
            try {
                $query = $query->alias('pr')
                    ->join('fa_order o', 'pr.order_id = o.id', 'LEFT')
                    ->where('pr.status', 'approved')
                    ->where('o.verification_status', 1);
            } catch (\Throwable $ignore) {}

            $totalAmount = (float)$query->sum('profit_amount');
            $totalCount = (int)$query->count();
        } catch (\Throwable $e) {
            $this->error('聚合失败：' . $e->getMessage());
        }

        // 创建批次
        $batchNo = 'S' . date('YmdHis') . mt_rand(100, 999);
        $data = [
            'batch_no'     => $batchNo,
            'role_type'    => $roleType,
            'start_time'   => $start,
            'end_time'     => $end,
            'total_amount' => round($totalAmount, 2),
            'total_count'  => $totalCount,
            'status'       => 'pending',
            'admin_id'     => $this->auth->id,
            'remark'       => '系统生成结算批次',
            'createtime'   => time(),
            'updatetime'   => time(),
        ];

        try {
            $this->model->allowField(true)->save($data);
        } catch (\Throwable $e) {
            $this->error('保存失败：' . $e->getMessage());
        }

        $this->success('批次已生成', null, ['batch_id' => $this->model->id, 'batch_no' => $batchNo]);
    }

    /**
     * 批次详情（按结算对象维度）
     */
    public function detail($ids = null)
    {
        $batch = $this->model->get($ids);
        if (!$batch) {
            $this->error('批次不存在');
        }

        // 若无子项则生成（按 user_id 汇总）
        $itemModel = new \app\admin\model\Settlementitem();
        $exists = Db::name('settlement_batch_item')->where('batch_id', $batch->id)->count();
        if (!$exists) {
            try {
                $query = Db::name('profit_record')->alias('pr')
                    ->join('fa_order o', 'pr.order_id = o.id', 'LEFT')
                    ->where('pr.createtime', '>=', $batch->start_time)
                    ->where('pr.createtime', '<=', $batch->end_time)
                    ->where('pr.status', 'approved')
                    ->where('o.verification_status', 1);
                if ($batch->role_type === 'merchant') {
                    $query = $query->where('pr.profit_role', 'merchant');
                } else {
                    $query = $query->where('pr.profit_role', 'agent');
                }

                // 分组聚合（结算对象维度：user_id）
                $groups = $query->field('pr.user_id as subject_id, SUM(pr.profit_amount) as total_amount, COUNT(1) as total_count')
                    ->group('pr.user_id')->select();

                foreach ($groups as $g) {
                    $itemModel->allowField(true)->save([
                        'batch_id'     => $batch->id,
                        'role_type'    => $batch->role_type,
                        'subject_id'   => $g['subject_id'] ?? 0,
                        'subject_name' => '',
                        'total_amount' => round((float)$g['total_amount'], 2),
                        'total_count'  => (int)$g['total_count'],
                        'status'       => 'pending',
                        'createtime'   => time(),
                        'updatetime'   => time(),
                    ]);
                }
            } catch (\Throwable $e) {
                $this->error('生成子项失败：' . $e->getMessage());
            }
        }

        $this->view->assign('batch', $batch);
        return $this->view->fetch();
    }

    /**
     * 执行结算（写入资金流水并标记批次与子项为已结算）
     */
    public function execute($ids = null)
    {
        $batch = $this->model->get($ids);
        if (!$batch) {
            $this->error('批次不存在');
        }
        if ($batch->status !== 'pending') {
            $this->error('仅支持待结算批次');
        }

        Db::startTrans();
        try {
            $items = Db::name('settlement_batch_item')->where('batch_id', $batch->id)->select();
            foreach ($items as $item) {
                // 平台层资金流水（支出）
                Db::name('finance_ledger')->insert([
                    'admin_id'      => $this->auth->id,
                    'type'          => 'expense',
                    'amount'        => round((float)$item['total_amount'], 2),
                    'source_type'   => 'settlement',
                    'source_id'     => (int)$batch->id,
                    'balance_after' => null,
                    'remark'        => '结算批次 ' . $batch->batch_no . ' 对象ID ' . $item['subject_id'],
                    'createtime'    => time(),
                    'updatetime'    => time(),
                ]);

                // 对象账户落账：钱包余额增加，记录余额快照
                $accountType = $batch->role_type === 'agent' ? 'agent' : 'merchant';
                $subjectId = (int)$item['subject_id'];

                // 确保账户存在
                $account = Db::name('wallet_account')
                    ->where('user_id', $subjectId)
                    ->where('account_type', $accountType)
                    ->find();
                if (!$account) {
                    Db::name('wallet_account')->insert([
                        'user_id'      => $subjectId,
                        'account_type' => $accountType,
                        'balance'      => 0,
                        'frozen_balance' => 0,
                        'status'       => 'normal',
                        'createtime'   => time(),
                        'updatetime'   => time(),
                    ]);
                    $account = Db::name('wallet_account')
                        ->where('user_id', $subjectId)
                        ->where('account_type', $accountType)
                        ->find();
                }

                $newBalance = round(((float)$account['balance']) + ((float)$item['total_amount']), 2);
                Db::name('wallet_account')
                    ->where('id', (int)$account['id'])
                    ->update(['balance' => $newBalance, 'updatetime' => time()]);

                // 写入对象钱包流水（收入）
                Db::name('wallet_ledger')->insert([
                    'user_id'       => $subjectId,
                    'account_type'  => $accountType,
                    'type'          => 'income',
                    'amount'        => round((float)$item['total_amount'], 2),
                    'balance_after' => $newBalance,
                    'source_type'   => 'settlement',
                    'source_id'     => (int)$batch->id,
                    'remark'        => '结算批次 ' . $batch->batch_no,
                    'createtime'    => time(),
                    'updatetime'    => time(),
                ]);

                Db::name('settlement_batch_item')->where('id', $item['id'])->update([
                    'status'     => 'settled',
                    'updatetime' => time(),
                ]);
            }

            $this->model->where('id', $batch->id)->update([
                'status'     => 'settled',
                'updatetime' => time(),
            ]);

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            $this->error('执行失败：' . $e->getMessage());
        }

        $this->success('批次已结算');
    }

    /**
     * 导出批次子项（CSV）
     */
    public function export($ids = null)
    {
        $batch = $this->model->get($ids);
        if (!$batch) {
            $this->error('批次不存在');
        }
        $items = Db::name('settlement_batch_item')->where('batch_id', $batch->id)->order('id', 'asc')->select();

        $filename = 'settlement_batch_' . $batch->batch_no . '.csv';
        $output = fopen('php://temp', 'r+');
        // BOM 避免中文乱码
        fwrite($output, chr(0xEF) . chr(0xBB) . chr(0xBF));
        fputcsv($output, ['批次号', '角色类型', '对象ID', '对象名称', '金额', '笔数', '状态']);
        foreach ($items as $it) {
            fputcsv($output, [
                $batch->batch_no,
                $batch->role_type,
                $it['subject_id'],
                $it['subject_name'],
                (string)round((float)$it['total_amount'], 2),
                (int)$it['total_count'],
                $it['status'],
            ]);
        }
        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename=' . $filename);
        echo $csv;
        exit;
    }

    /**
     * 回滚批次（恢复为pending，并写调整流水）
     */
    public function rollback($ids = null)
    {
        $batch = $this->model->get($ids);
        if (!$batch) {
            $this->error('批次不存在');
        }
        if ($batch->status !== 'settled') {
            $this->error('仅支持已结算批次回滚');
        }

        Db::startTrans();
        try {
            $items = Db::name('settlement_batch_item')->where('batch_id', $batch->id)->select();
            foreach ($items as $item) {
                if ($item['status'] !== 'settled') {
                    // 仅对已结算子项执行回滚
                    continue;
                }

                // 平台层调整流水
                Db::name('finance_ledger')->insert([
                    'admin_id'      => $this->auth->id,
                    'type'          => 'adjust',
                    'amount'        => round((float)$item['total_amount'], 2),
                    'source_type'   => 'settlement',
                    'source_id'     => (int)$batch->id,
                    'balance_after' => null,
                    'remark'        => '回滚结算批次 ' . $batch->batch_no . ' 对象ID ' . $item['subject_id'],
                    'createtime'    => time(),
                    'updatetime'    => time(),
                ]);

                // 对象账户余额回退 + 写调整流水（负向）
                $accountType = $batch->role_type === 'agent' ? 'agent' : 'merchant';
                $subjectId = (int)$item['subject_id'];
                $account = Db::name('wallet_account')
                    ->where('user_id', $subjectId)
                    ->where('account_type', $accountType)
                    ->find();
                if ($account) {
                    $newBalance = round(((float)$account['balance']) - ((float)$item['total_amount']), 2);
                    Db::name('wallet_account')
                        ->where('id', (int)$account['id'])
                        ->update(['balance' => $newBalance, 'updatetime' => time()]);

                    Db::name('wallet_ledger')->insert([
                        'user_id'       => $subjectId,
                        'account_type'  => $accountType,
                        'type'          => 'adjust',
                        'amount'        => round((float)$item['total_amount'], 2),
                        'balance_after' => $newBalance,
                        'source_type'   => 'settlement',
                        'source_id'     => (int)$batch->id,
                        'remark'        => '回滚结算批次 ' . $batch->batch_no,
                        'createtime'    => time(),
                        'updatetime'    => time(),
                    ]);
                }

                Db::name('settlement_batch_item')->where('id', $item['id'])->update([
                    'status'     => 'pending',
                    'updatetime' => time(),
                ]);
            }

            $this->model->where('id', $batch->id)->update([
                'status'     => 'pending',
                'updatetime' => time(),
            ]);

            Db::commit();
        } catch (\Throwable $e) {
            Db::rollback();
            $this->error('回滚失败：' . $e->getMessage());
        }

        $this->success('批次已回滚为待结算');
    }
}