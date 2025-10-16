<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\exception\ValidateException;
use think\exception\PDOException;
use Exception;
use app\common\library\OrderService;
use think\Db;

/**
 * 订单管理管理
 *
 * @icon fa fa-circle-o
 */
class Order extends Backend
{

    /**
     * Order模型对象
     * @var \app\admin\model\Order
     */
    protected $model = null;

    public function _initialize()
    {
        parent::_initialize();
        $this->model = new \app\admin\model\Order;
        $this->view->assign("orderStatusList", $this->model->getOrderStatusList());
        $this->view->assign("payStatusList", $this->model->getPayStatusList());
        $this->view->assign("verificationStatusList", $this->model->getVerificationStatusList());
    }



    /**
     * 默认生成的控制器所继承的父类中有index/add/edit/del/multi五个基础方法、destroy/restore/recyclebin三个回收站方法
     * 因此在当前控制器中可不用编写增删改查的代码,除非需要自己控制这部分逻辑
     * 需要将application/admin/library/traits/Backend.php中对应的方法复制到当前控制器,然后进行修改
     */


    /**
     * 查看
     */
    public function index()
    {
        //当前是否为关联查询
        $this->relationSearch = true;
        //设置过滤方法
        $this->request->filter(['strip_tags', 'trim']);
        if ($this->request->isAjax()) {
            //如果发送的来源是Selectpage，则转发到Selectpage
            if ($this->request->request('keyField')) {
                return $this->selectpage();
            }
            
            try {
                list($where, $sort, $order, $offset, $limit) = $this->buildparams();

                // 设备权限过滤：仅允许查看与当前用户相关设备的订单
                $orderService = new \app\common\library\OrderService();
                $currentUserId = $orderService->getCurrentUserId();

                $query = $this->model->with(['prize']);
                // 应用基础 where
                $query->where($where);
                // 应用设备权限过滤
                $orderService->applyDevicePermissionFilter($query, $currentUserId);

                $list = $query->order($sort, $order)->paginate($limit);

                foreach ($list as $row) {
                    $row->getRelation('prize')->visible(['id','prize_name']);
                }

                $result = array("total" => $list->total(), "rows" => $list->items());
                return json($result);
            } catch (\Throwable $e) {
                // 捕获异常，避免返回非JSON导致前端出现“未知的数据格式”
                error_log('[Order.index] Exception: ' . $e->getMessage());
                return json(["total" => 0, "rows" => []]);
            }
        }
        return $this->view->fetch();
    }

    /**
     * 添加订单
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
                $this->model->startTrans();
                try {
                    //是否采用模型验证
                    if ($this->modelValidate) {
                        $name = str_replace("\\model\\", "\\validate\\", get_class($this->model));
                        $validate = is_bool($this->modelValidate) ? ($this->modelSceneValidate ? $name . '.add' : $name) : $this->modelValidate;
                        $this->model->validateFailException(true)->validate($validate);
                    }
                    
                    // 自动生成核销码
                    if (empty($params['verification_code'])) {
                        $params['verification_code'] = \app\admin\model\Order::generateVerificationCode();
                    }
                    
                    $result = $this->model->allowField(true)->save($params);
                    $this->model->commit();
                } catch (ValidateException $e) {
                    $this->model->rollback();
                    $this->error($e->getMessage());
                } catch (PDOException $e) {
                    $this->model->rollback();
                    $this->error($e->getMessage());
                } catch (Exception $e) {
                    $this->model->rollback();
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
     * 生成核销码
     */
    public function generateCode()
    {
        $ids = $this->request->param("ids");
        if (!$ids) {
            return json(['code' => 0, 'msg' => '请选择要生成核销码的订单']);
        }
        
        $ids = explode(',', $ids);
        $successCount = 0;
        
        foreach ($ids as $id) {
            $order = $this->model->get($id);
            if (!$order) {
                continue;
            }
            
            // 只有已支付且未核销的订单才能生成核销码
            if ($order->pay_status == 'paid' && empty($order->verification_code)) {
                $verificationCode = \app\admin\model\Order::generateVerificationCode();
                $order->verification_code = $verificationCode;
                
                // 生成核销码二维码图片
                $qrcodeUrl = $this->generateVerificationQrcode($verificationCode);
                $order->verification_qrcode = $qrcodeUrl;
                
                $order->save();
                $successCount++;
            }
        }
        
        return json(['code' => 1, 'msg' => "成功为 {$successCount} 个订单生成核销码"]);
    }
    
