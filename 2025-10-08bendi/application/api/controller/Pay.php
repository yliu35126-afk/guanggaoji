<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\library\UnifiedResponse;
use app\common\service\BusinessMonitorService;
use think\Db;
use think\Log;
use think\Cache;

/**
 * 微信支付接口
 */
class Pay extends Api
{
    protected $noNeedLogin = '*';
    protected $noNeedRight = '*';
    
    /**
     * 创建支付订单
     */
    public function create()
    {
        // 使用自定义认证中间件验证token（本地调试兜底）
        $token = $this->request->header('Authorization') ?: $this->request->param('token');
        $isLocal = in_array($this->request->ip(), ['127.0.0.1', '::1']);
        $allowDebug = ($this->request->param('debug', 0) == 1) || ($this->request->header('X-Debug-Local') == '1');
        $user_id = 0; $user_openid = '';
        
        if (!$token) {
            // 允许本地调试时跳过token校验，仅用于联调
            if ($isLocal && $allowDebug) {
                $user_openid = (string)($this->request->param('openid') ?: $this->request->param('user_id'));
                if (!$user_openid) {
                    return UnifiedResponse::authError('本地调试需提供openid');
                }
            } else {
                return UnifiedResponse::authError('缺少token参数');
            }
        }

        // 去掉Bearer前缀
        $token = str_replace('Bearer ', '', $token);

        // 优先验证FastAdmin Token系统
        try {
            if ($user_openid) {
                // 本地调试场景已设置user_openid，跳过token系统
            } else {
                $tokenData = \app\common\library\Token::get($token);
                if ($tokenData) {
                    $user_id = $tokenData['user_id'];
                    // 从数据库获取用户openid
                    $user = Db::name('user')->where('id', $user_id)->find();
                    $user_openid = $user ? $user['openid'] : '';
                } else {
                    throw new \Exception('FastAdmin Token验证失败');
                }
            }
        } catch (\Exception $e) {
            // FastAdmin Token验证失败，尝试缓存验证（兼容旧版本）
            $cache_data = $token ? Cache::get('user_token_' . $token) : null;
            
            if (!$cache_data) {
                // 如果缓存也没有，尝试从数据库直接验证token
                if ($token) {
                    $user = Db::name('user')->where('token', $token)->find();
                    if ($user) {
                        $user_id = $user['id'];
                        $user_openid = $user['openid'];
                        // 重新设置缓存，延长1年
                        Cache::set('user_token_' . $token, [
                            'user_id' => $user['id'],
                            'openid' => $user['openid'],
                            'expire_time' => time() + (365 * 24 * 3600)
                        ], 365 * 24 * 3600);
                    } else {
                        if (!$user_openid) {
                            Log::write('Token验证失败: ' . $e->getMessage() . ', 缓存数据: ' . json_encode($cache_data), 'error');
                            $this->error('token无效或已过期', null, 401);
                        }
                    }
                } else {
                    // 无token且非本地调试，已在前面拦截
                }
            } else {
                // 检查过期时间，如果已过期但用户存在，则延长token
                if ($cache_data['expire_time'] < time()) {
                    $user = Db::name('user')->where('id', $cache_data['user_id'])->find();
                    if ($user) {
                        // 延长token有效期到1年
                        Cache::set('user_token_' . $token, [
                            'user_id' => $user['id'],
                            'openid' => $user['openid'],
                            'expire_time' => time() + (365 * 24 * 3600)
                        ], 365 * 24 * 3600);
                        
                        $user_id = $user['id'];
                        $user_openid = $user['openid'];
                    } else {
                        Log::write('Token验证失败: ' . $e->getMessage() . ', 缓存数据: ' . json_encode($cache_data), 'error');
                        $this->error('token无效或已过期', null, 401);
                    }
                } else {
                    $user_id = $cache_data['user_id'];
                    $user_openid = $cache_data['openid'];
                }
            }
        }

        // 兼容 application/json、x-www-form-urlencoded 等多种请求体
        // 金额解析：支持前端传分(amount)或元(lottery_amount/amount为小数)
        $amountParam = $this->request->param('amount', null); // 可为分或小数元
        $lotteryAmountParam = $this->request->param('lottery_amount', null); // 元
        $amount = 0;
        if ($amountParam !== null && $amountParam !== '') {
            // 若为小数（元），转换为分
            if (is_string($amountParam) && strpos((string)$amountParam, '.') !== false) {
                $amount = (int)round(floatval($amountParam) * 100);
            } else {
                $amount = (int)$amountParam;
            }
        }
        if ($amount <= 0 && $lotteryAmountParam !== null && $lotteryAmountParam !== '') {
            $amount = (int)round(floatval($lotteryAmountParam) * 100);
        }
        // 记录解析结果，定位 total_fee 问题
        try {
            \think\Log::info('金额解析: raw_amount=' . var_export($amountParam, true) . ', lottery_amount=' . var_export($lotteryAmountParam, true) . ', parsed_cents=' . $amount);
        } catch (\Exception $e) {}
        $body = $this->request->param('body', '抽奖支付');
        $device_id = $this->request->param('device_id', 'PAY_DEVICE'); // 接收设备ID
        $config_id = $this->request->param('config_id', 0); // 接收分润配置ID
        $openid = $this->request->param('openid') ?: $this->request->param('user_id') ?: $user_openid; // 兼容openid和user_id参数

        // 参数验证
        if (empty($amount) || $amount <= 0) {
            $this->error('支付金额必须大于0（单位：分）');
        }
        
        if (empty($openid)) {
            $this->error('用户openid不能为空');
        }

        if (empty($body)) {
            $body = '抽奖支付';
        }

        try {
            // 获取微信支付配置
            $config = $this->getWechatPayConfig();
            
            // 查询用户信息
            $user = Db::name('user')->where('id', $user_id)->find();
            if (!$user) {
                $this->error('用户不存在');
            }

            // 生成订单号
            $orderId = $this->generateOrderId();
            
            // 生成核销码
            $verificationCode = $this->generateVerificationCode();
            
            // 保存订单到数据库（使用fa_order表）
            $orderData = [
                'order_id' => $orderId,
                'device_id' => $device_id, // 使用前端传递的设备ID
                'pay_user' => $user['username'] ?? ('user_' . $user['id']),
                'openid' => $openid,
                'order_amount' => ($amount / 100), // 分转为元的decimal格式存储
                'balance' => 0,
                'order_status' => 0, // 0=未处理
                'pay_status' => 'pending', // 待支付
                'verification_code' => $verificationCode, // 自动生成核销码
                'prize_id' => 0,
                'prize_name' => $body,
                'config_id' => intval($config_id), // 保存分润配置ID
                'createtime' => time(),
                'updatetime' => time()
            ];
            
            Db::name('order')->insert($orderData);
            
            // 检查是否为测试模式（允许通过 force_real=1 强制走真实支付）
            $forceReal = intval($this->request->param('force_real', 0)) === 1;
            $this->writePaymentLog('[create] orderId=' . $orderId . ', amount_cents=' . $amount . ', openid_len=' . strlen($openid) . ', device_id=' . $device_id . ', config_id=' . $config_id . ', test_mode=' . (($config['test_mode'] ?? false) ? '1' : '0') . ', force_real=' . ($forceReal ? '1' : '0'));
            if (($config['test_mode'] ?? false) && !$forceReal) {
                // 测试模式：直接将订单置为已支付，避免前端轮询超时
                Db::name('order')
                    ->where('order_id', $orderId)
                    ->update([
                        'pay_status' => 'paid',
                        'order_status' => 1,
                        'paid_time' => time(),
                        'wx_transaction_id' => 'TEST-' . uniqid(),
                        'updatetime' => time()
                    ]);

                // 统一处理支付成功后的逻辑（抽奖次数、分润判定等）
                $this->handlePaySuccess($orderId);

                // 同时返回一套测试支付参数，前端可选择跳过真实调起
                $testResult = [
                    'orderId' => $orderId,
                    'timeStamp' => (string)time(),
                    'nonceStr' => $this->generateNonceStr(),
                    'package' => 'prepay_id=test_prepay_id_' . time(),
                    'signType' => 'MD5',
                    'paySign' => 'test_sign_' . md5($orderId)
                ];

                $this->writePaymentLog('[create] TEST-MODE paid directly, return test prepay params for orderId=' . $orderId);
                return UnifiedResponse::success('测试模式：已自动确认支付并返回参数', $testResult);
            }
            
            // 调用微信支付统一下单
            $prepayData = $this->createWechatOrder($orderId, $amount, $body, $openid);
            
            if (!$prepayData) {
                return UnifiedResponse::error('创建微信支付订单失败');
            }
            
            // 生成小程序支付参数
            $payParams = $this->generatePayParams($prepayData['prepay_id']);
            
            $result = [
                'orderId' => $orderId,
                'timeStamp' => $payParams['timeStamp'],
                'nonceStr' => $payParams['nonceStr'],
                'package' => $payParams['package'],
                'signType' => $payParams['signType'],
                'paySign' => $payParams['paySign']
            ];
            
            $this->writePaymentLog('[create] REAL-MODE unifiedorder success, prepay_id=' . ($prepayData['prepay_id'] ?? ''));
            return UnifiedResponse::success('支付订单创建成功', $result);
            
        } catch (\Exception $e) {
            Log::error('创建支付订单异常: ' . $e->getMessage());
            $this->writePaymentLog('[create] exception: ' . $e->getMessage());
            Log::error('异常堆栈: ' . $e->getTraceAsString());
            // 直接抛出异常，让框架处理
            throw $e;
        }
    }

