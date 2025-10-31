<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\model\Order;
use app\common\model\Device;
use app\common\model\Prize;
use app\common\service\BusinessMonitorService;
use app\common\library\UnifiedResponse;
use app\admin\library\Auth;
use think\Db;

/**
 * 订单接口
 */
class Orders extends Api
{
    // 无需登录的接口，如果有需要验证登录的接口请移除
    protected $noNeedLogin = ['*'];
    // 无需鉴权的接口，如果有需要验证权限的接口请移除  
    protected $noNeedRight = ['*'];

    /**
     * 订单列表接口
     */
    public function getList()
    {
        $openid = $this->request->param('openid');
        $page = $this->request->param('page', 1, 'intval');
        $pageSize = $this->request->param('page_size', 10, 'intval');
        $status = $this->request->param('status', 'all');

        // 验证openid
        if (empty($openid)) {
            return UnifiedResponse::error('OpenID不能为空');
        }

        // 构建查询条件
        $where = ['openid' => $openid];
        
        // 根据状态筛选（基于新的pay_status字段）
        $payStatusMapping = [
            'pending' => 'pending',     // 待支付
            'paid' => 'paid',          // 已支付
            'cancelled' => 'cancelled', // 已取消
            'refunded' => 'refunded'   // 已退款
        ];

        if ($status !== 'all' && isset($payStatusMapping[$status])) {
            $where['pay_status'] = $payStatusMapping[$status];
        }

        // 计算偏移量
        $offset = ($page - 1) * $pageSize;

        // 查询订单列表
        $orders = Db::name('order')
            ->where($where)
            ->order('createtime desc')
            ->select();

        // 业务监控：检查订单状态异常
        try {
            BusinessMonitorService::checkOrderStatusAbnormal($openid);
        } catch (\Exception $e) {
            // 监控异常不影响主业务流程，记录日志即可
            \think\Log::error('订单状态监控异常: ' . $e->getMessage());
        }

        // 查询总数
        $total = Db::name('order')->where(['openid' => $openid])->count();

        // 查询各状态数量统计
        $filterCounts = [];
        $filterCounts['all'] = $total;
        foreach ($payStatusMapping as $statusKey => $statusValue) {
            $filterCounts[$statusKey] = Db::name('order')
                ->where(['openid' => $openid, 'pay_status' => $statusValue])
                ->count();
        }

        // 格式化订单数据
        $list = [];
        foreach ($orders as $order) {
            $lotteryResult = $this->getLotteryResult($order);
            
            // 获取设备信息
            $deviceInfo = $this->getDeviceInfo($order['device_id']);
            
            // 使用统一的订单状态服务计算实际状态
            $statusService = new \app\common\service\OrderStatusService();
            $orderStatus = $statusService::getActualOrderStatus($order);
            
            $list[] = [
                'order_id' => $order['order_id'],  // 使用实际的订单号字段
                'internal_id' => (string)$order['id'], // 内部ID
                'amount' => (float)$order['order_amount'],
                'balance' => (float)$order['balance'],
                'pay_status' => $order['pay_status'],
                'order_status' => $orderStatus,
                'config_id' => (int)($order['config_id'] ?? 0), // 添加分润配置ID
                'create_time' => date('Y-m-d H:i:s', $order['createtime']),
                'pay_time' => ($order['paid_time'] && $order['paid_time'] > 0) ? date('Y-m-d H:i:s', $order['paid_time']) : '',
                'update_time' => $order['updatetime'] ? date('Y-m-d H:i:s', $order['updatetime']) : '',
                'lottery_result' => $lotteryResult['result'],
                'prize_id' => (int)$order['prize_id'],
                'prize_name' => $order['prize_name'] ?: '',
                'prize_desc' => $lotteryResult['desc'],
                'prize_image' => $this->getPrizeImage($order['prize_id'], $order['prize_name'] ?: ''),
                'image' => $this->getPrizeImage($order['prize_id'], $order['prize_name'] ?: ''),
                'device_id' => $order['device_id'],
                'device_info' => $deviceInfo,
                'pay_user' => $order['pay_user'],
                'wx_transaction_id' => $order['wx_transaction_id'] ?: '',
                'verification_code' => $order['verification_code'] ?: '',
                'verification_status' => (int)$order['verification_status'],
                'verification_time' => $order['verification_time'] ? date('Y-m-d H:i:s', $order['verification_time']) : '',
                'can_refund' => $this->canRefund($order),
                'can_verify' => $this->canVerify($order),
                'game_type' => 'lottery'
            ];
        }

        // 判断是否还有更多
        $hasMore = ($page * $pageSize) < $total;

        return UnifiedResponse::success([
            'list' => $list,
            'total' => $total,
            'page' => $page,
            'page_size' => $pageSize,
            'has_more' => $hasMore,
            'filter_counts' => $filterCounts
        ], '获取成功');
    }

