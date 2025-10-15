<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;
use think\exception\PDOException;
use think\exception\ValidateException;
use think\exception\HttpResponseException;
use think\Response;
use Exception;

/**
 * 提现管理
 *
 * @icon fa fa-money
 */
class Withdraw extends Backend
{

    /**
     * Withdraw模型对象
     * @var \app\admin\model\Withdraw
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Withdraw;
    }

    /**
     * 查看
     */
    public function index()
    {
        //设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);
        if ($this->request->isAjax()) {
            //如果发送的来源是Selectpage，则转发到Selectpage
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            try {
                list($where, $sort, $order, $offset, $limit) = $this->buildparams();

                // 非超级管理员：仅可见“自己相关”的提现记录
                $isSuperAdmin = $this->auth->isSuperAdmin();
                $currentUid = (int)$this->auth->id;

                $query = $this->model->with(['user', 'admin'])->where($where);
                if (!$isSuperAdmin && $currentUid) {
                    // 仅显示 user_id 为当前管理员的记录（每个角色看自己的）
                    $query = $query->where('user_id', '=', $currentUid);
                }

                $list = $query
                    ->order($sort, $order)
                    ->paginate($limit);

                foreach ($list as $row) {
                    $row->visible(['id','user_id','amount','remark','status','trade_no','payment_no','admin_id','createtime','updatetime']);
                    $row->visible(['admin']);
                    $row->getRelation('admin')->visible(['nickname']);
                }

                $result = array("total" => $list->total(), "rows" => $list->items());
                return json($result);
            } catch (\Throwable $e) {
                // 容错：在最小化环境或数据库缺表时返回空列表，避免500
                try { \think\Log::warning('Withdraw@index fallback empty list: ' . $e->getMessage()); } catch (\Throwable $ignore) {}
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }

    /**
     * 添加
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $params = $this->request->post("row/a");
            if ($params) {
                $params = $this->preExcludeFields($params);

                if ($this->dataLimit && $this->dataLimitFieldAutoFill) {
                    $params[$this->dataLimitField] = $this->auth->id;
                }
                $result = false;
                Db::startTrans();
                try {
                    //是否采用模型验证
                    if ($this->modelValidate) {
                        $name = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                        $validate = is_bool($this->modelValidate) ? ($this->modelSceneValidate ? $name . '.add' : $name) : $this->modelValidate;
                        $this->model->validateFailException(true)->validate($validate);
                    }
                    
                    // 自动填充管理员ID
                    $params['admin_id'] = $this->auth->id;
                    
                    $result = $this->model->allowField(true)->save($params);
                    Db::commit();
                } catch (ValidateException $e) {
                    Db::rollback();
                    $this->error($e->getMessage());
                } catch (PDOException $e) {
                    Db::rollback();
                    $this->error($e->getMessage());
                } catch (Exception $e) {
                    Db::rollback();
                    $this->error($e->getMessage());
                }
                if ($result !== false) {
                    $this->success();
                } else {
                    $this->error(__('No rows were inserted'));
                }
            }
            $this->error(__('Parameter %s can not be empty', ''));
        }
        return $this->view->fetch();
    }

    /**
     * 查询提现转账状态（基于 trade_no）
     */
    public function querystatus()
    {
        $outBillNo = $this->request->param('out_bill_no');
        $id = $this->request->param('id');
        if (!$outBillNo && !$id) {
            $this->error('参数错误');
        }

        // 获取提现记录
        if ($id) {
            $withdraw = $this->model->get($id);
            if (!$withdraw) {
                $this->error('提现记录不存在');
            }
            $outBillNo = $withdraw['trade_no'] ?: $outBillNo;
        } else {
            $withdraw = $this->model->where('trade_no', $outBillNo)->find();
        }

        if (!$outBillNo) {
            $this->error('缺少转账单号');
        }

        $transfer = new \app\admin\library\WechatTransfer();
        $result = $transfer->queryTransferStatus($outBillNo);

        if ($result['success']) {
            // 根据微信返回状态映射到本地状态
            $state = $result['state'];
            $statusMap = [
                'ACCEPTED' => 'pending',
                'WAIT_USER_CONFIRM' => 'waiting_confirm',
                'SUCCESS' => 'success',
                'CLOSED' => 'cancelled',
                'FAILED' => 'failed',
            ];
            $localStatus = isset($statusMap[$state]) ? $statusMap[$state] : 'pending';

            if ($withdraw) {
                $withdraw->save([
                    'status' => $localStatus,
                    'payment_no' => $result['transfer_bill_no'] ?? ($withdraw['payment_no'] ?: ''),
                    'remark' => trim(($withdraw['remark'] ?: '') . '；状态：' . $state),
                    'updatetime' => time()
                ]);

                // 成功到账，记录支出流水（冻结已在申请阶段记录）
                if ($localStatus === 'success') {
                    $adminModel = new \app\admin\model\Admin();
                    $admin = $adminModel->get($withdraw['user_id']);
                    $balanceAfter = $admin ? $admin['balance'] : null; // 到账不再改变余额
                    \app\admin\model\FinanceLedger::record(
                        (int)$withdraw['user_id'],
                        'expense',
                        $withdraw['amount'],
                        'withdraw',
                        (int)$withdraw['id'],
                        '提现成功支出',
                        $balanceAfter
                    );
                }
            }

            $this->success('查询成功', '', [
                'state' => $state,
                'local_status' => $localStatus,
                'transfer_bill_no' => $result['transfer_bill_no'] ?? '',
                'package_info' => $result['package_info'] ?? '',
                'data' => $result['data'] ?? []
            ]);
        } else {
            $this->error('查询失败：' . ($result['message'] ?? '未知错误'));
        }
    }

    /**
     * 取消转账（等待确认阶段）
     */
    public function canceltransfer()
    {
        $outBillNo = $this->request->param('out_bill_no');
        $id = $this->request->param('id');
        if (!$outBillNo && !$id) {
            $this->error('参数错误');
        }

        // 获取提现记录
        if ($id) {
            $withdraw = $this->model->get($id);
            if (!$withdraw) {
                $this->error('提现记录不存在');
            }
            $outBillNo = $withdraw['trade_no'] ?: $outBillNo;
        } else {
            $withdraw = $this->model->where('trade_no', $outBillNo)->find();
        }

        if (!$withdraw) {
            $this->error('提现记录不存在');
        }

        if ($withdraw['status'] !== 'waiting_confirm') {
            $this->error('当前状态不允许取消');
        }

        $transfer = new \app\admin\library\WechatTransfer();
        $result = $transfer->cancelTransfer($outBillNo);

        if (!empty($result['success'])) {
            // 更新状态并返还余额
            \think\Db::startTrans();
            try {
                $this->model->where('id', $withdraw['id'])->update([
                    'status' => 'cancelled',
                    'remark' => trim(($withdraw['remark'] ?: '') . '；已取消'),
                    'updatetime' => time()
                ]);

                // 返还余额给管理员
                $adminModel = new \app\admin\model\Admin();
                $admin = $adminModel->get($withdraw['user_id']);
                if ($admin) {
                    $afterBalanceUnfreeze = $admin['balance'] + $withdraw['amount'];
                    $admin->save(['balance' => $afterBalanceUnfreeze]);

                    // 写入资金流水：解冻
                    \app\admin\model\FinanceLedger::record(
                        (int)$withdraw['user_id'],
                        'unfreeze',
                        $withdraw['amount'],
                        'withdraw',
                        (int)$withdraw['id'],
                        '取消转账解冻',
                        $afterBalanceUnfreeze
                    );
                }

                \think\Db::commit();
                $this->success('已取消并返还余额');
            } catch (\Exception $e) {
                \think\Db::rollback();
                $this->error('取消失败：' . $e->getMessage());
            }
        } else {
            $this->error('取消失败：' . ($result['message'] ?? '未知错误'));
        }
    }

    /**
     * 手动标记成功
     */
    public function marksuccess($ids = null)
    {
        $ids = $ids ?: $this->request->param('ids');
        if (!$ids) {
            $this->error('参数错误');
        }
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error('记录不存在');
        }
        $row->save(['status' => 'success', 'updatetime' => time(), 'remark' => trim(($row['remark'] ?: '') . '；手动标记成功')]);

        // 记录支出流水
        $adminModel = new \app\admin\model\Admin();
        $admin = $adminModel->get($row['user_id']);
        $balanceAfter = $admin ? $admin['balance'] : null;
        \app\admin\model\FinanceLedger::record(
            (int)$row['user_id'],
            'expense',
            $row['amount'],
            'withdraw',
            (int)$row['id'],
            '手动标记成功支出',
            $balanceAfter
        );
        $this->success('已标记成功');
    }

    /**
     * 手动标记失败
     */
    public function markfailed($ids = null)
    {
        $ids = $ids ?: $this->request->param('ids');
        if (!$ids) {
            $this->error('参数错误');
        }
        $row = $this->model->get($ids);
        if (!$row) {
            $this->error('记录不存在');
        }
        $row->save(['status' => 'failed', 'updatetime' => time(), 'remark' => trim(($row['remark'] ?: '') . '；手动标记失败')]);
        $this->success('已标记失败');
    }

        /**
     * 默认生成的控制器所继承的父类中有index/add/edit/del/multi五个基础方法、destroy/restore/recyclebin三个回收站方法
     * 因此在当前控制器中可不用编写增删改查的代码,除需要自己控制这部分逻辑
     * 需要将application/admin/library/traits/Backend.php中对应的方法复制到当前控制器,然后进行修改
     */


}
