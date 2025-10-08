<?php

namespace app\admin\library;

use think\Config;
use think\Log;
use Exception;

/**
 * 微信商户转账服务类
 */
class WechatTransfer
{
    private $config;
    private $mchId;
    private $apiKey;
    private $certPath;
    private $keyPath;
    private $transferMode;
    
    public function __construct()
    {
        // 读取基础配置
        $this->config = Config::get('wechat') ?: [];
        $pay = isset($this->config['pay']) ? $this->config['pay'] : [];
        $this->mchId = isset($pay['mch_id']) ? $pay['mch_id'] : '';
        $this->apiKey = isset($pay['key']) ? $pay['key'] : '';
        $this->certPath = isset($pay['cert_path']) ? $pay['cert_path'] : '';
        $this->keyPath = isset($pay['key_path']) ? $pay['key_path'] : '';
        $this->transferMode = isset($pay['transfer_mode']) ? $pay['transfer_mode'] : 'auto_v3';

        // 证书路径降级策略：优先 wechat.php，其次 site.php 中的 wechat_* 配置，最后项目默认 cert 目录
        $site = Config::get('site');
        if ((!$this->certPath || !is_file($this->certPath)) && isset($site['wechat_cert_path']) && is_file($site['wechat_cert_path'])) {
            $this->certPath = $site['wechat_cert_path'];
        }
        if ((!$this->keyPath || !is_file($this->keyPath)) && isset($site['wechat_key_path']) && is_file($site['wechat_key_path'])) {
            $this->keyPath = $site['wechat_key_path'];
        }

        $root = realpath(APP_PATH . '..');
        $defaultCert = $root . DIRECTORY_SEPARATOR . 'cert' . DIRECTORY_SEPARATOR . 'apiclient_cert.pem';
        $defaultKey  = $root . DIRECTORY_SEPARATOR . 'cert' . DIRECTORY_SEPARATOR . 'apiclient_key.pem';
        if ((!$this->certPath || !is_file($this->certPath)) && is_file($defaultCert)) {
            $this->certPath = $defaultCert;
        }
        if ((!$this->keyPath || !is_file($this->keyPath)) && is_file($defaultKey)) {
            $this->keyPath = $defaultKey;
        }

        // 记录最终路径，便于排查
        if (!is_file($this->keyPath)) {
            Log::warning('WechatTransfer 未找到商户私钥文件: ' . $this->keyPath);
        }
        if (!is_file($this->certPath)) {
            Log::warning('WechatTransfer 未找到商户证书文件: ' . $this->certPath);
        }
    }
    
    /**
     * 企业转账到微信用户（新模式-需用户确认）
     * @param string $openid 用户OpenID
     * @param int $amount 转账金额（分）
     * @param string $remark 转账备注
     * @param string $out_trade_no 商户订单号
     * @param string $userName 收款用户姓名（可选，2000元以上必填）
     * @return array
     */
    public function transfer($openid, $amount, $remark, $out_trade_no, $userName = '')
    {
        // 统一使用V3商家转账，禁止走V2旧接口，避免“升级前功能”错误
        // 支持两种V3模式：auto_v3（自动入账）与confirm_v3（用户确认收款）
        $mode = strtolower($this->transferMode);
        if ($mode === 'confirm_v3') {
            return $this->transferV3New($openid, $amount, $remark, $out_trade_no, $userName);
        }
        // 默认自动入账
        return $this->transferV3($openid, $amount, $remark, $out_trade_no);
    }
    /**
     * V2版本：企业付款到零钱
     */
    private function transferV2($openid, $amount, $desc, $partnerTradeNo)
    {
        // 金额转换为分
        $amountFen = intval($amount * 100);
        
        // V2版本请求参数
        $params = [
            'mch_appid' => $this->config['miniprogram']['appid'],
            'mchid' => $this->mchId,
            'nonce_str' => $this->generateNonceStr(),
            'partner_trade_no' => $partnerTradeNo,
            'openid' => $openid,
            'check_name' => 'NO_CHECK',
            'amount' => $amountFen,
            'desc' => $desc,
            'spbill_create_ip' => $this->getClientIp()
        ];
        
        // 生成签名
        $params['sign'] = $this->generateSign($params);
        
        // 转换为XML
        $xml = $this->arrayToXml($params);
        
        Log::info('微信V2转账请求参数: ' . $xml);
        
        // 发送请求
        $result = $this->postXmlCurl('https://api.mch.weixin.qq.com/mmpaymkttransfers/promotion/transfers', $xml, true);
        
        Log::info('微信V2转账响应: ' . $result);
        
        return $this->parseResult($result);
    }
    