    /**
     * 订单详情接口
     */
    public function detail()
    {
        $openid = $this->request->param('openid');
        $orderId = $this->request->param('order_id');

        if (empty($openid)) {
            return UnifiedResponse::error('OpenID不能为空');
        }

        if (empty($orderId)) {
            return UnifiedResponse::error('订单ID不能为空');
        }

        // 记录查询参数日志
        \think\Log::info("订单详情查询 - OpenID: " . substr($openid, 0, 10) . "..., OrderID: $orderId");

        // 支持通过内部ID或订单号查询
        $order = Db::name('order')
            ->where(['openid' => $openid])
            ->where(function($query) use ($orderId) {
                $query->whereOr(['id' => $orderId, 'order_id' => $orderId]);
            })
            ->find();

        if (!$order) {
            // 增强错误信息，帮助调试
            $debugInfo = [];
            
            // 检查是否存在该openid的订单
            $userOrderCount = Db::name('order')->where(['openid' => $openid])->count();
            $debugInfo['user_order_count'] = $userOrderCount;
            
            // 检查是否存在该订单ID（不限制openid）
            $orderExists = Db::name('order')
                ->where(function($query) use ($orderId) {
                    $query->whereOr(['id' => $orderId, 'order_id' => $orderId]);
                })
                ->find();
            $debugInfo['order_exists'] = $orderExists ? true : false;
            
            \think\Log::info("订单不存在调试信息", $debugInfo);
            
            $errorMsg = '订单不存在';
            if ($userOrderCount == 0) {
                $errorMsg .= '（该用户暂无订单）';
            } elseif (!$orderExists) {
                $errorMsg .= '（订单ID不存在）';
            } else {
                $errorMsg .= '（订单不属于该用户）';
            }
            
            return UnifiedResponse::error($errorMsg);
        }

        $lotteryResult = $this->getLotteryResult($order);
        $deviceInfo = $this->getDeviceInfo($order['device_id']);
        
        // 使用统一的订单状态服务计算实际状态
        $statusService = new \app\common\service\OrderStatusService();
        $orderStatus = $statusService::getActualOrderStatus($order);
        
        $data = [
            'order_id' => $order['order_id'],
            'internal_id' => (string)$order['id'],
            'amount' => (float)$order['order_amount'],
            'balance' => (float)$order['balance'],
            'pay_status' => $order['pay_status'],
            'order_status' => $orderStatus,
            'config_id' => (int)($order['config_id'] ?? 0), // 添加分润配置ID
            'create_time' => date('Y-m-d H:i:s', $order['createtime']),
            'pay_time' => $order['paid_time'] ? date('Y-m-d H:i:s', $order['paid_time']) : '',
            'update_time' => $order['updatetime'] ? date('Y-m-d H:i:s', $order['updatetime']) : '',
            'lottery_result' => $lotteryResult['result'],
            'prize_id' => (int)$order['prize_id'],
            'prize_name' => $order['prize_name'] ?: '',
            'prize_desc' => $lotteryResult['desc'],
            'prize_image' => $this->getPrizeImage($order['prize_id'], $order['prize_name'] ?: ''),
            'image' => $this->getPrizeImage($order['prize_id'], $order['prize_name'] ?: ''),
            'device_id' => $order['device_id'],
            'device_info' => $deviceInfo,
            'pay_user' => $order['pay_user'],
            'wx_transaction_id' => $order['wx_transaction_id'] ?: '',
            'verification_code' => $order['verification_code'] ?: '',
            'verification_status' => (int)$order['verification_status'],
            'verification_time' => $order['verification_time'] ? date('Y-m-d H:i:s', $order['verification_time']) : '',
            'can_refund' => $this->canRefund($order),
            'can_verify' => $this->canVerify($order),
            'game_type' => 'lottery'
        ];

        return UnifiedResponse::success($data, '获取成功');
    }

