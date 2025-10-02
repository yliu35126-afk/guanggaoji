<?php

namespace app\api\controller;

use app\common\controller\Api;

/**
 * 小程序码生成API
 */
class Minicode extends Api
{
    protected $noNeedLogin = ['demo', 'generate'];
    protected $noNeedRight = ['*'];

    /**
     * 生成真实小程序码
     */
    public function generate()
    {
        $device_code = $this->request->post('device_code', '');
        $page = $this->request->post('page', ''); // 默认为空，使用小程序首页
        
        if (empty($device_code)) {
            $this->error('设备码不能为空');
        }
        
        // 读取微信配置
        $wechat_config = config('wechat.miniprogram');
        $appid = $wechat_config['appid'] ?? '';
        $secret = $wechat_config['secret'] ?? '';
        
        if (empty($appid) || empty($secret)) {
            $this->error('微信小程序配置不完整，请检查AppID和AppSecret');
        }
        
        try {
            // 生成场景值（小程序码参数，需要控制长度）
            $scene = 'd=' . $device_code;
            
            // 获取access_token
            $access_token = $this->getAccessToken($appid, $secret);
            
            if (!$access_token) {
                $this->error('获取微信access_token失败');
            }
            
            // 调用微信API生成小程序码
            $qrcode_data = $this->generateMiniQrcode($access_token, $scene, $page);
            
            if (!$qrcode_data) {
                $this->error('生成小程序码失败');
            }
            
            // 保存小程序码到本地
            $filename = 'minicode_' . $device_code . '_' . date('YmdHis') . '.jpg';
            $filepath = './uploads/minicode/' . $filename;
            
            // 确保目录存在
            $dir = dirname($filepath);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }
            
            // 保存文件
            if (file_put_contents($filepath, $qrcode_data)) {
                $result = [
                    'device_code' => $device_code,
                    'scene' => $scene,
                    'page' => $page ?: '小程序首页',
                    'qrcode_url' => request()->domain() . '/uploads/minicode/' . $filename,
                    'local_path' => $filepath,
                    'generated_at' => date('Y-m-d H:i:s')
                ];
                
                $this->success('小程序码生成成功', $result);
            } else {
                $this->error('保存小程序码文件失败');
            }
            
        } catch (\Exception $e) {
            // 记录详细错误信息
            $error_msg = $e->getMessage();
            $error_trace = $e->getTraceAsString();
            
            // 记录到日志
            \think\Log::error('小程序码生成异常: ' . $error_msg . "\n" . $error_trace);
            
            $this->error('生成小程序码异常：' . $error_msg);
        }
    }

    /**
     * 演示版本（模拟生成）
     */
    public function demo()
    {
        $device_code = $this->request->post('device_code', '');
        $page = $this->request->post('page', 'pages/game/index');
        
        if (empty($device_code)) {
            $this->error('设备码不能为空');
        }
        
        // 模拟生成小程序码
        $scene = 'device=' . $device_code . '&t=' . time();
        
        $result = [
            'device_code' => $device_code,
            'scene' => $scene,
            'page' => $page,
            'api_url' => 'https://api.weixin.qq.com/wxa/getwxacodeunlimit',
            'need_appid' => true,
            'demo_qrcode' => request()->domain() . '/assets/img/demo_qrcode.png'
        ];
        
        $this->success('模拟生成成功', $result, 1, [
            '这是模拟演示，真实生成需要微信小程序AppID',
            '用户扫码后将进入小程序并获取参数：device=' . $device_code
        ]);
    }
    
    /**
     * 获取微信access_token
     */
    private function getAccessToken($appid, $secret)
    {
        $cache_key = 'wechat_access_token_' . $appid;
        $cache_data = cache($cache_key);
        
        if ($cache_data && $cache_data['expires_time'] > time()) {
            return $cache_data['access_token'];
        }
        
        $url = "https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid={$appid}&secret={$secret}";
        
        $response = $this->httpGet($url);
        $data = json_decode($response, true);
        
        if (isset($data['access_token'])) {
            // 缓存access_token（有效期7200秒，提前10分钟过期）
            $cache_data = [
                'access_token' => $data['access_token'],
                'expires_time' => time() + $data['expires_in'] - 600
            ];
            cache($cache_key, $cache_data, $data['expires_in'] - 600);
            
            return $data['access_token'];
        }
        
        return false;
    }
    
    /**
     * 生成小程序码
     */
    private function generateMiniQrcode($access_token, $scene, $page)
    {
        $url = "https://api.weixin.qq.com/wxa/getwxacodeunlimit?access_token={$access_token}";
        
        $data = [
            'scene' => $scene,
            'width' => 430,
            'auto_color' => false,
            'line_color' => ['r' => 0, 'g' => 0, 'b' => 0],
            'is_hyaline' => false
        ];
        
        // 只有在页面不为空时才添加页面参数
        if (!empty($page)) {
            $data['page'] = $page;
        }
        
        $response = $this->httpPost($url, json_encode($data));
        
        // 检查返回内容是否为图片
        if (substr($response, 0, 10) === '{"errcode"') {
            $error = json_decode($response, true);
            return false; // 返回false而不是抛出异常
        }
        
        return $response;
    }
    
    /**
     * HTTP GET请求
     */
    private function httpGet($url)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code !== 200) {
            return false; // 返回false而不是抛出异常
        }
        
        return $response;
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
            'Content-Type: application/json',
            'Content-Length: ' . strlen($data)
        ]);
        
        $response = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code !== 200) {
            return false; // 返回false而不是抛出异常
        }
        
        return $response;
    }
}