    /**
     * V3版本：商家转账（需要用户确认收款）
     */
    private function transferV3($openid, $amount, $desc, $partnerTradeNo)
    {
        if (!$partnerTradeNo) {
            $partnerTradeNo = $this->generateTradeNo();
        }
        
        // 金额转换为分
        $amountFen = intval($amount * 100);
        
        // V3版本请求参数 - 商家转账
        $params = [
            'appid' => $this->config['miniprogram']['appid'],
            'out_batch_no' => $partnerTradeNo, // 商家批次单号
            'batch_name' => '管理员提现批次', // 批次名称
            'batch_remark' => '管理员提现', // 批次备注
            'total_amount' => $amountFen, // 转账总金额
            'total_num' => 1, // 转账总笔数
            'transfer_detail_list' => [
                [
                    'out_detail_no' => $partnerTradeNo . '001', // 去掉下划线，只用数字和字母
                    'transfer_amount' => $amountFen,
                    'transfer_remark' => $desc,
                    'openid' => $openid
                ]
            ],
            // 先不传transfer_scene_id，因为是选填的
            // 'transfer_scene_id' => '1001' // 转账场景ID：现金营销（必须是字符串）
        ];
        
        // 转换为JSON
        $json = json_encode($params, JSON_UNESCAPED_UNICODE);
        
        Log::info('微信V3转账请求参数: ' . $json);
        Log::info('商户号: ' . $this->mchId);
        Log::info('小程序AppID: ' . $this->config['miniprogram']['appid']);
        
        // 发送请求 - V3使用JSON格式
        $result = $this->postJsonCurl('https://api.mch.weixin.qq.com/v3/transfer/batches', $json);
        
        Log::info('微信V3转账响应: ' . $result);
        
        // 如果成功创建转账单，返回用户确认收款的信息
        return $this->parseV3Result($result);
    }
    
    /**
     * 生成商户订单号
     */
    private function generateTradeNo()
    {
        return $this->mchId . date('YmdHis') . mt_rand(1000, 9999);
    }
    