    /**
     * 订单操作接口
     */
    public function action()
    {
        $openid = $this->request->param('openid');
        $orderId = $this->request->param('order_id');
        $action = $this->request->param('action');
        $reason = $this->request->param('reason', '');

        if (empty($openid)) {
            return UnifiedResponse::error('OpenID不能为空');
        }

        if (empty($orderId)) {
            return UnifiedResponse::error('订单ID不能为空');
        }

        if (empty($action)) {
            return UnifiedResponse::error('操作类型不能为空');
        }

        // 支持通过内部ID或订单号查询
        $order = Db::name('order')
            ->where(['openid' => $openid])
            ->where(function($query) use ($orderId) {
                $query->whereOr(['id' => $orderId, 'order_id' => $orderId]);
            })
            ->find();

        if (!$order) {
            return UnifiedResponse::error('订单不存在');
        }

        switch ($action) {
            case 'refund':
                // 只有已支付且未核销的订单才能退款；
                // 兼容修复：若订单已退款但退款单号以 TEST-REFUND- 开头（此前测试模式模拟），允许强制真实退款
                $isTestRefund = isset($order['refund_id']) && is_string($order['refund_id']) && strpos($order['refund_id'], 'TEST-REFUND-') === 0;
                if ($order['pay_status'] !== 'paid' && !$isTestRefund) {
                    return UnifiedResponse::error('订单支付状态不支持退款');
                }
                
                if ($order['verification_status'] == 1) {
                    return UnifiedResponse::error('已核销的订单不能退款');
                }
                
                // 检查是否有微信交易号
                if (empty($order['wx_transaction_id'])) {
                    return UnifiedResponse::error('缺少微信交易号，无法退款');
                }
                
                // 调用微信退款API
                $refundResult = $this->processWechatRefund($order, $isTestRefund ? ($reason ?: '修复测试模式退款，强制实退') : $reason);
                
                if ($refundResult['success']) {
                    // 使用统一的订单状态服务更新状态
                    $statusService = new \app\common\service\OrderStatusService();
                    $result = $statusService::handleRefund($order['id'], $refundResult['refund_id']);
                    
                    if ($result['success']) {
                        return UnifiedResponse::success([
                            'refund_id' => $refundResult['refund_id'],
                            'refund_amount' => $refundResult['refund_amount'],
                            'refund_time' => date('Y-m-d H:i:s')
                        ], '退款成功');
                    } else {
                        return UnifiedResponse::error('退款状态更新失败：' . $result['message']);
                    }
                } else {
                    return UnifiedResponse::error('微信退款失败：' . ($refundResult['error_msg'] ?? '未知错误'));
                }
                break;

            case 'cancel':
                // 只有待支付的订单才能取消
                if ($order['pay_status'] !== 'pending') {
                    return UnifiedResponse::error('订单状态不支持取消，当前状态：' . $order['pay_status']);
                }
                
                // 使用统一的订单状态服务更新状态
                $statusService = new \app\common\service\OrderStatusService();
                $result = $statusService::handleCancel($order['id'], $reason);
                
                if ($result['success']) {
                    return UnifiedResponse::success('订单取消成功');
                } else {
                    return UnifiedResponse::error('订单取消失败：' . $result['message']);
                }
                break;

            case 'verify':
                // 验证核销
                if ($order['pay_status'] !== 'paid') {
                    return UnifiedResponse::error('订单未支付，无法核销');
                }
                
                // 100%中奖模式：移除未中奖检查，所有已支付订单都可以核销
                if (empty($order['prize_id']) || $order['prize_id'] <= 0) {
                    \think\Log::warning("订单 {$order['order_id']} 缺少奖品信息但允许核销(100%中奖模式)");
                }
                
                if ($order['verification_status'] == 1) {
                    return UnifiedResponse::error('订单已核销');
                }
                
                // 使用统一的订单状态服务更新状态
                $statusService = new \app\common\service\OrderStatusService();
                $result = $statusService::handleVerificationComplete($order['id']);
                
                if ($result['success']) {
                    return UnifiedResponse::success('核销成功');
                } else {
                    return UnifiedResponse::error('核销失败：' . $result['message']);
                }
                break;

            default:
                return UnifiedResponse::error('不支持的操作类型');
        }
    }