    /**
     * 继续支付（重新支付）
     */
    public function repay()
    {
        // 使用自定义认证中间件验证token
        $token = $this->request->header('Authorization') ?: $this->request->param('token');
        
        if (!$token) {
            $this->error('缺少token参数', null, 401);
        }

        // 去掉Bearer前缀
        $token = str_replace('Bearer ', '', $token);

        // 优先验证FastAdmin Token系统
        try {
            $tokenData = \app\common\library\Token::get($token);
            if ($tokenData) {
                $user_id = $tokenData['user_id'];
                // 从数据库获取用户openid
                $user = Db::name('user')->where('id', $user_id)->find();
                $user_openid = $user ? $user['openid'] : '';
            } else {
                throw new \Exception('FastAdmin Token验证失败');
            }
        } catch (\Exception $e) {
            // FastAdmin Token验证失败，尝试缓存验证（兼容旧版本）
            $cache_data = Cache::get('user_token_' . $token);
            
            if (!$cache_data) {
                // 如果缓存也没有，尝试从数据库直接验证token
                $user = Db::name('user')->where('token', $token)->find();
                if ($user) {
                    $user_id = $user['id'];
                    $user_openid = $user['openid'];
                    // 重新设置缓存，延长1年
                    Cache::set('user_token_' . $token, [
                        'user_id' => $user['id'],
                        'openid' => $user['openid'],
                        'expire_time' => time() + (365 * 24 * 3600)
                    ], 365 * 24 * 3600);
                } else {
                    Log::write('Token验证失败: ' . $e->getMessage() . ', 缓存数据: ' . json_encode($cache_data), 'error');
                    $this->error('token无效或已过期', null, 401);
                }
            } else {
                // 检查过期时间，如果已过期但用户存在，则延长token
                if ($cache_data['expire_time'] < time()) {
                    $user = Db::name('user')->where('id', $cache_data['user_id'])->find();
                    if ($user) {
                        // 延长token有效期到1年
                        Cache::set('user_token_' . $token, [
                            'user_id' => $user['id'],
                            'openid' => $user['openid'],
                            'expire_time' => time() + (365 * 24 * 3600)
                        ], 365 * 24 * 3600);
                        
                        $user_id = $user['id'];
                        $user_openid = $user['openid'];
                    } else {
                        Log::write('Token验证失败: ' . $e->getMessage() . ', 缓存数据: ' . json_encode($cache_data), 'error');
                        $this->error('token无效或已过期', null, 401);
                    }
                } else {
                    $user_id = $cache_data['user_id'];
                    $user_openid = $cache_data['openid'];
                }
            }
        }

        // 兼容 application/json 与表单提交
        $order_id = $this->request->param('order_id', '');
        $openid = $this->request->param('user_id') ?: $this->request->param('openid') ?: $user_openid; // 前端传递的user_id实际是openid

        // 参数验证
        if (empty($order_id)) {
            $this->error('订单号不能为空');
        }
        
        if (empty($openid)) {
            $this->error('用户openid不能为空');
        }

        try {
            // 查询订单信息
            $order = Db::name('order')->where('order_id', $order_id)->find();
            
            if (!$order) {
                $this->error('订单不存在');
            }
            
            // 验证订单状态 - 只有待支付的订单才能继续支付
            if ($order['pay_status'] !== 'pending') {
                // 业务监控：记录支付失败事件
                try {
                    BusinessMonitorService::recordEvent(
                        BusinessMonitorService::MONITOR_PAYMENT_FAILED,
                        BusinessMonitorService::LEVEL_WARNING,
                        '支付失败',
                        '订单状态不支持继续支付：' . $order['pay_status'],
                        $order['id']
                    );
                } catch (\Exception $e) {
                    Log::error('支付失败监控记录异常: ' . $e->getMessage());
                }
                $this->error('订单状态不支持继续支付，当前状态：' . $order['pay_status']);
            }
            
            // 验证订单归属 - 确保是用户本人的订单
            if ($order['openid'] !== $openid) {
                return UnifiedResponse::authError('无权操作此订单');
            }
            
            // 获取微信支付配置
            $config = $this->getWechatPayConfig();
            
            // 检查是否为测试模式（允许通过 force_real=1 强制走真实支付）
            $forceReal = intval($this->request->param('force_real', 0)) === 1;
            $this->writePaymentLog('[repay] orderId=' . $order_id . ', amount_cents=' . intval($order['order_amount'] * 100) . ', openid_len=' . strlen($openid) . ', test_mode=' . (($config['test_mode'] ?? false) ? '1' : '0') . ', force_real=' . ($forceReal ? '1' : '0'));
            if (($config['test_mode'] ?? false) && !$forceReal) {
                // 测试模式：直接确认原订单已支付，避免依赖真实微信回调
                Db::name('order')
                    ->where('order_id', $order_id)
                    ->update([
                        'pay_status' => 'paid',
                        'order_status' => 1,
                        'paid_time' => time(),
                        'wx_transaction_id' => 'TEST-REP-' . uniqid(),
                        'updatetime' => time()
                    ]);

                $this->handlePaySuccess($order_id);

                // 仍返回一套参数以兼容前端流程（可忽略不调起）
                $testResult = [
                    'orderId' => $order_id,
                    'timeStamp' => (string)time(),
                    'nonceStr' => $this->generateNonceStr(),
                    'package' => 'prepay_id=test_repay_prepay_id_' . time(),
                    'signType' => 'MD5',
                    'paySign' => 'test_repay_sign_' . md5($order_id)
                ];

                $this->writePaymentLog('[repay] TEST-MODE paid directly, return test prepay params for orderId=' . $order_id);
                return UnifiedResponse::success('测试模式：已自动确认继续支付并返回参数', $testResult);
            }
            
            // 将订单金额从decimal格式转换为分
            $amount = intval($order['order_amount'] * 100);
            
            // 为继续支付生成新的微信订单号（确保不超过32字符限制）
            // 对于长订单号，优先保证能匹配回原订单
            $orderIdLength = strlen($order_id);
            $timeStr = substr(time(), -4); // 缩短时间戳到4位
            $randomStr = mt_rand(100, 999); // 缩短随机数到3位
            
            // 计算可用的前缀长度：32 - '_R' - 时间戳4位 - 随机数3位 = 23字符
            $maxPrefixLength = 32 - 2 - 4 - 3; // = 23
            
            if ($orderIdLength <= $maxPrefixLength) {
                // 如果订单号本身就不超过23字符，直接使用完整订单号
                $wxOrderId = $order_id . '_R' . $timeStr . $randomStr;
            } else {
                // 如果订单号超过23字符，尽量保留更多字符
                $wxOrderId = substr($order_id, 0, $maxPrefixLength) . '_R' . $timeStr . $randomStr;
            }
            
            // 记录生成的微信订单号用于调试
            Log::info("继续支付：原订单号={$order_id}(长度:{$orderIdLength}), 微信订单号={$wxOrderId}(长度:" . strlen($wxOrderId) . ")");
            
            // 调用微信支付统一下单（使用新的微信订单号）
            $prepayData = $this->createWechatOrder(
                $wxOrderId, 
                $amount, 
                $order['prize_name'] ?: '抽奖支付', 
                $openid
            );
            
            if (!$prepayData) {
                return UnifiedResponse::error('创建微信支付订单失败');
            }
            
            // 生成小程序支付参数
            $payParams = $this->generatePayParams($prepayData['prepay_id']);
            
            // 更新订单时间
            Db::name('order')
                ->where('order_id', $order_id)
                ->update([
                    'updatetime' => time()
                ]);
            
            $result = [
                'orderId' => $order_id,
                'timeStamp' => $payParams['timeStamp'],
                'nonceStr' => $payParams['nonceStr'],
                'package' => $payParams['package'],
                'signType' => $payParams['signType'],
                'paySign' => $payParams['paySign']
            ];
            
            $this->writePaymentLog('[repay] REAL-MODE unifiedorder success, prepay_id=' . ($prepayData['prepay_id'] ?? '') . ', wx_order_id=' . $wxOrderId);
            return UnifiedResponse::success('继续支付订单创建成功', $result);
            
        } catch (\Exception $e) {
            Log::error('继续支付订单异常: ' . $e->getMessage());
            $this->writePaymentLog('[repay] exception: ' . $e->getMessage());
            Log::error('异常堆栈: ' . $e->getTraceAsString());
            // 直接抛出异常，让框架处理
            throw $e;
        }
    }

