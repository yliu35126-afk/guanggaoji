<?php

namespace app\api\controller;


use app\common\controller\Api;
use app\common\library\UnifiedResponse;
use think\Cache;
use think\Db;
use Exception;

/**
 * 小程序二维码生成控制器
 */
class Qrcode extends Api
{
    protected $noNeedLogin = ['generate', 'getDeviceQr'];
    protected $noNeedRight = ['*'];

    /**
     * 生成带参数的小程序二维码
     * 用于游戏端显示，用户扫码后带着设备码进入小程序
     */
    public function generate()
    {
        $device_code = $this->request->post('device_code');
        $scene_data = $this->request->post('scene_data', []);
        $page = $this->request->post('page', 'pages/index/index');
        $type = $this->request->post('type', 'device'); // 默认是设备类型，也可以是verification核销码类型
        
        if (!$device_code) {
            return UnifiedResponse::error('缺少设备码/核销码参数');
        }

        // 1. 生成场景值（小程序参数）
        $scene = $this->generateScene($device_code, $scene_data, $type);
        
        // 2. 根据类型决定查询逻辑
        if ($type === 'verification' || $type === 'referral') {
            // 核销码或推荐码类型：直接生成，不查数据库
            $qrcode_url = null;
        } else {
            // 设备类型：先查数据库是否已有有效二维码
            $qrcode_url = Db::name('device')->where('device_id', $device_code)->value('qrcode_url');
        }
        
        if ($qrcode_url && stripos($qrcode_url, 'http') === 0) {
            return UnifiedResponse::success('二维码生成成功', [
                'device_code' => $device_code,
                'qrcode_url' => $qrcode_url,
                'scene' => $scene,
                'expire_time' => time() + 300 // 5分钟有效期
            ]);
        }
        
        // 3. 数据库没有则尝试生成
        try {
            $qrcode_url = $this->getWxQrcode($scene, $page, $type);
            if ($qrcode_url && stripos($qrcode_url, 'http') === 0) {
                $this->saveQrcodeInfo($device_code, $scene, $qrcode_url, $type);
                
                // 只有设备类型才更新数据库
                if ($type === 'device') {
                    Db::name('device')->where('device_id', $device_code)->update(['qrcode_url' => $qrcode_url]);
                }
                
                return UnifiedResponse::success('二维码生成成功', [
                    'device_code' => $device_code,
                    'qrcode_url' => $qrcode_url,
                    'scene' => $scene,
                    'expire_time' => time() + 300 // 5分钟有效期
                ]);
            } else {
                return UnifiedResponse::error('二维码生成失败：未获取到有效图片URL');
            }
        } catch (Exception $e) {
            return UnifiedResponse::error('生成二维码失败：' . $e->getMessage());
        }
    }

    /**
     * 获取设备二维码信息
     * 用于查询二维码状态
     */
    public function getDeviceQr()
    {
        $device_code = $this->request->get('device_code');
        
        if (!$device_code) {
            return UnifiedResponse::error('缺少设备码参数');
        }

        $qrcode_info = Cache::get('device_qrcode_' . $device_code);
        
        if (!$qrcode_info) {
            return UnifiedResponse::error('二维码不存在或已过期');
        }

        return UnifiedResponse::success('获取成功', $qrcode_info);
    }

    /**
     * 生成小程序场景值
     */
    private function generateScene($device_code, $scene_data = [], $type = 'device')
    {
        // 根据类型生成不同的场景值
        if ($type === 'verification') {
            // 核销码类型
            return 'verification=' . $device_code;
        } elseif ($type === 'referral') {
            // 推荐码类型
            return 'referral=' . $device_code;
        } else {
            // 设备类型：只传递device参数，避免超长
            return 'device=' . $device_code;
        }
    }

