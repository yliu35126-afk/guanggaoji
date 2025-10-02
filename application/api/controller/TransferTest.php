<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\admin\library\WechatTransfer;

class TransferTest extends Api
{
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    /**
     * 创建一次测试转账（仅在 pay.test_mode = true 时允许）
     * 参数：openid, amount(元), remark, out_bill_no
     */
    public function create()
    {
        $pay = config('wechat.pay') ?: [];
        if (!($pay['test_mode'] ?? false)) {
            $this->error('当前未开启测试模式，拒绝执行测试转账');
        }

        $openid = trim($this->request->post('openid', ''));
        $amount = floatval($this->request->post('amount', '1.00'));
        $remark = trim($this->request->post('remark', '管理员提现测试'));
        $outBillNo = trim($this->request->post('out_bill_no', ''));

        if ($openid === '') {
            $this->error('缺少openid');
        }
        if ($amount <= 0) {
            $this->error('amount必须为正数');
        }

        $svc = new WechatTransfer();
        $resp = $svc->transfer($openid, $amount, $remark, $outBillNo);

        if (isset($resp['success']) && $resp['success']) {
            $this->success('创建转账成功', $resp);
        }
        $this->error($resp['message'] ?? '创建转账失败', $resp);
    }

    /**
     * 查询测试转账状态（仅在 pay.test_mode = true 时允许）
     * 参数：out_bill_no
     */
    public function query()
    {
        $pay = config('wechat.pay') ?: [];
        if (!($pay['test_mode'] ?? false)) {
            $this->error('当前未开启测试模式，拒绝查询测试转账');
        }

        $outBillNo = trim($this->request->post('out_bill_no', ''));
        if ($outBillNo === '') {
            $this->error('缺少out_bill_no');
        }

        $svc = new WechatTransfer();
        $resp = $svc->queryTransferStatus($outBillNo);

        if (isset($resp['success']) && $resp['success']) {
            $this->success('查询成功', $resp);
        }
        $this->error($resp['message'] ?? '查询失败', $resp);
    }
}