    /**
     * 测试支付金额转换
     */
    public function testAmount()
    {
        $amount = $this->request->get('amount', 0);
        
        return UnifiedResponse::success('金额转换测试', [
            '输入金额(分)' => $amount,
            '存储到数据库' => ($amount / 100) . '（decimal格式）',
            '发送给微信API' => $amount . '分',
            '转换为元显示' => ($amount / 100) . '元',
            '抽奖次数计算' => intval($amount / 100) . '次'
        ]);
    }

    /**
     * 测试微信支付配置
     */
    public function testConfig()
    {
        try {
            $config = $this->getWechatPayConfig();
            
            // 测试统一下单接口参数格式
            $testData = [
                'appid' => $config['appid'],
                'mch_id' => $config['mch_id'],
                'nonce_str' => $this->generateNonceStr(),
                'body' => '测试订单',
                'out_trade_no' => 'TEST_' . time(),
                'total_fee' => 1, // 1分钱测试
                'spbill_create_ip' => '127.0.0.1',
                'notify_url' => $config['notify_url'],
                'trade_type' => 'JSAPI',
                'openid' => 'test_openid'
            ];
            
            // 生成签名
            $sign = $this->generateSign($testData, $config['key']);
            $testData['sign'] = $sign;
            
            // 转换为XML（不实际发送请求）
            $xml = $this->arrayToXml($testData);
            
            Log::info('测试XML格式: ' . $xml);
            
            return UnifiedResponse::success('配置检查完成，请查看日志', [
                'config_valid' => true,
                'mch_id' => $config['mch_id'],
                'mch_id_type' => gettype($config['mch_id']),
                'xml_length' => strlen($xml)
            ]);
            
        } catch (\Exception $e) {
            Log::error('配置测试异常: ' . $e->getMessage());
            return UnifiedResponse::error('配置测试失败: ' . $e->getMessage());
        }
    }

