<?php

namespace app\admin\controller\auth;

use app\admin\model\AuthGroup;
use app\admin\model\AuthGroupAccess;
use app\common\controller\Backend;
use fast\Random;
use fast\Tree;
use think\Db;
use think\Validate;
use think\exception\ValidateException;

/**
 * 管理员管理
 *
 * @icon   fa fa-users
 * @remark 一个管理员可以有多个角色组,左侧的菜单根据管理员所拥有的权限进行生成
 */
class Admin extends Backend
{

    /**
     * 无需鉴权的方法,但需要登录
     * @var array
     */
    protected $noNeedRight = ['withdraw'];

    /**
     * @var \app\admin\model\Admin
     */
    protected $model = null;
    protected $selectpageFields = 'id,username,nickname,avatar';
    protected $searchFields = 'id,username,nickname';
    protected $childrenGroupIds = [];
    protected $childrenAdminIds = [];

    public function _initialize()
    {
        parent::_initialize();
        $this->model = model('Admin');

        $this->childrenAdminIds = $this->auth->getChildrenAdminIds($this->auth->isSuperAdmin());
        $this->childrenGroupIds = $this->auth->getChildrenGroupIds($this->auth->isSuperAdmin());

        $groupList = collection(AuthGroup::where('id', 'in', $this->childrenGroupIds)->select())->toArray();

        Tree::instance()->init($groupList);
        $groupdata = [];
        if ($this->auth->isSuperAdmin()) {
            $result = Tree::instance()->getTreeList(Tree::instance()->getTreeArray(0));
            foreach ($result as $k => $v) {
                $groupdata[$v['id']] = $v['name'];
            }
        } else {
            $result = [];
            $groups = $this->auth->getGroups();
            foreach ($groups as $m => $n) {
                $childlist = Tree::instance()->getTreeList(Tree::instance()->getTreeArray($n['id']));
                $temp = [];
                foreach ($childlist as $k => $v) {
                    $temp[$v['id']] = $v['name'];
                }
                $result[__($n['name'])] = $temp;
            }
            $groupdata = $result;
        }

        $this->view->assign('groupdata', $groupdata);
        $this->assignconfig("admin", ['id' => $this->auth->id]);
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
            $childrenGroupIds = $this->childrenGroupIds;
            $groupName = AuthGroup::where('id', 'in', $childrenGroupIds)
                ->column('id,name');
            $authGroupList = AuthGroupAccess::where('group_id', 'in', $childrenGroupIds)
                ->field('uid,group_id')
                ->select();

            $adminGroupName = [];
            foreach ($authGroupList as $k => $v) {
                if (isset($groupName[$v['group_id']])) {
                    $adminGroupName[$v['uid']][$v['group_id']] = $groupName[$v['group_id']];
                }
            }
            $groups = $this->auth->getGroups();
            foreach ($groups as $m => $n) {
                $adminGroupName[$this->auth->id][$n['id']] = $n['name'];
            }
            list($where, $sort, $order, $offset, $limit) = $this->buildparams();

            $list = $this->model
                ->where($where)
                ->where('id', 'in', $this->childrenAdminIds)
                ->field(['password', 'salt', 'token'], true)
                ->order($sort, $order)
                ->paginate($limit);

            foreach ($list as $k => &$v) {
                $groups = isset($adminGroupName[$v['id']]) ? $adminGroupName[$v['id']] : [];
                $v['groups'] = implode(',', array_keys($groups));
                $v['groups_text'] = implode(',', array_values($groups));
            }
            unset($v);
            $result = array("total" => $list->total(), "rows" => $list->items());

            return json($result);
        }
        return $this->view->fetch();
    }

    /**
     * 添加
     */
    public function add()
    {
        if ($this->request->isPost()) {
            $this->token();
            $params = $this->request->post("row/a");
            if ($params) {
                // 归一化 referral_code：空字符串改为 NULL，避免唯一键 'referral_code' 冲突
                if (!isset($params['referral_code']) || trim((string)$params['referral_code']) === '') {
                    $params['referral_code'] = null;
                }
                Db::startTrans();
                try {
                    if (!Validate::is($params['password'], '\S{6,30}')) {
                        exception(__("Please input correct password"));
                    }
                    $params['salt'] = Random::alnum();
                    $params['password'] = $this->auth->getEncryptPassword($params['password'], $params['salt']);
                    $params['avatar'] = '/assets/img/avatar.png'; //设置新管理员默认头像。
                    $result = $this->model->validate('Admin.add')->save($params);
                    if ($result === false) {
                        exception($this->model->getError());
                    }
                    $group = $this->request->post("group/a");

                    //过滤不允许的组别,避免越权
                    $group = array_intersect($this->childrenGroupIds, $group);
                    if (!$group) {
                        exception(__('The parent group exceeds permission limit'));
                    }

                    $dataset = [];
                    foreach ($group as $value) {
                        $dataset[] = ['uid' => $this->model->id, 'group_id' => $value];
                    }
                    model('AuthGroupAccess')->saveAll($dataset);
                    
                    // 显式代理同步：按所选分组决定是否创建/更新代理
                    try {
                        $groupNames = AuthGroup::where('id', 'in', $group)->column('name');
                        $agentType = null; // 'province' | 'city' | 'district'
                        if (in_array('省代理', $groupNames, true)) {
                            $agentType = 'province';
                        } elseif (in_array('市代理', $groupNames, true)) {
                            $agentType = 'city';
                        } elseif (in_array('区县代理', $groupNames, true)) {
                            $agentType = 'district';
                        }
                        if ($agentType) {
                            $agentSyncService = new \app\admin\service\AgentSyncService();
                            $adminData = $this->model->toArray();
                            $adminData['__agent_type__'] = $agentType; // 传递代理类型提示
                            $agentSyncService->createAgentForAdmin($adminData);
                        }
                    } catch (\Throwable $e) {
                        // 不中断主事务，记录日志
                        \think\Log::error('代理同步失败: ' . $e->getMessage());
                    }
                    
                    Db::commit();
                } catch (\Exception $e) {
                    Db::rollback();
                    $this->error($e->getMessage());
                }
                $this->success();
            }
            $this->error(__('Parameter %s can not be empty', ''));
        }
        return $this->view->fetch();
    }

    /**
     * 编辑
     */
    public function edit($ids = null)
    {
        $row = $this->model->get(['id' => $ids]);
        if (!$row) {
            $this->error(__('No Results were found'));
        }
        if (!in_array($row->id, $this->childrenAdminIds)) {
            $this->error(__('You have no permission'));
        }
        if ($this->request->isPost()) {
            $this->token();
            $params = $this->request->post("row/a");
            if ($params) {
                // 编辑时同样归一化 referral_code，避免提交空字符串
                if (array_key_exists('referral_code', $params) && trim((string)$params['referral_code']) === '') {
                    $params['referral_code'] = null;
                }
                Db::startTrans();
                try {
                    if ($params['password']) {
                        if (!Validate::is($params['password'], '\S{6,30}')) {
                            exception(__("Please input correct password"));
                        }
                        $params['salt'] = Random::alnum();
                        $params['password'] = $this->auth->getEncryptPassword($params['password'], $params['salt']);
                    } else {
                        unset($params['password'], $params['salt']);
                    }
                    //这里需要针对username和email做唯一验证
                    $adminValidate = \think\Loader::validate('Admin');
                    $adminValidate->rule([
                        'username' => 'require|regex:\w{3,30}|unique:admin,username,' . $row->id,
                        'email'    => 'require|email|unique:admin,email,' . $row->id,
                        'mobile'   => 'regex:1[3-9]\d{9}|unique:admin,mobile,' . $row->id,
                        'password' => 'regex:\S{32}',
                    ]);
                    $result = $row->validate('Admin.edit')->save($params);
                    if ($result === false) {
                        exception($row->getError());
                    }

                    // 先移除所有权限
                    model('AuthGroupAccess')->where('uid', $row->id)->delete();

                    $group = $this->request->post("group/a");

                    // 过滤不允许的组别,避免越权
                    $group = array_intersect($this->childrenGroupIds, $group);
                    if (!$group) {
                        exception(__('The parent group exceeds permission limit'));
                    }

                    $dataset = [];
                    foreach ($group as $value) {
                        $dataset[] = ['uid' => $row->id, 'group_id' => $value];
                    }
                    model('AuthGroupAccess')->saveAll($dataset);
                    
                    // 显式代理同步（编辑）：按当前分组映射代理类型并同步
                    try {
                        $groupNames = AuthGroup::where('id', 'in', $group)->column('name');
                        $agentType = null; // 'province' | 'city' | 'district'
                        if (in_array('省代理', $groupNames, true)) {
                            $agentType = 'province';
                        } elseif (in_array('市代理', $groupNames, true)) {
                            $agentType = 'city';
                        } elseif (in_array('区县代理', $groupNames, true)) {
                            $agentType = 'district';
                        }
                        $agentSyncService = new \app\admin\service\AgentSyncService();
                        $adminData = $row->toArray();
                        if ($agentType) {
                            $adminData['__agent_type__'] = $agentType;
                            $agentSyncService->createAgentForAdmin($adminData);
                        } else {
                            // 未选择代理类分组，可根据业务：禁用或解除绑定，当前仅更新基本信息
                            $agentSyncService->updateAgentForAdmin($adminData, []);
                        }
                    } catch (\Throwable $e) {
                        \think\Log::error('代理同步失败(编辑): ' . $e->getMessage());
                    }
                    
                    Db::commit();
                } catch (\Exception $e) {
                    Db::rollback();
                    $this->error($e->getMessage());
                }
                $this->success();
            }
            $this->error(__('Parameter %s can not be empty', ''));
        }
        $grouplist = $this->auth->getGroups($row['id']);
        $groupids = [];
        foreach ($grouplist as $k => $v) {
            $groupids[] = $v['id'];
        }
        $this->view->assign("row", $row);
        $this->view->assign("groupids", $groupids);
        return $this->view->fetch();
    }

    /**
     * 删除
     */
    public function del($ids = "")
    {
        if (!$this->request->isPost()) {
            $this->error(__("Invalid parameters"));
        }
        $ids = $ids ? $ids : $this->request->post("ids");
        if ($ids) {
            $ids = array_intersect($this->childrenAdminIds, array_filter(explode(',', $ids)));
            // 避免越权删除管理员
            $childrenGroupIds = $this->childrenGroupIds;
            $adminList = $this->model->where('id', 'in', $ids)->where('id', 'in', function ($query) use ($childrenGroupIds) {
                $query->name('auth_group_access')->where('group_id', 'in', $childrenGroupIds)->field('uid');
            })->select();
            if ($adminList) {
                $deleteIds = [];
                foreach ($adminList as $k => $v) {
                    $deleteIds[] = $v->id;
                }
                $deleteIds = array_values(array_diff($deleteIds, [$this->auth->id]));
                if ($deleteIds) {
                    Db::startTrans();
                    try {
                        $this->model->destroy($deleteIds);
                        model('AuthGroupAccess')->where('uid', 'in', $deleteIds)->delete();
                        Db::commit();
                    } catch (\Exception $e) {
                        Db::rollback();
                        $this->error($e->getMessage());
                    }
                    $this->success();
                }
                $this->error(__('No rows were deleted'));
            }
        }
        $this->error(__('You have no permission'));
    }

    /**
     * 批量更新
     * @internal
     */
    public function multi($ids = "")
    {
        // 管理员禁止批量操作
        $this->error();
    }

    /**
     * 下拉搜索
     */
    public function selectpage()
    {
        $this->dataLimit = 'auth';
        $this->dataLimitField = 'id';
        return parent::selectpage();
    }

    /**
     * 管理员提现
     */
    public function withdraw()
    {
        $id = $this->request->param('id');
        if (!$id) {
            $this->error('参数错误');
        }

        $admin = $this->model->get($id);
        if (!$admin) {
            $this->error('管理员不存在');
        }

        if (false === $this->request->isPost()) {
            $this->view->assign('admin', $admin);
            return $this->view->fetch();
        }
        
        $params = $this->request->post('row/a');
        if (empty($params)) {
            $this->error(__('Parameter %s can not be empty', ''));
        }

        $amount = isset($params['amount']) ? floatval($params['amount']) : 0;
        $openid = isset($params['openid']) ? trim($params['openid']) : '';
        
        if ($amount <= 0) {
            $this->error('提现金额必须大于0');
        }
        
        if ($amount > $admin['balance']) {
            $this->error('余额不足');
        }

        if (empty($openid)) {
            $this->error('请先输入微信OpenID');
        }

        // 最小提现金额检查（微信要求最小1元）
        if ($amount < 1) {
            $this->error('提现金额不能小于1元');
        }

        // 微信商户转账额度检查
        if ($amount > 200) {
            $this->error('单笔转账金额不能超过200元');
        }

        $result = false;
        $withdrawId = null;
        $this->model->startTrans();
        
        try {
            // 1. 创建提现记录（初始状态为pending）
            $withdrawModel = new \app\admin\model\Withdraw();
            $tradeNo = $this->generateTradeNo();
            $withdrawData = [
                'user_id' => $admin['id'],
                'amount' => $amount,
                'admin_id' => $this->auth->id,
                'remark' => '管理员提现',
                'status' => 'pending',
                'trade_no' => $tradeNo,
                'createtime' => time(),
                'updatetime' => time()
            ];
            
            $withdrawModel->allowField(true)->save($withdrawData);
            $withdrawId = $withdrawModel->id;
            
            // 2. 扣减余额
            $afterBalanceFreeze = $admin['balance'] - $amount;
            $admin->save([
                'balance' => $afterBalanceFreeze,
                'openid' => $openid
            ]);
            
            $this->model->commit();

            // 写入资金流水：冻结
            \app\admin\model\FinanceLedger::record(
                $admin['id'],
                'freeze',
                $amount,
                'withdraw',
                (int)$withdrawId,
                '管理员提现冻结',
                $afterBalanceFreeze
            );
            
            // 3. 调用微信转账（新模式 - 需要用户确认）
            $transfer = new \app\admin\library\WechatTransfer();
            $transferResult = $transfer->transfer($openid, $amount, '管理员提现', $tradeNo);
            
            // 4. 更新提现记录状态
            if ($transferResult['success']) {
                $status = 'waiting_confirm'; // 等待用户确认
                $message = '微信转账API响应：' . json_encode($transferResult, JSON_UNESCAPED_UNICODE);
                
                if (isset($transferResult['state'])) {
                    if ($transferResult['state'] === 'SUCCESS') {
                        $status = 'success';
                        $message = '提现成功，资金已转入您的微信零钱。API响应：' . json_encode($transferResult, JSON_UNESCAPED_UNICODE);
                    } elseif ($transferResult['state'] === 'WAIT_USER_CONFIRM') {
                        $message = '转账申请成功！请点击下方按钮完成收款确认。24小时内未确认将自动关闭。API响应：' . json_encode($transferResult, JSON_UNESCAPED_UNICODE);
                    }
                }
                
                $withdrawModel->save([
                    'status' => $status,
                    'payment_no' => $transferResult['transfer_bill_no'] ?? '',
                    'package_info' => $transferResult['package_info'] ?? '',
                    'remark' => $message, // 保存调试信息
                    'updatetime' => time()
                ]);
                
                // 返回确认收款所需的信息，包含完整的微信API响应
                $this->success($message, '', [
                    'wechat_response' => $transferResult, // 完整的微信API响应
                    'state' => $transferResult['state'] ?? '',
                    'transfer_bill_no' => $transferResult['transfer_bill_no'] ?? '',
                    'package_info' => $transferResult['package_info'] ?? '',
                    'withdraw_id' => $withdrawId,
                    'need_confirm' => true // 标识需要用户确认
                ]);
            } else {
                // 转账未完成或被微信拒绝，回滚余额
                $this->model->startTrans();
                try {
                    $afterBalanceUnfreeze = $admin['balance'] + $amount;
                    $admin->save(['balance' => $afterBalanceUnfreeze]);
                    $withdrawModel->save([
                        'status' => 'failed',
                        'remark' => $withdrawData['remark'] . '；未完成原因：' . $transferResult['message'],
                        'updatetime' => time()
                    ]);
                    $this->model->commit();

                    // 写入资金流水：解冻
                    \app\admin\model\FinanceLedger::record(
                        $admin['id'],
                        'unfreeze',
                        $amount,
                        'withdraw',
                        (int)$withdrawId,
                        '提现失败解冻',
                        $afterBalanceUnfreeze
                    );
                } catch (\Exception $e) {
                    $this->model->rollback();
                    \think\Log::error('提现失败回滚异常：' . $e->getMessage());
                }
                
                $this->error('申请未完成：' . ($transferResult['message'] ?? '请到微信确认或升级到最新版本'));
            }
            
        } catch (ValidateException|\PDOException|\Exception $e) {
            $this->model->rollback();
            \think\Log::error('提现异常：' . $e->getMessage());
            $this->error('申请未完成：' . $e->getMessage());
        }
    }
    
    /**
     * 生成商户订单号
     */
    private function generateTradeNo()
    {
        return 'TX' . date('YmdHis') . mt_rand(1000, 9999);
    }

    /**
     * 查询提现转账状态
     */
    public function queryWithdrawStatus()
    {
        $outBillNo = $this->request->param('out_bill_no');
        if (!$outBillNo) {
            $this->error('参数错误');
        }

        // 查询微信转账状态
        $transfer = new \app\admin\library\WechatTransfer();
        $result = $transfer->queryTransferStatus($outBillNo);

        if ($result['success']) {
            $this->success('查询成功', '', [
                'state' => $result['state'],
                'transfer_bill_no' => $result['transfer_bill_no'] ?? '',
                'package_info' => $result['package_info'] ?? '',
                'data' => $result['data'] ?? []
            ]);
        } else {
            $this->error('查询失败：' . $result['message']);
        }
    }

    /**
     * 取消转账（如果发错了用户）
     */
    public function cancelTransfer()
    {
        $outBillNo = $this->request->param('out_bill_no');
        if (!$outBillNo) {
            $this->error('参数错误');
        }

        // 获取提现记录
        $withdraw = Db::name('withdraw')->where('trade_no', $outBillNo)->find();
        if (!$withdraw) {
            $this->error('提现记录不存在');
        }

        // 只有等待确认状态的转账才能取消
        if ($withdraw['status'] !== 'waiting_confirm') {
            $this->error('当前状态不允许取消');
        }

        // 调用微信取消转账API
        $transfer = new \app\admin\library\WechatTransfer();
        $result = $transfer->cancelTransfer($outBillNo);

        if ($result['success']) {
            // 更新本地状态为已取消，并返还余额
            Db::startTrans();
            try {
                // 更新提现记录状态
                Db::name('withdraw')->where('id', $withdraw['id'])->update([
                    'status' => 'cancelled',
                    'remark' => $withdraw['remark'] . '；转账已取消',
                    'updatetime' => time()
                ]);

                // 返还余额给管理员
                $admin = $this->model->get($withdraw['user_id']);
                if ($admin) {
                    $admin->save(['balance' => $admin['balance'] + $withdraw['amount']]);
                }

                Db::commit();
                $this->success('转账已成功取消，余额已返还');
            } catch (\Exception $e) {
                Db::rollback();
                $this->error('取消转账失败：' . $e->getMessage());
            }
        } else {
            $this->error('取消转账失败：' . $result['message']);
        }
    }
}
