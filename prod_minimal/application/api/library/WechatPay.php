<?php

namespace app\api\library;

use think\Log;

/**
 * 微信支付类（基于APIv2）
 */
class WechatPay
{
    private $config;
    
    public function __construct($config)
    {
        $this->config = $config;
    }
    
    /**
     * 创建JSAPI支付订单
     */
    public function createJSAPIOrder($params)
    {
        $data = [
            'appid' => $this->config['appid'],
            'mch_id' => $this->config['mch_id'],
            'nonce_str' => $this->generateNonceStr(),
            'body' => $params['body'],
            'out_trade_no' => $params['out_trade_no'],
            'total_fee' => $params['total_fee'],
            'spbill_create_ip' => $params['spbill_create_ip'],
            'notify_url' => $this->config['notify_url'],
            'trade_type' => 'JSAPI',
            'openid' => $params['openid']
        ];
        
        // 生成签名
        $data['sign'] = $this->generateSign($data);
        
        // 转换为XML
        $xml = $this->arrayToXml($data);
        
        Log::info('微信支付统一下单请求: ' . $xml);
        
        // 发送请求
        $response = $this->httpPost('https://api.mch.weixin.qq.com/pay/unifiedorder', $xml);
        $result = $this->xmlToArray($response);
        
        Log::info('微信支付统一下单响应: ' . json_encode($result, JSON_UNESCAPED_UNICODE));
        
        if (!isset($result['return_code']) || $result['return_code'] !== 'SUCCESS') {
            throw new \Exception('微信支付通信失败: ' . ($result['return_msg'] ?? '未知错误'));
        }
        
        if (!isset($result['result_code']) || $result['result_code'] !== 'SUCCESS') {
            throw new \Exception('微信支付下单失败: ' . ($result['err_code_des'] ?? $result['err_code'] ?? '未知错误'));
        }
        
        return [
            'prepay_id' => $result['prepay_id'],
            'nonce_str' => $result['nonce_str']
        ];
    }
    
    /**
     * 生成JSAPI支付参数
     */
    public function buildJSAPIConfig($prepayId)
    {
        $data = [
            'appId' => $this->config['appid'],
            'timeStamp' => (string)time(),
            'nonceStr' => $this->generateNonceStr(),
            'package' => 'prepay_id=' . $prepayId,
            'signType' => 'MD5'
        ];
        
        $data['paySign'] = $this->generateSign($data);
        
        return $data;
    }
    
    /**
     * 验证回调签名
     */
    public function verifyNotifySign($data)
    {
        $sign = $data['sign'];
        unset($data['sign']);
        
        return $this->generateSign($data) === $sign;
    }
    
    /**
     * 生成签名
     */
    private function generateSign($data)
    {
        // 过滤空值
        $data = array_filter($data, function($value) {
            return $value !== null && $value !== '';
        });
        
        // 排序
        ksort($data);
        
        // 生成查询字符串
        $stringA = http_build_query($data);
        $stringA = urldecode($stringA);
        
        // 添加key
        $stringSignTemp = $stringA . '&key=' . $this->config['key'];
        
        // MD5签名并转大写
        $sign = strtoupper(md5($stringSignTemp));
        
        Log::info('签名原串: ' . $stringSignTemp);
        Log::info('生成签名: ' . $sign);
        
        return $sign;
    }
    
    /**
     * 生成随机字符串
     */
    private function generateNonceStr($length = 32)
    {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $str = '';
        for ($i = 0; $i < $length; $i++) {
            $str .= $chars[mt_rand(0, strlen($chars) - 1)];
        }
        return $str;
    }
    
    /**
     * 数组转XML
     */
    private function arrayToXml($data)
    {
        $xml = '<xml>';
        foreach ($data as $key => $value) {
            if (is_numeric($value)) {
                $xml .= '<' . $key . '>' . $value . '</' . $key . '>';
            } else {
                $xml .= '<' . $key . '><![CDATA[' . $value . ']]></' . $key . '>';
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
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        
        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);
        curl_close($ch);
        
        if ($response === false || !empty($error)) {
            throw new \Exception('HTTP请求失败: ' . $error);
        }
        
        if ($httpCode !== 200) {
            throw new \Exception('HTTP请求失败, 状态码: ' . $httpCode);
        }
        
        return $response;
    }
}