    /**
     * 生成随机字符串
     */
    private function generateNonceStr($length = 32)
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $str = '';
        for ($i = 0; $i < $length; $i++) {
            $str .= substr($chars, mt_rand(0, strlen($chars) - 1), 1);
        }
        return $str;
    }
    
    /**
     * 生成V3版本Authorization头
     */
    private function generateV3Authorization($method, $url, $body, $timestamp = null, $nonce = null)
    {
        $timestamp = $timestamp ?? time();
        $nonce = $nonce ?? $this->generateNonceStr();
        
        // 构造签名串
        $signStr = $method . "\n" . $url . "\n" . $timestamp . "\n" . $nonce . "\n" . $body . "\n";
        
        Log::info('V3签名原始字符串: ' . $signStr);
        
        // 使用商户私钥进行RSA-SHA256签名
        $privateKey = file_get_contents($this->keyPath);
        if (!$privateKey) {
            throw new \Exception('无法读取商户私钥文件');
        }
        
        $signature = '';
        if (!openssl_sign($signStr, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            throw new \Exception('RSA签名失败');
        }
        
        $signature = base64_encode($signature);
        
        // 构造Authorization头
        // 需要商户证书序列号，这里先使用一个占位符
        $serialNo = $this->getSerialNo();
        
        $authorization = sprintf(
            'WECHATPAY2-SHA256-RSA2048 mchid="%s",nonce_str="%s",timestamp="%s",serial_no="%s",signature="%s"',
            $this->mchId,
            $nonce,
            $timestamp,
            $serialNo,
            $signature
        );
        
        Log::info('V3 Authorization: ' . $authorization);
        
        return $authorization;
    }
    
    /**
     * 获取商户证书序列号
     */
    private function getSerialNo()
    {
        // 优先从证书提取序列号，如失败则尝试配置项
        $certContent = @file_get_contents($this->certPath);
        if (!$certContent) {
            $serialCfg = isset($this->config['pay']['serial_no']) ? trim($this->config['pay']['serial_no']) : '';
            if ($serialCfg !== '') {
                Log::info('使用配置中的商户证书序列号: ' . $serialCfg);
                return strtoupper($serialCfg);
            }
            throw new \Exception('无法读取商户证书文件，且未配置serial_no');
        }
        
        $cert = openssl_x509_parse($certContent);
        if (!$cert) {
            $serialCfg = isset($this->config['pay']['serial_no']) ? trim($this->config['pay']['serial_no']) : '';
            if ($serialCfg !== '') {
                Log::info('证书解析失败，回退使用配置serial_no: ' . $serialCfg);
                return strtoupper($serialCfg);
            }
            throw new \Exception('解析商户证书失败，且未配置serial_no');
        }
        
        // 获取序列号并转换为大写十六进制字符串
        $serialNumber = $cert['serialNumberHex'] ?? null;
        if (!$serialNumber) {
            // 如果没有serialNumberHex，尝试使用serialNumber
            if (isset($cert['serialNumber'])) {
                $serialNumber = strtoupper(dechex($cert['serialNumber']));
            } else {
                $serialCfg = isset($this->config['pay']['serial_no']) ? trim($this->config['pay']['serial_no']) : '';
                if ($serialCfg !== '') {
                    Log::info('证书无序列号字段，回退使用配置serial_no: ' . $serialCfg);
                    return strtoupper($serialCfg);
                }
                throw new \Exception('无法获取证书序列号，且未配置serial_no');
            }
        }
        
        // 确保序列号是大写
        $serialNo = strtoupper($serialNumber);
        
        Log::info('商户证书序列号: ' . $serialNo);
        
        return $serialNo;
    }

    /**
     * 生成签名
     */
    private function generateSign($params)
    {
        // 移除空值和sign参数
        $filteredParams = [];
        foreach ($params as $key => $value) {
            if ($value !== '' && $value !== null && $key !== 'sign') {
                $filteredParams[$key] = $value;
            }
        }
        
        // 按键名排序
        ksort($filteredParams);
        
        // 拼接字符串
        $string = '';
        foreach ($filteredParams as $key => $value) {
            $string .= $key . '=' . $value . '&';
        }
        $string .= 'key=' . $this->apiKey;
        
        // 记录签名原始字符串用于调试
        Log::info('签名原始字符串: ' . $string);
        
        // MD5加密并转大写
        $sign = strtoupper(md5($string));
        Log::info('生成的签名: ' . $sign);
        
        return $sign;
    }
    
    /**
     * 数组转XML
     */
    private function arrayToXml($array)
    {
        $xml = '<xml>';
        foreach ($array as $key => $value) {
            $xml .= '<' . $key . '><![CDATA[' . $value . ']]></' . $key . '>';
        }
        $xml .= '</xml>';
        return $xml;
    }
    
    /**
     * XML转数组
     */
    private function xmlToArray($xml)
    {
        $array = json_decode(json_encode(simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NOCDATA)), true);
        return $array;
    }
    
    /**
     * 发送CURL请求 - V3版本JSON格式
     */
    private function postJsonCurl($url, $json, $second = 30)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_TIMEOUT, $second);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        // 生成V3签名  
        $authorization = $this->generateV3Authorization('POST', '/v3/transfer/batches', $json);
        
        // V3版本需要设置请求头
        $headers = [
            'Content-Type: application/json',
            'Accept: application/json',
            'Authorization: ' . $authorization,
            'Wechatpay-Serial: ' . $this->getSerialNo(), // 商户证书序列号
            'User-Agent: Mozilla/5.0'
        ];
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        
        $data = curl_exec($ch);
        
        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new \Exception('CURL Error: ' . $error);
        }
        
        curl_close($ch);
        return $data;
    }

    /**
     * 发送CURL请求 - V2版本
     */
    private function postXmlCurl($url, $xml, $useCert = false, $second = 30)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_TIMEOUT, $second);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_HEADER, false);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        
        if ($useCert) {
            // 使用证书
            curl_setopt($ch, CURLOPT_SSLCERTTYPE, 'PEM');
            curl_setopt($ch, CURLOPT_SSLCERT, $this->certPath);
            curl_setopt($ch, CURLOPT_SSLKEYTYPE, 'PEM');
            curl_setopt($ch, CURLOPT_SSLKEY, $this->keyPath);
        }
        
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $xml);
        
        $data = curl_exec($ch);
        
        if (curl_errno($ch)) {
            $error = curl_error($ch);
            curl_close($ch);
            throw new \Exception('CURL Error: ' . $error);
        }
        
        curl_close($ch);
        return $data;
    }
    
    /**
     * 解析V3返回结果
     */
    private function parseV3Result($json)
    {
        $result = json_decode($json, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return ['success' => false, 'message' => 'JSON解析错误'];
        }
        
        // V3版本成功创建转账单时返回
        if (isset($result['out_batch_no'])) {
            return [
                'success' => true,
                'message' => '转账单创建成功，等待用户确认收款',
                'trade_no' => $result['out_batch_no'],
                'batch_id' => $result['batch_id'] ?? '',
                'transfer_id' => $result['transfer_id'] ?? '',
                'package_info' => $result['package_info'] ?? '', // 用于调起用户确认收款页面
                'data' => $result
            ];
        }
        
        // 错误处理
        $errorMsg = '转账失败';
        if (isset($result['message'])) {
            $errorMsg = $result['message'];
        } elseif (isset($result['detail'])) {
            $errorMsg = $result['detail'];
        } elseif (isset($result['code'])) {
            $errorMsg = $result['code'];
        }
        
        return [
            'success' => false,
            'message' => $errorMsg,
            'data' => $result
        ];
    }
    
    /**
     * 解析返回结果
     */
    private function parseResult($xml)
    {
        $result = $this->xmlToArray($xml);
        
        if (!isset($result['return_code'])) {
            return ['success' => false, 'message' => '微信接口返回格式错误'];
        }
        
        if ($result['return_code'] !== 'SUCCESS') {
            return [
                'success' => false, 
                'message' => $result['return_msg'] ?? '请求失败',
                'data' => $result
            ];
        }
        
        if ($result['result_code'] !== 'SUCCESS') {
            return [
                'success' => false,
                'message' => $result['err_code_des'] ?? '转账失败',
                'error_code' => $result['err_code'] ?? '',
                'data' => $result
            ];
        }
        
        return [
            'success' => true,
            'message' => '转账成功',
            'trade_no' => $result['partner_trade_no'],
            'payment_no' => $result['payment_no'] ?? '',
            'data' => $result
        ];
    }
    
    /**
     * 获取客户端IP
     */
    private function getClientIp()
    {
        // 获取服务器IP作为调用方IP
        $serverIp = $_SERVER['SERVER_ADDR'] ?? '127.0.0.1';
        
        // 如果是内网IP，尝试获取外网IP
        if (in_array($serverIp, ['127.0.0.1', '::1']) || 
            preg_match('/^(10\.|172\.(1[6-9]|2\d|3[01])\.|192\.168\.)/', $serverIp)) {
            
            // 尝试通过HTTP_X_FORWARDED_FOR获取真实IP
            if (isset($_SERVER['HTTP_X_FORWARDED_FOR'])) {
                $ips = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
                $serverIp = trim($ips[0]);
            } elseif (isset($_SERVER['HTTP_CLIENT_IP'])) {
                $serverIp = $_SERVER['HTTP_CLIENT_IP'];
            } elseif (isset($_SERVER['REMOTE_ADDR'])) {
                $serverIp = $_SERVER['REMOTE_ADDR'];
            } else {
                // 如果都获取不到，使用一个默认的公网IP
                $serverIp = '8.8.8.8';
            }
        }
        
        Log::info('使用的调用IP: ' . $serverIp);
        return $serverIp;
    }

    /**
     * 新模式转账API（需用户确认收款）
     * @param string $openid 用户OpenID
     * @param int $amount 转账金额（分）
     * @param string $remark 转账备注
     * @param string $out_trade_no 商户订单号
     * @param string $userName 收款用户姓名（可选）
     * @return array
     */
    public function transferV3New($openid, $amount, $remark, $out_trade_no, $userName = '')
    {
        try {
            $url = 'https://api.mch.weixin.qq.com/v3/fund-app/mch-transfer/transfer-bills';
            
            // 构建请求数据
            $data = [
                'appid' => $this->config['miniprogram']['appid'],
                'out_bill_no' => $out_trade_no,
                'transfer_scene_id' => '1005', // 佣金报酬场景
                'openid' => $openid,
                'transfer_amount' => intval($amount * 100), // 转换为分
                'transfer_remark' => $remark,
                'user_recv_perception' => '劳务报酬', // 用户收款感知：支持【劳务报酬】、【报销款】、【企业补贴】、【开工利是】
                'transfer_scene_report_infos' => [
                    [
                        'info_type' => '岗位类型',
                        'info_content' => '平台管理员'
                    ],
                    [
                        'info_type' => '报酬说明', 
                        'info_content' => '管理服务费'
                    ]
                ]
            ];
            
            // 如果提供了用户姓名且金额>=2000分，则加密传入
            if (!empty($userName) && $amount * 100 >= 200000) {
                // 注意：实际应用中需要用微信支付公钥加密用户姓名
                $data['user_name'] = $userName;
            }
            
            $json = json_encode($data, JSON_UNESCAPED_UNICODE);
            
            Log::info('微信新模式转账请求: ' . $json);
            
            // 生成V3签名和授权头
            $timestamp = time();
            $nonce = $this->generateNonceStr();
            $authorization = $this->generateV3Authorization('POST', '/v3/fund-app/mch-transfer/transfer-bills', $json, $timestamp, $nonce);
            
            $headers = [
                'Authorization: ' . $authorization,
                'Accept: application/json',
                'Content-Type: application/json',
                'User-Agent: Mozilla/5.0'
            ];
            
            // 发送CURL请求
            $curl = curl_init();
            curl_setopt_array($curl, [
                CURLOPT_URL => $url,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $json,
                CURLOPT_HTTPHEADER => $headers,
                CURLOPT_TIMEOUT => 30,
                CURLOPT_SSL_VERIFYPEER => false,
                CURLOPT_SSL_VERIFYHOST => false,
            ]);
            
            $result = curl_exec($curl);
            $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
            $error = curl_error($curl);
            curl_close($curl);
            
            if ($error) {
                throw new \Exception('CURL错误: ' . $error);
            }
            
            Log::info('微信新模式转账响应: ' . $result);
            
            $response = json_decode($result, true);
            
            if (isset($response['state'])) {
                if (in_array($response['state'], ['ACCEPTED', 'WAIT_USER_CONFIRM'])) {
                    return [
                        'success' => true,
                        'message' => '转账申请成功，等待用户确认收款',
                        'state' => $response['state'],
                        'transfer_bill_no' => $response['transfer_bill_no'] ?? '',
                        'package_info' => $response['package_info'] ?? '',
                        'out_bill_no' => $response['out_bill_no'] ?? $out_trade_no,
                        'data' => $response
                    ];
                } else {
                    return [
                        'success' => false,
                        'message' => '转账状态异常: ' . $response['state'],
                        'state' => $response['state'],
                        'data' => $response
                    ];
                }
            } else {
                $errorCode = $response['code'] ?? 'UNKNOWN';
                $errorMessage = $response['message'] ?? '未知错误';
                return [
                    'success' => false,
                    'message' => "转账失败: {$errorCode} - {$errorMessage}",
                    'error_code' => $errorCode,
                    'data' => $response
                ];
            }
            
        } catch (Exception $e) {
            Log::error('微信新模式转账异常: ' . $e->getMessage());
            return ['success' => false, 'message' => '转账异常: ' . $e->getMessage()];
        }
    }

    /**
     * 查询转账状态（新模式）
     * @param string $out_bill_no 商户订单号
     * @return array
     */
    public function queryTransferStatus($out_bill_no)
    {
        try {
            $url = "https://api.mch.weixin.qq.com/v3/fund-app/mch-transfer/transfer-bills/out-bill-no/{$out_bill_no}";
            
            // GET请求，body为空
            $result = $this->getJsonCurl($url);
            
            Log::info('查询转账状态响应: ' . $result);
            
            $response = json_decode($result, true);
            
            if (isset($response['state'])) {
                return [
                    'success' => true,
                    'state' => $response['state'],
                    'transfer_bill_no' => $response['transfer_bill_no'] ?? '',
                    'out_bill_no' => $response['out_bill_no'] ?? '',
                    'package_info' => $response['package_info'] ?? '',
                    'data' => $response
                ];
            } else {
                return [
                    'success' => false,
                    'message' => '查询失败',
                    'data' => $response
                ];
            }
            
        } catch (Exception $e) {
            Log::error('查询转账状态异常: ' . $e->getMessage());
            return ['success' => false, 'message' => '查询异常: ' . $e->getMessage()];
        }
    }

    /**
     * 取消转账（新模式）
     * @param string $out_bill_no 商户订单号
     * @return array
     */
    public function cancelTransfer($out_bill_no)
    {
        try {
            $url = "https://api.mch.weixin.qq.com/v3/fund-app/mch-transfer/transfer-bills/out-bill-no/{$out_bill_no}/cancel";
            
            // POST请求，但body为空
            $result = $this->postJsonCurlForCancel($url, '');
            
            Log::info('取消转账响应: ' . $result);
            
            $response = json_decode($result, true);
            
            if (isset($response['state']) && in_array($response['state'], ['CANCELLED', 'CANCEL_SUCCESS'])) {
                return [
                    'success' => true,
                    'message' => '转账已成功取消',
                    'state' => $response['state'],
                    'data' => $response
                ];
            } elseif (isset($response['code'])) {
                return [
                    'success' => false,
                    'message' => $response['message'] ?? '取消失败',
                    'error_code' => $response['code'],
                    'data' => $response
                ];
            } else {
                return [
                    'success' => true,
                    'message' => '取消请求已提交',
                    'data' => $response
                ];
            }
            
        } catch (Exception $e) {
            Log::error('取消转账异常: ' . $e->getMessage());
            return ['success' => false, 'message' => '取消异常: ' . $e->getMessage()];
        }
    }

    /**
     * 发送GET请求（V3 API）
     */
    private function getJsonCurl($url)
    {
        $authorization = $this->generateV3Authorization('GET', parse_url($url, PHP_URL_PATH), '');
        
        $headers = [
            'Authorization: ' . $authorization,
            'Accept: application/json',
            'Content-Type: application/json',
            'User-Agent: Mozilla/5.0'
        ];
        
        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        
        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        
        if ($error) {
            throw new \Exception('CURL错误: ' . $error);
        }
        
        if ($httpCode !== 200) {
            throw new \Exception('HTTP错误: ' . $httpCode);
        }
        
        return $response;
    }

    /**
     * 发送POST请求用于取消转账（V3 API）
     */
    private function postJsonCurlForCancel($url, $body = '')
    {
        $authorization = $this->generateV3Authorization('POST', parse_url($url, PHP_URL_PATH), $body);
        
        $headers = [
            'Authorization: ' . $authorization,
            'Accept: application/json',
            'Content-Type: application/json',
            'User-Agent: Mozilla/5.0'
        ];
        
        $curl = curl_init();
        curl_setopt_array($curl, [
            CURLOPT_URL => $url,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $body,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_SSL_VERIFYPEER => false,
            CURLOPT_SSL_VERIFYHOST => false,
        ]);
        
        $response = curl_exec($curl);
        $httpCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $error = curl_error($curl);
        curl_close($curl);
        
        if ($error) {
            throw new \Exception('CURL错误: ' . $error);
        }
        
        return $response;
    }
}