    /**
     * 获取抽奖结果 - 100%中奖模式
     */
    private function getLotteryResult($order)
    {
        // 允许通过环境开关在前端展示“恭喜中奖”（仅展示，不改变 prize_id）
        $alwaysWinRaw = '';
        try {
            $alwaysWinRaw = getenv('LOTTERY_ALWAYS_WIN');
        } catch (\Throwable $e) {
            // 忽略
        }
        if ($alwaysWinRaw === false || $alwaysWinRaw === '' || $alwaysWinRaw === null) {
            $alwaysWinRaw = getenv('PHP_LOTTERY_ALWAYS_WIN');
        }
        if ($alwaysWinRaw === false || $alwaysWinRaw === '' || $alwaysWinRaw === null) {
            if (class_exists('\\think\\Env')) {
                try {
                    $val = \think\Env::get('lottery.always_win', false);
                    $alwaysWinRaw = is_bool($val) ? ($val ? 'true' : 'false') : (string)$val;
                } catch (\Throwable $e) {
                    // 忽略
                }
            }
        }
        $alwaysWinRaw = strtolower((string)($alwaysWinRaw !== false && $alwaysWinRaw !== null ? $alwaysWinRaw : 'false'));
        $alwaysWin = in_array($alwaysWinRaw, ['1', 'true', 'yes', 'on']);

        $prizeId = intval($order['prize_id'] ?? 0);
        $prizeName = (string)($order['prize_name'] ?? '');

        if ($prizeId > 0) {
            return [
                'result' => 'winner',
                'desc' => '恭喜中奖！' . ($prizeName ?: '神秘奖品'),
            ];
        }
        if ($alwaysWin) {
            // 开启必中奖展示模式：无奖品也展示为中奖
            return [
                'result' => 'winner',
                'desc' => '恭喜中奖！' . ($prizeName ?: '神秘奖品'),
            ];
        }
        // 非必中奖模式：无奖品即未中奖
        return [
            'result' => 'no_prize',
            'desc' => '未中奖',
        ];
    }

    /**
     * 获取设备信息
     */
    private function getDeviceInfo($deviceId)
    {
        if (empty($deviceId)) {
            return null;
        }

        $device = Db::name('device')
            ->where(['device_id' => $deviceId])
            ->field('device_id, install_location, merchant')
            ->find();
            
        return $device ? [
            'device_id' => $device['device_id'],
            'location' => $device['install_location'] ?: '',
            'merchant' => $device['merchant'] ?: ''
        ] : null;
    }

    /**
     * 判断订单是否可以退款
     */
    private function canRefund($order)
    {
        // 已支付且未核销的订单可以退款
        return $order['pay_status'] === 'paid' && $order['verification_status'] == 0;
    }

    /**
     * 判断订单是否可以核销
     */
    private function canVerify($order)
    {
        // 已支付、有奖品、未核销的订单可以核销
        return $order['pay_status'] === 'paid' && 
               $order['prize_id'] > 0 && 
               $order['verification_status'] == 0;
    }