    /**
     * 生成核销码二维码
     */
    private function generateVerificationQrcode($verificationCode)
    {
        try {
            // 使用和设备二维码相同的API接口生成核销码二维码
            $url = request()->domain() . '/api/qrcode/generate';
            $data = [
                'device_code' => $verificationCode, // 将核销码作为device_code传递
                'page' => 'pages/verification/index', // 核销页面
                'type' => 'verification' // 标识这是核销码类型
            ];
            
            $result = $this->curlPost($url, $data);
            if ($result && isset($result['data']['qrcode_url'])) {
                return $result['data']['qrcode_url'];
            }
            
            return '';
        } catch (\Exception $e) {
            \think\Log::error('生成核销码二维码失败: ' . $e->getMessage());
            return '';
        }
    }
    
    /**
     * CURL POST请求
     */
    private function curlPost($url, $data)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        $result = curl_exec($ch);
        curl_close($ch);
        
        return json_decode($result, true);
    }

    /**
     * 核销
     */
    public function verify()
    {
        $id = $this->request->param("id");
        $verificationCode = $this->request->param("verification_code");
        
        if (!$id && !$verificationCode) {
            return json(['code' => 0, 'msg' => '参数错误']);
        }
        
        // 如果提供了核销码，则通过核销码查找订单
        if ($verificationCode) {
            $order = $this->model->where('verification_code', $verificationCode)->find();
        } else {
            $order = $this->model->get($id);
        }
        
        if (!$order) {
            return json(['code' => 0, 'msg' => '订单不存在或核销码无效']);
        }
        
        if ($order->verification_status == 1) {
            return json(['code' => 0, 'msg' => '该订单已经核销过了']);
        }
        
        if (empty($order->verification_code)) {
            return json(['code' => 0, 'msg' => '该订单还没有核销码']);
        }
        
        $order->verification_status = 1;
        $order->verification_time = time();
        $order->save();
        
        return json(['code' => 1, 'msg' => '核销成功']);
    }

    /**
     * 取消核销
     */
    public function unverify()
    {
        $id = $this->request->param("id");
        $order = $this->model->get($id);
        
        if (!$order) {
            return json(['code' => 0, 'msg' => '订单不存在']);
        }
        
        if ($order->verification_status == 0) {
            return json(['code' => 0, 'msg' => '该订单未核销']);
        }
        
        $order->verification_status = 0;
        $order->verification_time = null;
        $order->save();
        
        return json(['code' => 1, 'msg' => '取消核销成功']);
    }

    /**
     * 核销页面
     */
    public function verification()
    {
        return $this->view->fetch();
    }

    /**
     * 核销统计
     */
    public function verificationStats()
    {
        if ($this->request->isAjax()) {
            $startDate = $this->request->param('start_date', date('Y-m-d', strtotime('-30 days')));
            $endDate = $this->request->param('end_date', date('Y-m-d'));
            
            try {
                // 统计总订单数
                $totalOrders = $this->model
                    ->where('createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')])
                    ->count();
                
                // 统计已核销订单数
                $verifiedOrders = $this->model
                    ->where('createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')])
                    ->where('verification_status', 1)
                    ->count();
                
                // 统计未核销订单数
                $unverifiedOrders = $totalOrders - $verifiedOrders;
                
                // 计算核销率
                $verificationRate = $totalOrders > 0 ? round(($verifiedOrders / $totalOrders) * 100, 2) : 0;
                
                // 按日统计核销数据
                $dailyStats = [];
                $currentDate = strtotime($startDate);
                $endTimestamp = strtotime($endDate);
                
                while ($currentDate <= $endTimestamp) {
                    $dateStr = date('Y-m-d', $currentDate);
                    $dayStart = $currentDate;
                    $dayEnd = $currentDate + 86399; // 23:59:59
                    
                    $dayTotal = $this->model
                        ->where('createtime', 'between', [$dayStart, $dayEnd])
                        ->count();
                    
                    $dayVerified = $this->model
                        ->where('createtime', 'between', [$dayStart, $dayEnd])
                        ->where('verification_status', 1)
                        ->count();
                    
                    $dailyStats[] = [
                        'date' => $dateStr,
                        'total' => $dayTotal,
                        'verified' => $dayVerified,
                        'rate' => $dayTotal > 0 ? round(($dayVerified / $dayTotal) * 100, 2) : 0
                    ];
                    
                    $currentDate += 86400; // 下一天
                }
                
                return json([
                    'code' => 1,
                    'msg' => '获取统计数据成功',
                    'data' => [
                        'total_orders' => $totalOrders,
                        'verified_orders' => $verifiedOrders,
                        'unverified_orders' => $unverifiedOrders,
                        'verification_rate' => $verificationRate,
                        'daily_stats' => $dailyStats
                    ]
                ]);
            } catch (\Exception $e) {
                return json(['code' => 0, 'msg' => '获取统计数据失败：' . $e->getMessage(), 'data' => null]);
            }
        }
        
        return $this->view->fetch();
    }

    /**
     * 核销记录
     */
    public function verificationRecords()
    {
        if ($this->request->isAjax()) {
            $page = $this->request->param('page', 1);
            $limit = $this->request->param('limit', 10);
            $startDate = $this->request->param('start_date', '');
            $endDate = $this->request->param('end_date', '');
            
            try {
                $where = ['verification_status' => 1];
                
                if ($startDate && $endDate) {
                    $where['createtime'] = ['between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')]];
                }
                
                $records = $this->model
                    ->with(['prize'])
                    ->where($where)
                    ->order('verification_time desc')
                    ->paginate($limit, false, ['page' => $page]);
                
                $list = [];
                foreach ($records as $record) {
                    $list[] = [
                        'id' => $record->id,
                        'order_no' => $record->order_no,
                        'verification_code' => $record->verification_code,
                        'prize_name' => $record->prize ? $record->prize->name : '未知奖品',
                        'verification_time' => date('Y-m-d H:i:s', $record->verification_time),
                        'user_nickname' => $record->user_nickname ?: '匿名用户'
                    ];
                }
                
                return json([
                    'code' => 1,
                    'msg' => '获取记录成功',
                    'data' => [
                        'list' => $list,
                        'total' => $records->total(),
                        'page' => $page,
                        'limit' => $limit
                    ]
                ]);
            } catch (\Exception $e) {
                return json(['code' => 0, 'msg' => '获取记录失败：' . $e->getMessage(), 'data' => null]);
            }
        }
        
        return $this->view->fetch();
    }

    /**
     * 后台退款
     */
    public function refund()
    {
        $id = $this->request->param('id');
        if (!$id) {
            return json(['code' => 0, 'msg' => '缺少订单ID']);
        }

        $order = $this->model->get($id);
        if (!$order) {
            return json(['code' => 0, 'msg' => '订单不存在']);
        }

        // 校验退款条件：
        // 1) 正常路径：已支付、未核销
        // 2) 兼容修复：已退款但退款单号以 TEST-REFUND- 开头（此前为测试模式模拟），允许强制真实退款
        $isTestRefund = is_string($order->refund_id ?? '') && strpos($order->refund_id, 'TEST-REFUND-') === 0;
        if ($order->pay_status !== 'paid' && !$isTestRefund) {
            return json(['code' => 0, 'msg' => '该订单未支付或状态不支持退款']);
        }
        if (intval($order->verification_status) === 1) {
            return json(['code' => 0, 'msg' => '已核销订单不可退款']);
        }
        if (empty($order->wx_transaction_id)) {
            return json(['code' => 0, 'msg' => '缺少微信交易号，无法退款']);
        }

        // 调用微信退款
        try {
            $refundResult = $this->processWechatRefundAdmin($order, $isTestRefund ? '后台强制实退（修复测试模式退款）' : '后台发起退款');
            if (!isset($refundResult['success']) || !$refundResult['success']) {
                $msg = $refundResult['error_msg'] ?? '微信退款失败';
                return json(['code' => 0, 'msg' => $msg]);
            }

            // 更新订单状态为已退款
            $statusService = new \app\common\service\OrderStatusService();
            $res = $statusService::handleRefund($order->id, $refundResult['refund_id'] ?? '');
            if (isset($res['success']) && $res['success']) {
                return json([
                    'code' => 1,
                    'msg' => '退款成功',
                    'data' => [
                        'refund_id' => $refundResult['refund_id'] ?? '',
                        'refund_amount' => $refundResult['refund_amount'] ?? $order->order_amount,
                        'refund_time' => date('Y-m-d H:i:s')
                    ]
                ]);
            }
            return json(['code' => 0, 'msg' => '退款状态更新失败：' . ($res['message'] ?? '未知错误')]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '退款异常：' . $e->getMessage()]);
        }
    }

    /**
     * 管理后台微信退款实现（复制自API逻辑，保持一致）
     */
    private function processWechatRefundAdmin($order, $reason = '')
    {
        $cfg = $this->getWechatConfig();
        if (!$cfg) {
            return [ 'success' => false, 'error_msg' => '微信支付配置未加载' ];
        }

        $appid  = trim($cfg['app_id'] ?? '');
        $mch_id = trim($cfg['mch_id'] ?? '');
        $key    = (string)($cfg['key'] ?? '');
        $isTest = (bool)($cfg['sandbox'] ?? false);
        
        if (!$appid || !$mch_id || !$key) {
            return [ 'success' => false, 'error_msg' => '微信支付配置缺失（appid/mch_id/key）' ];
        }
        
        // 测试模式：直接模拟退款成功
        if ($isTest) {
            return [
                'success' => true,
                'refund_id' => 'TEST-REFUND-' . uniqid(),
                'refund_amount' => $order->order_amount
            ];
        }
        
        $refundNo = 'TK' . date('YmdHis') . rand(1000, 9999);
        $refundAmount = intval($order->order_amount * 100);
        $nonce_str = md5(uniqid());
        
        $params = [
            'appid' => $appid,
            'mch_id' => $mch_id,
            'nonce_str' => $nonce_str,
            'transaction_id' => $order->wx_transaction_id,
            'out_refund_no' => $refundNo,
            'total_fee' => $refundAmount,
            'refund_fee' => $refundAmount,
            'refund_desc' => $reason ?: '后台发起退款'
        ];
        
        ksort($params);
        $signStr = '';
        foreach ($params as $k => $v) {
            $signStr .= $k . '=' . $v . '&';
        }
        $signStr .= 'key=' . $key;
        $sign = strtoupper(md5($signStr));
        $params['sign'] = $sign;
        
        $xml = '<xml>';
        foreach ($params as $k => $v) {
            $xml .= '<' . $k . '><![CDATA[' . $v . ']]></' . $k . '>';
        }
        $xml .= '</xml>';
        
        $url = 'https://api.mch.weixin.qq.com/secapi/pay/refund';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $xml);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        
        if (isset($cfg['cert_path']) && isset($cfg['key_path'])) {
            curl_setopt($ch, CURLOPT_SSLCERT, $cfg['cert_path']);
            curl_setopt($ch, CURLOPT_SSLKEY, $cfg['key_path']);
        } else {
            return [ 'success' => false, 'error_msg' => '未配置退款证书路径（cert_path/key_path）' ];
        }
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($error) {
            return [ 'success' => false, 'error_msg' => 'CURL错误：' . $error ];
        }
        if ($httpCode != 200) {
            return [ 'success' => false, 'error_msg' => 'HTTP错误：' . $httpCode ];
        }
        
        $result = simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);
        $result = json_decode(json_encode($result), true);
        
        if ($result['return_code'] == 'SUCCESS' && $result['result_code'] == 'SUCCESS') {
            return [
                'success' => true,
                'refund_id' => $result['refund_id'],
                'refund_amount' => $order->order_amount
            ];
        }
        return [ 'success' => false, 'error_msg' => ($result['return_msg'] ?? $result['err_code_des'] ?? '退款失败') ];
    }

    /**
     * 获取微信支付配置（与API保持一致）
     */
    private function getWechatConfig()
    {
        $config = config('wechat');
        if (!$config || !isset($config['pay'])) {
            return false;
        }

        $payConfig = $config['pay'];
        $miniprogramConfig = $config['miniprogram'];

        $wechatConfig = [
            'app_id' => $miniprogramConfig['appid'] ?? '',
            'mch_id' => $payConfig['mch_id'] ?? '',
            'key' => $payConfig['key'] ?? '',
            'notify_url' => $payConfig['notify_url'] ?? '',
            'sandbox' => $payConfig['test_mode'] ?? false,
        ];

        if (!empty($payConfig['cert_path']) && file_exists($payConfig['cert_path'])) {
            $wechatConfig['cert_path'] = $payConfig['cert_path'];
        }
        if (!empty($payConfig['key_path']) && file_exists($payConfig['key_path'])) {
            $wechatConfig['key_path'] = $payConfig['key_path'];
        }

        return $wechatConfig;
    }
}