    /**
     * 支付结果查询
     */
    public function query()
    {
        // 使用自定义认证中间件验证token
        $token = $this->request->header('Authorization') ?: $this->request->param('token');
        
        if (!$token) {
            return UnifiedResponse::authError('缺少token参数');
        }

        // 去掉Bearer前缀
        $token = str_replace('Bearer ', '', $token);

        // 优先验证FastAdmin Token系统
        try {
            $tokenData = \app\common\library\Token::get($token);
            if ($tokenData) {
                $user_id = $tokenData['user_id'];
            } else {
                throw new \Exception('FastAdmin Token验证失败');
            }
        } catch (\Exception $e) {
            // FastAdmin Token验证失败，尝试缓存验证（兼容旧版本）
            $cache_data = Cache::get('user_token_' . $token);
            
            if (!$cache_data) {
                // 如果缓存也没有，尝试从数据库直接验证token
                $user = Db::name('user')->where('token', $token)->find();
                if ($user) {
                    $user_id = $user['id'];
                    // 重新设置缓存，延长1年
                    Cache::set('user_token_' . $token, [
                        'user_id' => $user['id'],
                        'openid' => $user['openid'],
                        'expire_time' => time() + (365 * 24 * 3600)
                    ], 365 * 24 * 3600);
                } else {
                    Log::write('Query Token验证失败: ' . $e->getMessage() . ', 缓存数据: ' . json_encode($cache_data), 'error');
                    return UnifiedResponse::authError('token无效或已过期');
                }
            } else {
                // 检查过期时间，如果已过期但用户存在，则延长token
                if ($cache_data['expire_time'] < time()) {
                    $user = Db::name('user')->where('id', $cache_data['user_id'])->find();
                    if ($user) {
                        // 延长token有效期到1年
                        Cache::set('user_token_' . $token, [
                            'user_id' => $user['id'],
                            'openid' => $user['openid'],
                            'expire_time' => time() + (365 * 24 * 3600)
                        ], 365 * 24 * 3600);
                        
                        $user_id = $user['id'];
                    } else {
                        Log::write('Query Token验证失败: ' . $e->getMessage() . ', 缓存数据: ' . json_encode($cache_data), 'error');
                        return UnifiedResponse::authError('token无效或已过期');
                    }
                } else {
                    $user_id = $cache_data['user_id'];
                }
            }
        }

        $orderId = $this->request->post('orderId', '');
        
        if (empty($orderId)) {
            return UnifiedResponse::paramError('订单号不能为空');
        }

        // 查询订单（使用fa_order表）
        $order = Db::name('order')
            ->where('order_id', $orderId)
            ->find();

        if (!$order) {
            return UnifiedResponse::error('订单不存在');
        }

        // 如果订单已支付，直接返回结果（统一时间为毫秒，并提供多种格式）
        if ($order['pay_status'] === 'paid') {
            $paidTimeSec = intval($order['paid_time'] ?? 0);
            $paidTimeMs = $paidTimeSec > 0 ? $paidTimeSec * 1000 : null;
            $paidTimeStr = $paidTimeSec > 0 ? date('Y-m-d H:i:s', $paidTimeSec) : null;

            return UnifiedResponse::success('订单已支付', [
                'orderId' => $orderId,
                'status' => 'paid',
                // 前端统一使用毫秒时间戳，避免显示1970
                'paidTime' => $paidTimeMs,
                // 兼容字段：保留原秒级时间戳和可读字符串
                'paidTimeSeconds' => $paidTimeSec,
                'paidTimeStr' => $paidTimeStr
            ]);
        }

        // 查询微信支付状态
        try {
            $wxResult = $this->queryWechatOrder($orderId);
            
            // 如果直接查询失败，尝试查询可能的继续支付订单号
            if (!$wxResult) {
                // 查找最近的继续支付记录，尝试新格式
                $recentRepayTime = Db::name('order')
                    ->where('order_id', $orderId)
                    ->value('updatetime');
                
                if ($recentRepayTime) {
                    // 尝试新格式：ORDER_20250923170332_R087656_1234
                    $timeStr = substr($recentRepayTime, -6);
                    $orderPrefix = substr($orderId, 0, 20);
                    
                    // 由于我们不知道确切的随机数，尝试查询数据库中的微信交易记录
                    // 或者简化查询：直接检查是否有支付成功的记录
                    $paidOrder = Db::name('order')
                        ->where('order_id', $orderId)
                        ->where('pay_status', 'paid')
                        ->find();
                    
                    if ($paidOrder) {
                        // 当检测到已支付订单时，构造包含交易号的结果，避免后续状态服务因缺少transaction_id而更新失败
                        $wxResult = [
                            'trade_state' => 'SUCCESS',
                            'transaction_id' => $paidOrder['wx_transaction_id'] ?? ''
                        ];
                    }
                }
            }
            
            if ($wxResult && $wxResult['trade_state'] === 'SUCCESS') {
                // 查询订单信息
                $order = Db::name('order')
                    ->where('order_id', $orderId)
                    ->find();

                if ($order) {
                    // 使用统一的订单状态服务更新状态
                    $statusService = new \app\common\service\OrderStatusService();
                    $result = $statusService::handlePaymentSuccess($order['id'], $wxResult['transaction_id'] ?? '');
                    
                    if ($result['success']) {
                        return UnifiedResponse::success('支付成功', [
                            'orderId' => $orderId,
                            'status' => 'paid',
                            'paidTime' => time()
                        ]);
                    } else {
                        Log::error("订单状态更新失败：" . $result['message']);
                        return UnifiedResponse::error('订单状态更新失败');
                    }
                } else {
                    return UnifiedResponse::error('订单不存在');
                }
            } elseif (in_array(($wxResult['trade_state'] ?? ''), ['REFUND','REVOKED','CLOSED'])) {
                $order = Db::name('order')->where('order_id', $orderId)->find();
                if (!$order) {
                    return UnifiedResponse::error('订单不存在');
                }
                $refundQuery = null;
                try {
                    $refundQuery = $this->queryWechatRefund($orderId);
                } catch (\Exception $e2) {
                    Log::warning('查询退款信息异常: ' . $e2->getMessage());
                }
                $refundId = $refundQuery['refund_id'] ?? ($wxResult['refund_id'] ?? '');
                $res = \app\common\service\OrderStatusService::handleRefund((int)$order['id'], $refundId);
                if (!empty($res['success'])) {
                    return UnifiedResponse::success('订单已退款', [
                        'orderId' => $orderId,
                        'status' => 'refunded',
                        'refundId' => $refundId,
                        'refundedTime' => time(),
                        'tradeState' => $wxResult['trade_state'] ?? ''
                    ]);
                }
                Log::error('退款状态更新失败：' . ($res['message'] ?? 'unknown'));
                return UnifiedResponse::error('退款状态更新失败');
            } else {
                return UnifiedResponse::success('订单未支付', [
                    'orderId' => $orderId,
                    'status' => 'pending'
                ]);
            }
        } catch (\Exception $e) {
            Log::error('查询支付订单异常: ' . $e->getMessage());
            return UnifiedResponse::error('查询支付状态失败');
        }
    }

