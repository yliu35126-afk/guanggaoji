<?php

namespace app\api\controller;

use app\common\controller\Api;
use Exception;

/**
 * 小程序码生成测试
 */
class MiniQrcode extends Api
{
    protected $noNeedLogin = ['test', 'generate'];
    protected $noNeedRight = ['*'];

    /**
     * 测试生成小程序码
     * 游戏端调用此接口生成带设备码的小程序码
     */
    public function test()
    {
        $device_code = $this->request->get('device_code', 'TEST_DEVICE_001');
        
        try {
            // 1. 获取access_token
            $access_token = $this->getAccessToken();
            
            // 2. 生成小程序码
            $qrcode_data = $this->generateMiniQrcode($access_token, $device_code);
            
            // 3. 保存图片并返回URL
            $qrcode_url = $this->saveQrcodeImage($qrcode_data, $device_code);
            
            $this->success('小程序码生成成功', [
                'device_code' => $device_code,
                'qrcode_url' => $qrcode_url,
                'scan_tip' => '用户扫码后将带着设备码进入您的小程序'
            ]);
            
        } catch (Exception $e) {
            $this->error('生成失败：' . $e->getMessage());
        }
    }
    
    /**
     * 正式生成接口
     */
    public function generate()
    {
        $device_code = $this->request->post('device_code');
        $page = $this->request->post('page', 'pages/index/index'); // 小程序页面路径
        
        if (!$device_code) {
            $this->error('设备码不能为空');
        }
        
        try {
            $access_token = $this->getAccessToken();
            $qrcode_data = $this->generateMiniQrcode($access_token, $device_code, $page);
            $qrcode_url = $this->saveQrcodeImage($qrcode_data, $device_code);
            
            $this->success('生成成功', [
                'device_code' => $device_code,
                'qrcode_url' => $qrcode_url,
                'expire_time' => time() + 300 // 5分钟后重新生成
            ]);
            
        } catch (Exception $e) {
            $this->error($e->getMessage());
        }
    }

    /**
     * 获取微信access_token
     */
    private function getAccessToken()
    {
        // 从缓存获取
        $cache_key = 'wechat_mini_access_token';
        $access_token = cache($cache_key);
        
        if ($access_token) {
            return $access_token;
        }
        
        // 重新获取
        $config = config('wechat.miniprogram');
        $appid = $config['appid'];
        $secret = $config['secret'];
        
        if (empty($appid) || empty($secret)) {
            throw new Exception('请先配置小程序AppID和Secret');
        }
        
        $url = "https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid={$appid}&secret={$secret}";
        
        $response = file_get_contents($url);
        if (!$response) {
            throw new Exception('获取access_token失败');
        }
        
        $data = json_decode($response, true);
        if (isset($data['errcode'])) {
            throw new Exception('微信API错误：' . $data['errmsg']);
        }
        
        $access_token = $data['access_token'];
        $expires_in = $data['expires_in'] - 200; // 提前过期
        
        // 缓存token
        cache($cache_key, $access_token, $expires_in);
        
        return $access_token;
    }
    
    /**
     * 生成小程序码
     */
    private function generateMiniQrcode($access_token, $device_code, $page = 'pages/index/index')
    {
        $api_url = "https://api.weixin.qq.com/wxa/getwxacodeunlimit?access_token=" . $access_token;
        
        // 构建场景值（传递给小程序的参数）
        $scene = "device={$device_code}&t=" . time();
        
        $post_data = json_encode([
            'scene' => $scene,           // 场景值，最大32个字符
            'page' => $page,             // 小程序页面路径
            'width' => 430,              // 二维码宽度
            'auto_color' => false,       // 是否自动配置线条颜色
            'line_color' => ['r' => 0, 'g' => 0, 'b' => 0], // 线条颜色
            'is_hyaline' => false        // 是否需要透明底色
        ]);
        
        // 发送POST请求
        $context = stream_context_create([
            'http' => [
                'method' => 'POST',
                'header' => 'Content-Type: application/json',
                'content' => $post_data
            ]
        ]);
        
        $response = file_get_contents($api_url, false, $context);
        
        if (!$response) {
            throw new Exception('请求微信API失败');
        }
        
        // 检查是否返回了错误信息
        if (substr($response, 0, 1) === '{') {
            $error = json_decode($response, true);
            throw new Exception('微信API错误：' . ($error['errmsg'] ?? '未知错误'));
        }
        
        return $response; // 返回图片二进制数据
    }
    
    /**
     * 保存二维码图片
     */
    private function saveQrcodeImage($image_data, $device_code)
    {
        // 创建保存目录
        $save_dir = './public/uploads/minicode/' . date('Y/m/d/');
        if (!is_dir($save_dir)) {
            mkdir($save_dir, 0755, true);
        }
        
        // 生成文件名
        $filename = 'mini_' . $device_code . '_' . time() . '.jpg';
        $filepath = $save_dir . $filename;
        
        // 保存文件
        if (file_put_contents($filepath, $image_data) === false) {
            throw new Exception('保存图片失败');
        }
        
        // 返回访问URL - 使用当前域名而不是硬编码域名
        $domain = request()->domain();
        $url = $domain . '/uploads/minicode/' . date('Y/m/d/') . $filename;
        
        return $url;
    }
}