    /**
     * 调用微信API生成小程序码
     */
    public function getWxQrcode($scene, $page = 'pages/index/index', $type = 'device')
    {
        $wxConfig = config('wechat.miniprogram');
        
        if (empty($wxConfig['appid']) || empty($wxConfig['secret'])) {
            throw new Exception('微信小程序配置未设置');
        }

        // 1. 获取access_token
        $access_token = $this->getAccessToken();
        
        // 2. 调用生成小程序码API
        $api_url = "https://api.weixin.qq.com/wxa/getwxacodeunlimit?access_token=" . $access_token;
        
        $post_data = [
            'scene' => $scene,
            'width' => 430,
            'auto_color' => false,
            'line_color' => ['r' => 0, 'g' => 0, 'b' => 0],
            'is_hyaline' => false
        ];
        if (!empty($page)) {
            $post_data['page'] = $page;
        }

        $response = $this->httpPost($api_url, json_encode($post_data));
        if (!$response) {
            throw new Exception('请求微信API失败');
        }

        // 3. 处理返回结果
        // 如果返回的是图片二进制数据，保存到本地
        if ($this->isImage($response)) {
            // 根据类型生成不同的文件名前缀
            $prefix = ($type === 'verification') ? 'verification_' : (($type === 'referral') ? 'referral_' : 'qrcode_');
            $filename = $prefix . md5($scene . time()) . '.jpg';
            $filepath = 'uploads/qrcode/' . date('Y/m/d/');
            $full_path = ROOT_PATH . 'public/' . $filepath;
            // 创建目录（ROOT_PATH更健壮）
            if (!is_dir($full_path)) {
                if (!mkdir($full_path, 0755, true) && !is_dir($full_path)) {
                    throw new Exception('二维码目录创建失败: ' . $full_path);
                }
            }
            $full_filename = $full_path . $filename;
            if (file_put_contents($full_filename, $response) === false) {
                throw new Exception('二维码图片写入失败: ' . $full_filename);
            }
            // 使用当前域名而不是硬编码域名
            $domain = request()->domain();
            $url = $domain . '/' . $filepath . $filename;
            return $url;
        } else {
            // 如果返回的是JSON错误信息
            $result = json_decode($response, true);
            $errmsg = is_array($result) && isset($result['errmsg']) ? $result['errmsg'] : '未知错误';
            throw new Exception('微信API错误：' . $errmsg);
        }
    }

    /**
     * 获取微信access_token
     */
    private function getAccessToken()
    {
        // 先从缓存获取
        $cache_key = 'wechat_access_token';
        $access_token = Cache::get($cache_key);
        
        if ($access_token) {
            return $access_token;
        }
        
        // 重新获取
        $wxConfig = config('wechat.miniprogram');
        $url = "https://api.weixin.qq.com/cgi-bin/token?grant_type=client_credential&appid={$wxConfig['appid']}&secret={$wxConfig['secret']}";
        
        $response = file_get_contents($url);
        
        if (!$response) {
            throw new Exception('获取access_token失败');
        }
        
        $data = json_decode($response, true);
        
        if (isset($data['errcode'])) {
            throw new Exception('获取access_token错误：' . $data['errmsg']);
        }
        
        $access_token = $data['access_token'];
        $expire_time = $data['expires_in'] - 200; // 提前200秒过期
        
        // 缓存access_token
        Cache::set($cache_key, $access_token, $expire_time);
        
        return $access_token;
    }

    /**
     * 保存二维码信息
     */
    private function saveQrcodeInfo($device_code, $scene, $qrcode_url, $type = 'device')
    {
        $qrcode_info = [
            'device_code' => $device_code,
            'scene' => $scene,
            'qrcode_url' => $qrcode_url,
            'type' => $type,
            'create_time' => time(),
            'expire_time' => time() + 300, // 5分钟有效期
            'status' => 'active'
        ];
        
        // 根据类型使用不同的缓存key
        $cache_key = ($type === 'verification')
            ? 'verification_qrcode_' . $device_code
            : (($type === 'referral') ? 'referral_qrcode_' . $device_code : 'device_qrcode_' . $device_code);
        Cache::set($cache_key, $qrcode_info, 300);
        
        return $qrcode_info;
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
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Content-Length: ' . strlen($data)
        ]);
        
        $response = curl_exec($ch);
        curl_close($ch);
        
        return $response;
    }

    /**
     * 判断是否为图片数据
     */
    private function isImage($data)
    {
        return substr($data, 0, 2) === "\xFF\xD8" || // JPEG
               substr($data, 0, 8) === "\x89PNG\x0D\x0A\x1A\x0A"; // PNG
    }
}