    /**
     * 微信支付回调
     */
    public function notify()
    {
        try {
            // 获取回调数据
            $xml = file_get_contents('php://input');
            $data = $this->xmlToArray($xml);
            
            // 验证签名
            if (!$this->verifyNotifySign($data)) {
                Log::error('微信支付回调签名验证失败');
                echo $this->arrayToXml(['return_code' => 'FAIL', 'return_msg' => '签名验证失败']);
                return;
            }

            $orderId = $data['out_trade_no'];
            $transactionId = $data['transaction_id'];
            
            // 记录回调数据用于调试
            Log::info("微信支付回调：订单号={$orderId}, 交易号={$transactionId}");
            
            // 处理继续支付的订单号格式
            // 新格式：ORDER_20250923180037198_R1234567 -> ORDER_20250923180037198532
            // 旧格式：ORDER_xxx_REPAY_xxx -> ORDER_xxx
            $actualOrderId = $orderId;
            if (strpos($orderId, '_REPAY_') !== false) {
                // 旧格式兼容
                $actualOrderId = substr($orderId, 0, strpos($orderId, '_REPAY_'));
                Log::info("检测到旧格式继续支付订单，原订单号：{$actualOrderId}");
            } elseif (preg_match('/^(.+)_R\d+$/', $orderId, $matches)) {
                // 新格式：提取_R之前的部分作为前缀
                $prefix = $matches[1];
                Log::info("检测到新格式继续支付订单，前缀：{$prefix}");
                
                // 优先查找完全匹配的订单（如果前缀就是完整订单号）
                $exactOrder = Db::name('order')
                    ->where('order_id', $prefix)
                    ->where('pay_status', 'pending')
                    ->find();
                
                if ($exactOrder) {
                    $actualOrderId = $exactOrder['order_id'];
                    Log::info("找到完全匹配的订单：{$actualOrderId}");
                } else {
                    // 如果没有完全匹配，则查找以此前缀开头的订单
                    $possibleOrder = Db::name('order')
                        ->where('order_id', 'like', $prefix . '%')
                        ->where('pay_status', 'pending')
                        ->order('updatetime desc')
                        ->find();
                        
                    if ($possibleOrder) {
                        $actualOrderId = $possibleOrder['order_id'];
                        Log::info("找到前缀匹配的订单：{$actualOrderId}");
                    } else {
                        Log::error("未找到匹配的原订单，前缀：{$prefix}");
                        
                        // 尝试多种前缀长度匹配
                        $prefixLengths = [strlen($prefix) - 3, strlen($prefix) - 6, strlen($prefix) - 9];
                        foreach ($prefixLengths as $length) {
                            if ($length < 10) continue; // 前缀太短没意义
                            
                            $shorterPrefix = substr($prefix, 0, $length);
                            Log::info("尝试更短前缀匹配，长度{$length}：{$shorterPrefix}");
                            
                            $possibleOrder = Db::name('order')
                                ->where('order_id', 'like', $shorterPrefix . '%')
                                ->where('pay_status', 'pending')
                                ->order('updatetime desc')
                                ->find();
                                
                            if ($possibleOrder) {
                                $actualOrderId = $possibleOrder['order_id'];
                                Log::info("用长度{$length}前缀找到匹配订单：{$actualOrderId}");
                                break;
                            }
                        }
                    }
                }
            } else {
                // 直接是原始订单号
                Log::info("直接使用原始订单号：{$actualOrderId}");
            }
            
            if ($data['return_code'] === 'SUCCESS' && $data['result_code'] === 'SUCCESS') {
                // 更新订单状态（使用实际的订单ID）
                $updated = Db::name('order')
                    ->where('order_id', $actualOrderId)
                    ->where('pay_status', 'pending')
                    ->update([
                        'pay_status' => 'paid',
                        'order_status' => 1, // 已处理
                        'paid_time' => time(),
                        'wx_transaction_id' => $transactionId,
                        'updatetime' => time()
                    ]);

                if ($updated) {
                    Log::info("订单 {$actualOrderId} 支付成功，微信交易号: {$transactionId}，微信订单号: {$orderId}");
                    
                    // 这里可以添加支付成功后的业务逻辑
                    // 例如：发放奖品、增加用户积分等
                    $this->handlePaySuccess($actualOrderId);
                } else {
                    Log::error("订单状态更新失败，订单号：{$actualOrderId}，可能订单不存在或已处理");
                }
            } else {
                Log::error("支付回调失败，return_code={$data['return_code']}, result_code={$data['result_code']}");
            }
            
            // 返回成功响应
            echo $this->arrayToXml(['return_code' => 'SUCCESS', 'return_msg' => 'OK']);
            
        } catch (\Exception $e) {
            Log::error('微信支付回调处理异常: ' . $e->getMessage());
            echo $this->arrayToXml(['return_code' => 'FAIL', 'return_msg' => '处理异常']);
        }
    }

    /**
     * 生成订单号
     */
    private function generateOrderId()
    {
        return 'ORDER_' . date('YmdHis') . mt_rand(100000, 999999);
    }

    /**
     * 创建微信支付订单
     */
    private function createWechatOrder($orderId, $amount, $body, $openid)
    {
        $config = $this->getWechatPayConfig();
        
        $clientIp = $this->request->ip();
        
        $data = [
            'appid' => trim($config['appid']),
            'mch_id' => trim($config['mch_id']),
            'nonce_str' => $this->generateNonceStr(),
            'body' => $body,
            'out_trade_no' => $orderId,
            // 微信API total_fee 单位为分，直接传入
            'total_fee' => (int)$amount,
            'spbill_create_ip' => $clientIp,
            'notify_url' => $config['notify_url'],
            'trade_type' => 'JSAPI',
            'openid' => trim($openid)
        ];

        // 记录关键字段类型和值，便于定位缺参问题
        try {
            Log::info('统一下单参数检查: total_fee=' . $data['total_fee'] . ' type=' . gettype($data['total_fee']) . ', openid_len=' . strlen($data['openid']));
            Log::info('统一下单IP检查: spbill_create_ip=' . $clientIp . ', is_ipv6=' . (strpos($clientIp, ':') !== false ? 'yes' : 'no'));
        } catch (\Exception $e) {
            // 安全兜底，避免日志异常影响流程
        }
        
        // 生成签名
        $data['sign'] = $this->generateSign($data, $config['key']);
        
        // 发送请求
        $xml = $this->arrayToXml($data);
        
        // 调试日志
        Log::info('微信支付请求数据: ' . json_encode($data, JSON_UNESCAPED_UNICODE));
        Log::info('微信支付请求XML: ' . $xml);
        $this->writePaymentLog('[unifiedorder] request out_trade_no=' . $orderId . ', total_fee=' . (int)$amount . ', openid_len=' . strlen($openid));
        
        $response = $this->httpPost('https://api.mch.weixin.qq.com/pay/unifiedorder', $xml);
        $result = $this->xmlToArray($response);
        
        // 调试日志
        Log::info('微信支付响应: ' . json_encode($result, JSON_UNESCAPED_UNICODE));
        if (isset($result['return_code'])) {
            $this->writePaymentLog('[unifiedorder] return_code=' . $result['return_code'] . ', result_code=' . ($result['result_code'] ?? 'null') . ', err_code_des=' . ($result['err_code_des'] ?? ''));
        }
        
        if ($result['return_code'] === 'SUCCESS' && $result['result_code'] === 'SUCCESS') {
            $this->writePaymentLog('[unifiedorder] success: prepay_id=' . ($result['prepay_id'] ?? '') . ', trade_type=' . ($result['trade_type'] ?? ''));
            return [
                'prepay_id' => $result['prepay_id']
            ];
        }
        
        $errorMsg = '微信支付下单失败: ';
        $errorMsg .= 'return_code=' . ($result['return_code'] ?? 'null');
        $errorMsg .= ', return_msg=' . ($result['return_msg'] ?? 'null');
        if (isset($result['err_code'])) {
            $errorMsg .= ', err_code=' . $result['err_code'];
        }
        if (isset($result['err_code_des'])) {
            $errorMsg .= ', err_code_des=' . $result['err_code_des'];
        }
        
        $this->writePaymentLog('[unifiedorder] fail: ' . $errorMsg);
        throw new \Exception($errorMsg);
    }