    /**
     * 获取奖品图片
     */
    private function getPrizeImage($prizeId, $prizeName = '')
    {
        // 当 prizeId 为空时，尝试通过 prizeName 兜底匹配真实奖品图片
        if (empty($prizeId)) {
            $nameKey = trim((string)$prizeName);
            if ($nameKey !== '') {
                // 处理包含价格或其他附加信息的名称，例如："TEST PRIZE 01 ~ ¥0.01"
                $pos = strpos($nameKey, '~');
                if ($pos !== false) {
                    $nameKey = trim(substr($nameKey, 0, $pos));
                }
                // 精确匹配优先，其次模糊匹配
                $prizeByName = Db::name('prize')->where(['prize_name' => $nameKey])->find();
                if (!$prizeByName) {
                    $prizeByName = Db::name('prize')->whereLike('prize_name', '%' . addcslashes($nameKey, '%_') . '%')->find();
                }
                if ($prizeByName) {
                    $candidates = [];
                    if (!empty($prizeByName['prize_image'])) $candidates[] = (string)$prizeByName['prize_image'];
                    if (!empty($prizeByName['image'])) $candidates[] = (string)$prizeByName['image'];
                    if (!empty($prizeByName['pic_url'])) $candidates[] = (string)$prizeByName['pic_url'];
                    foreach ($candidates as $path) {
                        $p = trim($path);
                        if ($p === '') continue;
                        if (preg_match('/^https?:\/\//i', $p)) {
                            return $p;
                        }
                        $p = str_replace('\\', '/', $p);
                        if (strpos($p, '//') === 0) {
                            $p = '/' . ltrim($p, '/');
                        }
                        if (preg_match('/^(uploads\/|upload\/)/i', $p)) {
                            $p = '/' . ltrim(preg_replace('/^upload\//i', 'uploads/', $p), '/');
                        }
                        return cdnurl($p, true);
                    }
                }
            }
            // 仍无法匹配时返回统一占位图（绝对HTTPS地址）
            return cdnurl('/assets/fallback_prizes/fallback_prize_01.png', true);
        }

        $prize = Db::name('prize')->where(['id' => $prizeId])->find();
        if ($prize) {
            $candidates = [];
            if (!empty($prize['prize_image'])) $candidates[] = (string)$prize['prize_image'];
            if (!empty($prize['image'])) $candidates[] = (string)$prize['image'];
            if (!empty($prize['pic_url'])) $candidates[] = (string)$prize['pic_url'];

            foreach ($candidates as $path) {
                $p = trim($path);
                if ($p === '') continue;
                if (preg_match('/^https?:\/\//i', $p)) {
                    return $p;
                }
                $p = str_replace('\\', '/', $p);
                if (strpos($p, '//') === 0) {
                    $p = '/' . ltrim($p, '/');
                }
                if (preg_match('/^(uploads\/|upload\/)/i', $p)) {
                    $p = '/' . ltrim(preg_replace('/^upload\//i', 'uploads/', $p), '/');
                }
                return cdnurl($p, true);
            }
        }

        return cdnurl('/assets/fallback_prizes/fallback_prize_01.png', true);
    }

