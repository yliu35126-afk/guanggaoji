<?php

namespace app\api\controller;

use app\common\controller\Api;

/**
 * 小程序码生成控制器
 */
class MiniQrcode extends Api
{

    //如果$noNeedLogin为空表示所有接口都需要登录才能请求
    //如果$noNeedRight为空表示所有接口都需要验证权限才能请求
    //如果接口已经设置无需登录,那也就无需鉴权了
    //
    // 无需登录的接口,*表示全部
    protected $noNeedLogin = ['test', 'generate'];
    // 无需鉴权的接口,*表示全部
    protected $noNeedRight = ['*'];

    /**
     * 测试接口连通性
     */
    public function test()
    {
        $device_code = $this->request->get('device_code', 'TEST001');
        
        $this->success('小程序码接口连通正常', [
            'device_code' => $device_code,
            'timestamp' => time(),
            'message' => '接口工作正常'
        ]);
    }

    /**
     * 生成小程序码
     */
    public function generate()
    {
        $device_code = $this->request->param('device_code', null);
        if (!$device_code) {
            // 兼容别名参数：device 或 d
            $device_code = $this->request->param('device', null) ?: $this->request->param('d', null);
        }
        $scene = $this->request->param('scene', $device_code ?: 'DEMO');
        $width = intval($this->request->param('width', 430));
        $isHyaline = (bool)$this->request->param('is_hyaline', false);
        $page = $this->request->param('page', ''); // 可选：指定小程序页面路径
        
        if (!$device_code) {
            $this->error('缺少设备码参数');
        }

        // 1) 获取access_token（带缓存）
        $accessToken = $this->getAccessToken();
        if (!$accessToken) {
            // 本地/未配置环境下回退到演示二维码，便于开发联调
            $demoUrl = rtrim(request()->domain(), '/') . '/assets/img/demo_qrcode.png';
            // 持久化演示二维码，确保后台页面也可直接显示
            \think\Db::name('device')->where('device_id', $device_code)->update(['qrcode_url' => $demoUrl, 'updatetime' => time()]);
            $this->success('小程序码生成成功（本地演示）', [
                'device_code' => $device_code,
                'scene' => $scene,
                'qrcode_url' => $demoUrl,
                'qrcode_base64' => null,
                'is_demo' => true,
                'tips' => [
                    '当前为本地开发或未配置微信AppID/Secret，返回演示二维码',
                    '配置 wechat.miniprogram.appid 与 secret 后可生成真实小程序码',
                    '扫码演示二维码用于UI联调，不会进入真实小程序'
                ],
                'timestamp' => time()
            ]);
        }

        // 2) 调用微信接口生成小程序码（getwxacodeunlimit）
        $wxUrl = (config('wechat.api')['wxacode_unlimit'] ?? 'https://api.weixin.qq.com/wxa/getwxacodeunlimit') . '?access_token=' . $accessToken;
        $payload = [
            'scene' => strval($scene),
            'width' => $width,
            'is_hyaline' => $isHyaline,
        ];
        if (!empty($page)) {
            $payload['page'] = $page; // 注意：该页面需在小程序已发布版本中存在
        }

        $raw = $this->httpPostJson($wxUrl, json_encode($payload, JSON_UNESCAPED_UNICODE));
        if ($raw === false || $raw === null) {
            $this->error('请求微信接口失败');
        }

        // 3) 判断返回是否为错误JSON还是PNG二进制；如遇凭证问题，自动刷新并重试一次
        $isJson = false; $json = null;
        if (strlen($raw) > 0 && ($raw[0] === '{' || $raw[0] === '[')) {
            $json = json_decode($raw, true);
            $isJson = is_array($json);
        }
        if ($isJson && isset($json['errcode']) && $json['errcode'] != 0) {
            $errcode = intval($json['errcode']);
            $errmsg = $json['errmsg'] ?? '';
            $shouldRetry = ($errcode === 40001) || stripos($errmsg, 'invalid credential') !== false;
            if ($shouldRetry) {
                // 强制刷新稳定版 access_token 并重试一次
                $newToken = $this->getAccessToken(true);
                if ($newToken) {
                    $wxUrl2 = (config('wechat.api')['wxacode_unlimit'] ?? 'https://api.weixin.qq.com/wxa/getwxacodeunlimit') . '?access_token=' . $newToken;
                    $raw2 = $this->httpPostJson($wxUrl2, json_encode($payload, JSON_UNESCAPED_UNICODE));
                    if (!($raw2 === false || $raw2 === null)) {
                        $raw = $raw2;
                        $isJson = false; $json = null;
                        if (strlen($raw) > 0 && ($raw[0] === '{' || $raw[0] === '[')) {
                            $json = json_decode($raw, true);
                            $isJson = is_array($json);
                        }
                    }
                }
            }
        }
        if ($isJson && isset($json['errcode']) && $json['errcode'] != 0) {
            // 仍失败则回退演示二维码
            $demoUrl = rtrim(request()->domain(), '/') . '/assets/img/demo_qrcode.png';
            $errmsg = $json['errmsg'] ?? '生成小程序码失败';
            // 持久化演示二维码
            \think\Db::name('device')->where('device_id', $device_code)->update(['qrcode_url' => $demoUrl, 'updatetime' => time()]);
            $this->success('小程序码生成成功（演示回退）', [
                'device_code' => $device_code,
                'scene' => $scene,
                'qrcode_url' => $demoUrl,
                'qrcode_base64' => null,
                'is_demo' => true,
                'tips' => [
                    '微信接口错误：' . $errmsg,
                    '系统已自动尝试刷新access_token并重试一次',
                    '请检查微信小程序AppID、Secret、IP白名单与服务器网络'
                ],
                'timestamp' => time()
            ]);
        }

        // 4) 保存PNG到 public/uploads/minicode
        $root = dirname(__DIR__, 3); // backend 根目录
        $publicDir = $root . DIRECTORY_SEPARATOR . 'public';
        $saveDir = $publicDir . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'minicode';
        if (!is_dir($saveDir)) {
            @mkdir($saveDir, 0777, true);
        }
        $filename = preg_replace('/[^A-Za-z0-9_\-]/', '_', $device_code) . '.png';
        $savePath = $saveDir . DIRECTORY_SEPARATOR . $filename;
        $ok = file_put_contents($savePath, $raw);
        if ($ok === false) {
            $this->error('保存小程序码图片失败');
        }

        // 5) 构造返回URL与Base64
        $qrcodeUrl = request()->domain() . '/uploads/minicode/' . $filename;
        $base64 = 'data:image/png;base64,' . base64_encode($raw);

        // 持久化真实小程序码
        \think\Db::name('device')->where('device_id', $device_code)->update(['qrcode_url' => $qrcodeUrl, 'updatetime' => time()]);

        $this->success('小程序码生成成功', [
            'device_code' => $device_code,
            'scene' => $scene,
            'qrcode_url' => $qrcodeUrl,
            'qrcode_base64' => $base64,
            'timestamp' => time()
        ]);
    }