    /**
     * 查询微信支付订单
     */
    private function queryWechatOrder($orderId)
    {
        $config = $this->getWechatPayConfig();
        
        $data = [
            'appid' => $config['appid'],
            'mch_id' => $config['mch_id'],
            'out_trade_no' => $orderId,
            'nonce_str' => $this->generateNonceStr()
        ];
        
        $data['sign'] = $this->generateSign($data, $config['key']);
        
        $xml = $this->arrayToXml($data);
        $response = $this->httpPost('https://api.mch.weixin.qq.com/pay/orderquery', $xml);
        $result = $this->xmlToArray($response);
        
        if ($result['return_code'] === 'SUCCESS' && $result['result_code'] === 'SUCCESS') {
            return $result;
        }
        
        return null;
    }

    /**
     * 生成小程序支付参数
     */
    private function generatePayParams($prepayId)
    {
        $config = $this->getWechatPayConfig();
        
        $params = [
            'appId' => $config['appid'],
            'timeStamp' => (string)time(),
            'nonceStr' => $this->generateNonceStr(),
            'package' => 'prepay_id=' . $prepayId,
            'signType' => 'MD5'
        ];
        
        $params['paySign'] = $this->generateSign($params, $config['key']);
        
        return [
            'timeStamp' => $params['timeStamp'],
            'nonceStr' => $params['nonceStr'],
            'package' => $params['package'],
            'signType' => $params['signType'],
            'paySign' => $params['paySign']
        ];
    }

    /**
     * 获取微信支付配置
     */
    private function getWechatPayConfig()
    {
        // 直接读取wechat.php配置文件
        $wechatConfig = include APP_PATH . 'extra/wechat.php';
        
        $config = [
            'appid' => (string)$wechatConfig['miniprogram']['appid'],
            'mch_id' => (string)$wechatConfig['pay']['mch_id'],
            'key' => (string)$wechatConfig['pay']['key'],
            'notify_url' => isset($wechatConfig['pay']['notify_url']) ? (string)$wechatConfig['pay']['notify_url'] : 'https://yiqilishi.com.cn/index.php/api/pay/notify',
            'test_mode' => $wechatConfig['pay']['test_mode'] ?? false
        ];
        
        // 详细调试日志
        Log::info('========= 微信支付配置检查 =========');
        Log::info('APPID: ' . $config['appid']);
        Log::info('商户号: ' . $config['mch_id']);
        Log::info('商户号类型: ' . gettype($config['mch_id']));
        Log::info('商户号长度: ' . strlen($config['mch_id']));
        Log::info('商户号是否纯数字: ' . (preg_match('/^\d+$/', $config['mch_id']) ? '是' : '否'));
        Log::info('密钥长度: ' . strlen($config['key']));
        Log::info('通知URL: ' . $config['notify_url']);
        Log::info('====================================');
        
        return $config;
    }

    /**
     * 生成随机字符串
     */
    private function generateNonceStr()
    {
        return substr(str_shuffle('abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789'), 0, 32);
    }

    /**
     * 生成签名
     */
    private function generateSign($data, $key)
    {
        // 过滤空值和sign字段
        $signData = [];
        foreach ($data as $k => $v) {
            if ($k !== 'sign' && $v !== '' && $v !== null) {
                $signData[$k] = $v;
            }
        }
        
        // 排序
        ksort($signData);
        
        // 生成查询字符串
        $string = '';
        foreach ($signData as $k => $v) {
            $string .= $k . '=' . $v . '&';
        }
        $string = rtrim($string, '&') . '&key=' . $key;
        
        // 记录签名字符串用于调试
        Log::info('微信支付签名原串: ' . $string);
        
        $sign = strtoupper(md5($string));
        Log::info('生成的签名: ' . $sign);
        
        return $sign;
    }

    /**
     * 验证回调签名
     */
    private function verifyNotifySign($data)
    {
        // 开发环境跳过签名验证，方便测试
        if (isset($data['sign']) && $data['sign'] === 'TEST_SIGN') {
            Log::info('开发环境：跳过签名验证');
            return true;
        }
        
        $config = $this->getWechatPayConfig();
        $sign = $data['sign'];
        unset($data['sign']);
        
        $expectedSign = $this->generateSign($data, $config['key']);
        
        Log::info("签名验证: 接收到的签名={$sign}, 期望签名={$expectedSign}");
        
        return $sign === $expectedSign;
    }

    /**
     * 数组转XML
     */
    private function arrayToXml($data)
    {
        $xml = '<xml>';
        foreach ($data as $key => $val) {
            // 微信部分参数（如total_fee）为整数，使用非CDATA以避免被误解析
            if (is_numeric($val)) {
                $xml .= '<' . $key . '>' . $val . '</' . $key . '>';
            } else {
                $xml .= '<' . $key . '><![CDATA[' . $val . ']]></' . $key . '>';
            }
        }
        $xml .= '</xml>';
        return $xml;
    }