    /**
     * 处理微信退款
     */
    /**
     * 处理微信退款 - 直接HTTP请求
     */
    private function processWechatRefund($order, $reason = '')
    {
        // 微信配置（统一从配置文件获取）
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
        
        // 测试模式：直接模拟退款成功，便于本地/联调环境不依赖证书
        if ($isTest) {
            return [
                'success' => true,
                'refund_id' => 'TEST-REFUND-' . uniqid(),
                'refund_amount' => $order['order_amount']
            ];
        }
        
        // 退款参数
        $refundNo = 'TK' . date('YmdHis') . rand(1000, 9999);
        $refundAmount = intval($order['order_amount'] * 100); // 转为分
        $nonce_str = md5(uniqid());
        
        // 准备参数
        $params = [
            'appid' => $appid,
            'mch_id' => $mch_id,
            'nonce_str' => $nonce_str,
            'transaction_id' => $order['wx_transaction_id'],
            'out_refund_no' => $refundNo,
            'total_fee' => $refundAmount,
            'refund_fee' => $refundAmount,
            'refund_desc' => $reason ?: '用户申请退款'
        ];
        
        // 生成签名
        ksort($params);
        $signStr = '';
        foreach ($params as $k => $v) {
            $signStr .= $k . '=' . $v . '&';
        }
        $signStr .= 'key=' . $key;
        $sign = strtoupper(md5($signStr));
        $params['sign'] = $sign;
        
        // 转为XML
        $xml = '<xml>';
        foreach ($params as $k => $v) {
            $xml .= '<' . $k . '><![CDATA[' . $v . ']]></' . $k . '>';
        }
        $xml .= '</xml>';
        
        // 发送请求到微信
        $url = 'https://api.mch.weixin.qq.com/secapi/pay/refund';
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $xml);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        
        // 使用配置中的证书（生产环境必须配置）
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
            return [
                'success' => false,
                'error_msg' => 'CURL错误：' . $error
            ];
        }
        
        if ($httpCode != 200) {
            return [
                'success' => false,
                'error_msg' => 'HTTP错误：' . $httpCode
            ];
        }
        
        // 解析XML响应
        $result = simplexml_load_string($response, 'SimpleXMLElement', LIBXML_NOCDATA);
        $result = json_decode(json_encode($result), true);
        
        // 检查结果
        if ($result['return_code'] == 'SUCCESS' && $result['result_code'] == 'SUCCESS') {
            return [
                'success' => true,
                'refund_id' => $result['refund_id'],
                'refund_amount' => $order['order_amount']
            ];
        } else {
            return [
                'success' => false,
                'error_msg' => $result['return_msg'] ?? $result['err_code_des'] ?? '退款失败'
            ];
        }
    }

    /**
     * 获取微信支付配置
     */
    private function getWechatConfig()
    {
        // 从配置文件获取微信配置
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

        // 只有当证书文件存在时才添加证书配置
        if (!empty($payConfig['cert_path']) && file_exists($payConfig['cert_path'])) {
            $wechatConfig['cert_path'] = $payConfig['cert_path'];
        }
        
        if (!empty($payConfig['key_path']) && file_exists($payConfig['key_path'])) {
            $wechatConfig['key_path'] = $payConfig['key_path'];
        }

        return $wechatConfig;
    }

    /**
     * 核销订单（历史入口兼容）
     * 薄代理方法，转发到Agent::verifyOrder
     */
    public function verify()
    {
        // 薄代理：直接转发到Agent控制器的verifyOrder方法
        // 由于Orders控制器已设置 noNeedLogin = ['*']，此方法无需登录验证
        
        $code   = $this->request->post('verification_code');
        $openid = $this->request->post('openid');
        $pin    = $this->request->post('pin');

        if (!$code) {
            return json(['code' => 0, 'msg' => '缺少核销码', 'data' => null]);
        }

        // 直接调用Agent的核心逻辑，使用相同的数据库操作
        \think\Db::startTrans();
        try {
            // ✅ 行级锁，防并发重复核销
            $order = \think\Db::name('order')->where('verification_code', $code)->lock(true)->find();
            if (!$order) {
                \think\Db::rollback();
                return json(['code' => 0, 'msg' => '订单不存在', 'data' => null]);
            }

            // ✅ 状态校验
            if ($order['pay_status'] !== 'paid') {
                \think\Db::rollback();
                return json(['code' => 0, 'msg' => '未支付订单不可核销', 'data' => null]);
            }

            // ✅ 幂等：已核销直接返回成功态详情
            if (intval($order['verification_status']) === 1) {
                \think\Db::rollback();
                $detail = $this->buildVerifyDetail($order);
                return json(['code' => 1, 'msg' => '已核销', 'data' => $detail]);
            }

            // ✅ 权限：使用相同的权限检查逻辑
            if (!$this->hasVerifyPermission($openid, $order)) {
                \think\Db::rollback();
                return json(['code' => 0, 'msg' => '无核销权限', 'data' => null]);
            }

            // ✅ 更新核销状态
            \think\Db::name('order')->where('order_id', $order['order_id'])->update([
                'verification_status' => 1,
                'verification_time'   => time(),
                'updatetime'          => time(),
            ]);

            \think\Db::commit();
            $order = \think\Db::name('order')->where('order_id', $order['order_id'])->find();
            $detail = $this->buildVerifyDetail($order);
            return json(['code' => 1, 'msg' => '核销成功', 'data' => $detail]);

        } catch (\Throwable $e) {
            \think\Db::rollback();
            return json(['code' => 0, 'msg' => '核销失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 权限检查（复用Agent的逻辑）
     */
    private function hasVerifyPermission($openid, $order)
    {
        // 设备商家归属
        $deviceMerchantId = 0;
        try {
            if (!empty($order['device_id'])) {
                $dev = \think\Db::name('device')->where('device_id', $order['device_id'])->field('shiti_shangjia_id')->find();
                $deviceMerchantId = intval($dev['shiti_shangjia_id'] ?? 0);
            }
        } catch (\Throwable $e) { /* ignore */ }

        // ① 后台已登录（FastAdmin）
        $auth = new Auth();
        if ($auth->isLogin()) {
            // 超级管理员放行
            if (method_exists($auth, 'isSuperAdmin') && $auth->isSuperAdmin()) {
                return true;
            }
            // 登录管理员需同商家归属（管理员ID与设备实体商家ID一致）
            if ($deviceMerchantId > 0) {
                return intval($auth->id) === $deviceMerchantId;
            }
            return false;
        }

        // ② openid → staff/admin 绑定（同一 appid 下，使用小程序 appid）
        $appid = config('wechat.miniprogram.appid');

        // staff 绑定表：必须匹配门店/商家归属
        $staff = null;
        try {
            $staff = \think\Db::name('staff_wechat_binds')->where([
                'appid'  => $appid,
                'openid' => $openid,
            ])->find();
        } catch (\Throwable $e) {}
        if ($staff) {
            $staffStoreId = intval($staff['store_id'] ?? 0);
            if ($deviceMerchantId > 0 && $staffStoreId > 0) {
                return $staffStoreId === $deviceMerchantId;
            }
            return false;
        }

        // admin 绑定表：管理员必须与设备商家ID一致
        $adminBind = null;
        try {
            $adminBind = \think\Db::name('admin_wechat_binds')->where([
                'appid'  => $appid,
                'openid' => $openid,
            ])->find();
        } catch (\Throwable $e) {}
        if ($adminBind) {
            $adminId = intval($adminBind['admin_id'] ?? 0);
            if ($deviceMerchantId > 0 && $adminId > 0) {
                return $adminId === $deviceMerchantId;
            }
            return false;
        }

        return false;
    }

    /**
     * 构建核销详情（复用Agent的逻辑）
     */
    private function buildVerifyDetail($o)
    {
        // 获取奖品和设备信息
        $orderDetail = \think\Db::name('order')
            ->alias('o')
            ->join('prize p', 'o.prize_id = p.id', 'LEFT')
            ->join('device d', 'o.device_id = d.device_id', 'LEFT')
            ->field('o.*, p.prize_name, d.install_location, d.device_code')
            ->where('o.order_id', $o['order_id'])
            ->find();

        return [
            'order_no'         => $orderDetail['order_no'] ?? $orderDetail['order_id'],
            'prize_name'       => $orderDetail['prize_name'] ?? '',
            'device_code'      => $orderDetail['device_code'] ?? '',
            'install_location' => $orderDetail['install_location'] ?? '',
            'verified_at'      => $orderDetail['verification_time'] ? date('Y-m-d H:i:s', $orderDetail['verification_time']) : '',
        ];
    }
}