    /**
     * 获取微信access_token（缓存7200秒）
     */
    private function getAccessToken($forceRefresh = false)
    {
        // 1) 读取缓存（除非强制刷新）
        if (!$forceRefresh) {
            try {
                $cached = \think\Cache::get('wx_access_token_cache');
                if ($cached && isset($cached['token']) && isset($cached['expire_time']) && $cached['expire_time'] > time()) {
                    return $cached['token'];
                }
            } catch (\Throwable $e) { /* ignore */ }
        }

        // 2) 基本配置校验
        $conf = config('wechat.miniprogram');
        $appid = $conf['appid'] ?? '';
        $secret = $conf['secret'] ?? '';
        if (!$appid || !$secret) {
            return null;
        }

        // 3) 优先使用稳定版 access_token 接口（POST JSON）
        $stableUrl = config('wechat.api')['stable_access_token'] ?? 'https://api.weixin.qq.com/cgi-bin/stable_token';
        $payload = json_encode([
            'grant_type' => 'client_credential',
            'appid' => $appid,
            'secret' => $secret,
            'force_refresh' => (bool)$forceRefresh
        ], JSON_UNESCAPED_UNICODE);

        $resp = $this->httpPostJson($stableUrl, $payload);
        $data = $resp ? json_decode($resp, true) : null;

        // 4) 如稳定版失败，回退普通 access_token 接口（GET）
        if (!$data || isset($data['errcode'])) {
            $url = (config('wechat.api')['access_token'] ?? 'https://api.weixin.qq.com/cgi-bin/token')
                . '?grant_type=client_credential&appid=' . $appid . '&secret=' . $secret;
            $resp2 = @file_get_contents($url);
            $data = $resp2 ? json_decode($resp2, true) : null;
        }

        if (!$data || isset($data['errcode'])) {
            return null;
        }

        $token = $data['access_token'] ?? '';
        $expiresIn = intval($data['expires_in'] ?? 7200);
        if (!$token) {
            return null;
        }

        // 5) 写入缓存（提前过期，避免边界）
        $expire = time() + max(600, $expiresIn - 60);
        try {
            \think\Cache::set('wx_access_token_cache', [
                'token' => $token,
                'expire_time' => $expire
            ], $expiresIn);
        } catch (\Throwable $e) { /* ignore */ }

        return $token;
    }

    private function httpPostJson($url, $json)
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json'
        ]);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        // 适配Windows环境可能的证书问题
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        $resp = curl_exec($ch);
        curl_close($ch);
        return $resp;
    }

}