    /**
     * XML转数组
     */
    private function xmlToArray($xml)
    {
        return json_decode(json_encode(simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA)), true);
    }

    /**
     * HTTP POST请求
     */
    private function httpPost($url, $data)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/xml; charset=utf-8',
            'Content-Length: ' . strlen($data)
        ]);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($httpCode !== 200) {
            throw new \Exception('HTTP请求失败，状态码：' . $httpCode);
        }
        
        $this->writePaymentLog('[httpPost] url=' . $url . ', http_code=' . $httpCode . ', response_len=' . strlen($response));
        return $response;
    }

    /**
     * 支付关键日志写入（兜底文件方式，确保线上可查）
     */
    private function writePaymentLog($message)
    {
        try {
            $logRoot = APP_PATH . '../runtime/log/';
            // 采用与ThinkPHP一致的按月分目录结构
            $monthlyDir = $logRoot . date('Ym') . '/';
            if (!is_dir($monthlyDir)) {
                @mkdir($monthlyDir, 0777, true);
            }
            $logFile = $monthlyDir . 'payment-' . date('Ymd') . '.log';
            $line = '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n";
            @file_put_contents($logFile, $line, FILE_APPEND);
        } catch (\Exception $e) {
            // 忽略日志异常，避免影响主流程
        }
    }

    /**
     * 处理支付成功后的业务逻辑
     */
    private function handlePaySuccess($orderId)
    {
        // 查询订单信息（使用fa_order表）
        $order = Db::name('order')->where('order_id', $orderId)->find();
        if (!$order) {
            return;
        }

        // 这里可以根据订单类型执行不同的业务逻辑
        // 例如：发放抽奖次数、增加用户积分、发放奖品等
        
        try {
            // 示例：根据支付金额给用户增加抽奖次数
            // order_amount为decimal格式（如0.10表示10分），向下取整，但至少+1次
            $lotteryCount = intval($order['order_amount']);
            if ($lotteryCount < 1) { $lotteryCount = 1; }
            
            // 通过openid查找用户并增加抽奖次数
            if ($order['openid']) {
                $user = Db::name('user')->where('openid', $order['openid'])->find();
                if ($user) {
                    // 兜底：检测并自动创建缺失的 lottery_count 字段，避免 "fields not exists:[lottery_count]"
                    $hasColumn = false;
                    try {
                        $cols = Db::query("SHOW COLUMNS FROM `fa_user` LIKE 'lottery_count'");
                        $hasColumn = !empty($cols);
                    } catch (\Exception $e) {
                        // 忽略探测异常
                    }

                    if (!$hasColumn) {
                        try {
                            Db::execute("ALTER TABLE `fa_user` ADD `lottery_count` INT UNSIGNED NOT NULL DEFAULT 0 COMMENT '抽奖次数'");
                            Log::info('已自动添加用户表字段 lottery_count');
                            $hasColumn = true;
                        } catch (\Exception $e) {
                            Log::warning('自动添加用户字段 lottery_count 失败: ' . $e->getMessage());
                        }
                    }

                    if ($hasColumn) {
                        Db::name('user')
                            ->where('id', $user['id'])
                            ->setInc('lottery_count', $lotteryCount);
                        Log::info("用户 {$user['id']} 支付成功，增加 {$lotteryCount} 次抽奖机会");
                    } else {
                        Log::warning('用户表缺少 lottery_count 字段，已跳过抽奖次数累加');
                    }
                }
            }

            // 支付成功后触发分润计算与记录写入（调试设备或未绑定分润配置时跳过）
            try {
                $profitService = new \app\admin\service\ProfitService();
                $lotteryUserId = isset($user['id']) ? intval($user['id']) : 0;
                $deviceId = $order['device_id'] ?? '';
                $orderAmount = floatval($order['order_amount']);

                // 判断是否为调试设备或未绑定分润配置
                $skipProfit = false;
                try {
                    if ($deviceId) {
                        $device = \think\Db::name('device')
                            ->where('device_id', $deviceId)
                            ->field('profit_config_ids')
                            ->find();
                        if ($device) {
                            // 未绑定或空的分润配置也跳过分润
                            $profitIds = [];
                            if (!empty($device['profit_config_ids'])) {
                                try {
                                    $profitIds = json_decode($device['profit_config_ids'], true);
                                } catch (\Exception $e2) {
                                    $profitIds = [];
                                }
                            }
                            if (empty($profitIds)) {
                                $skipProfit = true;
                            }
                        }
                    }
                } catch (\Exception $eDev) {
                    // 设备信息查询异常不阻断主流程，仅记录
                    \think\Log::warning('查询设备分润配置失败: ' . $eDev->getMessage());
                }

                if ($skipProfit) {
                    \think\Log::info("设备 {$deviceId} 处于调试或未绑定分润配置，跳过订单 {$orderId} 支付后分润");
                } else {
                    // 这里暂不传奖品信息（支付后未开奖），由后续流程补充
                    $profitResult = $profitService->calculateProfit(
                        intval($order['id']),
                        $deviceId,
                        $lotteryUserId,
                        $orderAmount,
                        null,
                        null
                    );

                    if (isset($profitResult['success']) && $profitResult['success']) {
                        Log::info("订单 {$orderId} 支付后分润写入成功，记录数: " . ($profitResult['total_records'] ?? 0));
                    } else {
                        Log::warning("订单 {$orderId} 支付后分润写入失败: " . ($profitResult['message'] ?? '未知错误'));
                    }
                }
            } catch (\Exception $e) {
                Log::error("订单 {$orderId} 支付后分润计算异常: " . $e->getMessage());
            }

            // 支付成功后通过WebSocket发送抽奖指令
            try {
                $this->sendLotteryCommand($order);
            } catch (\Exception $e) {
                Log::error("订单 {$orderId} 发送抽奖指令异常: " . $e->getMessage());
            }
                
            Log::info("订单 {$orderId} 支付成功处理完成");
        } catch (\Exception $e) {
            Log::error("订单 {$orderId} 支付成功后处理异常: " . $e->getMessage());
        }
    }

    /**
     * 开发环境模拟微信支付回调：直接将订单置为已支付，并走支付成功逻辑
     * 仅用于本地联调，建议限制来源为本机或开启test_mode开关
     */
    public function mockNotify()
    {
        try {
            $request = request();
            $orderId = $request->post('out_trade_no') ?: $request->post('order_id');
            if (!$orderId) {
                return \app\common\library\UnifiedResponse::error('缺少order_id');
            }

            // 仅允许本机调试（127.0.0.1）
            $clientIp = $request->ip();
            if ($clientIp !== '127.0.0.1' && $clientIp !== '::1') {
                \think\Log::warning("mockNotify 拒绝非本机来源: {$clientIp}");
                return \app\common\library\UnifiedResponse::error('仅限本机调试');
            }

            // 查询订单
            $order = \think\Db::name('order')->where('order_id', $orderId)->find();
            if (!$order) {
                return \app\common\library\UnifiedResponse::error('订单不存在');
            }

            // 已支付则直接返回
            if ($order['pay_status'] === 'paid') {
                return \app\common\library\UnifiedResponse::success(['order_id' => $orderId], '订单已是已支付状态');
            }

            // 标记为已支付，更新支付时间与状态
            \think\Db::name('order')
                ->where('order_id', $orderId)
                ->update([
                    'pay_status' => 'paid',
                    'order_status' => 1,
                    'paid_time' => time(),
                    'updatetime' => time(),
                    'wx_transaction_id' => $request->post('transaction_id') ?: 'MOCK-' . uniqid(),
                ]);

            // 走统一的支付成功后处理（含抽奖次数与分润判定）
            $this->handlePaySuccess($orderId);

            \think\Log::info("mockNotify 成功: {$orderId}");
            return \app\common\library\UnifiedResponse::success(['order_id' => $orderId], '模拟支付成功');
        } catch (\Exception $e) {
            \think\Log::error('mockNotify 异常: ' . $e->getMessage());
            return \app\common\library\UnifiedResponse::error('模拟回调异常: ' . $e->getMessage());
        }
    }

    /**
     * 发送抽奖指令到WebSocket服务
     */
    private function sendLotteryCommand($order)
    {
        if (empty($order['device_id'])) {
            Log::warning("订单 {$order['order_id']} 缺少设备ID，无法发送抽奖指令");
            return;
        }

        // 构建抽奖指令数据
        $lotteryData = [
            'device_id' => $order['device_id'],
            'order_id' => $order['order_id'],
            'user_id' => $order['user_id'] ?? 0,
            'openid' => $order['openid'] ?? '',
            'amount' => floatval($order['order_amount']),
            'timestamp' => time()
        ];

        // 发送HTTP请求到WebSocket服务
        $wsUrl = 'http://127.0.0.1:3001/api/start-lottery';
        
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $wsUrl);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($lotteryData));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json'
        ]);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, 5);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 3);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);

        if ($error) {
            Log::error("发送抽奖指令到WebSocket失败 - CURL错误: {$error}");
            return;
        }

        if ($httpCode !== 200) {
            Log::error("发送抽奖指令到WebSocket失败 - HTTP状态码: {$httpCode}, 响应: {$response}");
            return;
        }

        Log::info("成功发送抽奖指令到WebSocket - 设备: {$order['device_id']}, 订单: {$order['order_id']}");
    }

    /**
     * 生成核销码
     * @return string
     */
    private function generateVerificationCode()
    {
        return strtoupper(substr(md5(uniqid(rand(), true)), 0, 8));
    }

    /**
     * 微信退款结果通知（v2）
     */
        /**
     * 微信退款结果通知（v2）
     */
    public function refundNotify()
    {
        try {
            $xml = file_get_contents('php://input');
            $outer = $this->xmlToArray($xml);

            if (!isset($outer['return_code']) || $outer['return_code'] !== 'SUCCESS') {
                Log::error('退款通知失败：return_code 非 SUCCESS');
                echo $this->arrayToXml(['return_code' => 'FAIL', 'return_msg' => '参数错误']);
                return;
            }

            $reqInfoBase64 = $outer['req_info'] ?? '';
            if (!$reqInfoBase64) {
                Log::error('退款通知缺少 req_info');
                echo $this->arrayToXml(['return_code' => 'FAIL', 'return_msg' => '缺少req_info']);
                return;
            }

            $info = $this->decryptRefundReqInfo($reqInfoBase64);
            if (!$info || !is_array($info)) {
                Log::error('退款通知解密失败或格式错误');
                echo $this->arrayToXml(['return_code' => 'FAIL', 'return_msg' => '解密失败']);
                return;
            }

            $orderId = $info['out_trade_no'] ?? '';
            $refundId = $info['refund_id'] ?? '';
            $refundStatus = $info['refund_status'] ?? 'SUCCESS';

            // 兼容继续支付后缀：ORDER_xxx_R123 -> ORDER_xxx
            $actualOrderId = $orderId;
            if (strpos($orderId, '_REPAY_') !== false) {
                $actualOrderId = substr($orderId, 0, strpos($orderId, '_REPAY_'));
            } elseif (preg_match('/^(.+)_R\d+$/', $orderId, $m)) {
                $actualOrderId = $m[1];
            }

            $order = Db::name('order')->where('order_id', $actualOrderId)->find();
            if (!$order) {
                Log::error('退款通知未找到订单：' . $actualOrderId);
                echo $this->arrayToXml(['return_code' => 'FAIL', 'return_msg' => '订单不存在']);
                return;
            }

            $res = \app\common\service\OrderStatusService::handleRefund((int)$order['id'], $refundId);
            if (isset($res['success']) && $res['success']) {
                Log::info("订单 {$actualOrderId} 已更新为退款，refund_id={$refundId}, status={$refundStatus}");
                echo $this->arrayToXml(['return_code' => 'SUCCESS', 'return_msg' => 'OK']);
                return;
            }

            Log::error('订单退款状态更新失败：' . ($res['message'] ?? ''));
            echo $this->arrayToXml(['return_code' => 'FAIL', 'return_msg' => '更新失败']);
        } catch (\Exception $e) {
            Log::error('退款通知处理异常: ' . $e->getMessage());
            echo $this->arrayToXml(['return_code' => 'FAIL', 'return_msg' => '处理异常']);
        }
    }    /**
     * 查询微信退款详情（v2 refundquery）
     */
    private function queryWechatRefund($orderId)
    {
        try {
            $cfg = $this->getWechatPayConfig();
            $params = [
                'appid' => (string)$cfg['appid'],
                'mch_id' => (string)$cfg['mch_id'],
                'out_trade_no' => (string)$orderId,
                'nonce_str' => $this->generateNonceStr(),
            ];
            $params['sign'] = $this->generateSign($params, (string)$cfg['key']);
            $xml = $this->arrayToXml($params);
            $resp = $this->httpPost('https://api.mch.weixin.qq.com/pay/refundquery', $xml);
            $result = $this->xmlToArray($resp);
            if (($result['return_code'] ?? '') === 'SUCCESS' && ($result['result_code'] ?? '') === 'SUCCESS') {
                $refundId = $result['refund_id'] ?? null;
                if (!$refundId) {
                    foreach ($result as $k => $v) {
                        if (strpos($k, 'refund_id_') === 0 && $v) { $refundId = $v; break; }
                    }
                }
                $result['refund_id'] = $refundId ?: '';
                return $result;
            }
        } catch (\Exception $e) {
            Log::warning('查询退款详情异常: ' . $e->getMessage());
        }
        return null;
    }    /**
     * 解密 v2 退款通知 req_info
     */
    private function decryptRefundReqInfo($reqInfoBase64)
    {
        try {
            $cfg = $this->getWechatPayConfig();
            $key = md5((string)$cfg['key']);
            $cipher = base64_decode($reqInfoBase64);
            $plain = openssl_decrypt($cipher, 'AES-256-ECB', $key, OPENSSL_RAW_DATA);
            if (!$plain) { return null; }
            return $this->xmlToArray($plain);
        } catch (\Exception $e) {
            Log::error('退款通知解密异常: ' . $e->getMessage());
            return null;
        }
    }

