<?php

namespace app\api\controller;

use app\common\controller\Api;
use think\Exception;

/**
 * 通用二维码生成接口
 * - 为设备与订单核销码生成可展示的二维码图片
 */
class Qrcode extends Api
{
    // 小程序前端直接调用，无需登录与权限鉴定
    protected $noNeedLogin = ['*'];
    protected $noNeedRight = ['*'];

    /**
     * 生成通用二维码（如设备码）
     * POST 参数：text 或 device_code
     */
    public function generate()
    {
        $text = $this->request->post('text');
        $deviceCode = $this->request->post('device_code');
        if (!$text && $deviceCode) {
            $text = "DEVICE:" . $deviceCode;
        }
        if (!$text) {
            return json(['code' => 0, 'msg' => '缺少文本或设备码', 'data' => null]);
        }

        try {
            $url = $this->makeQrImage($text);
            if ($url) {
                return json(['code' => 1, 'msg' => '生成成功', 'data' => ['qrcode_url' => $url]]);
            }
            return json(['code' => 0, 'msg' => '二维码生成失败', 'data' => null]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '二维码生成异常：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 为核销码生成二维码
     * GET 参数：code（订单核销码）
     */
    public function verify()
    {
        $code = $this->request->param('code');
        if (!$code) {
            return json(['code' => 0, 'msg' => '缺少核销码', 'data' => null]);
        }

        $text = "VERIFY:" . trim($code);
        try {
            $url = $this->makeQrImage($text);
            if ($url) {
                return json(['code' => 1, 'msg' => '生成成功', 'data' => ['qrcode_url' => $url]]);
            }
            return json(['code' => 0, 'msg' => '二维码生成失败', 'data' => null]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '二维码生成异常：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 生成二维码图片并返回可访问URL
     * 优先本地缓存，失败时抛出异常
     */
    private function makeQrImage(string $text): ?string
    {
        $root = ROOT_PATH;
        $public = $root . 'public' . DS;
        $dir = $public . 'uploads' . DS . 'qrcodes' . DS;

        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }

        $filename = md5($text) . '.png';
        $filepath = $dir . $filename;

        // 已存在则直接复用
        if (is_file($filepath) && filesize($filepath) > 0) {
            return $this->buildUrl($filename);
        }

        // 使用公共二维码服务生成图片（无需额外依赖）
        // 若需要换成本地库，可在此接入 phpqrcode
        $remote = 'https://api.qrserver.com/v1/create-qr-code/?size=220x220&data=' . urlencode($text);
        $img = @file_get_contents($remote);
        if ($img) {
            file_put_contents($filepath, $img);
            return $this->buildUrl($filename);
        }

        throw new Exception('无法生成二维码图片');
    }

    private function buildUrl(string $filename): string
    {
        $domain = request()->domain();
        return $domain . '/uploads/qrcodes/' . $filename;
    }
}
