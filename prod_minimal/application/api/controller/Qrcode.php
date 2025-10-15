<?php

namespace app\api\controller;

use app\common\controller\Api;
use think\Exception;
// 为了便于定位“不是二维码”的问题，增加详细日志
// 说明：日志输出到 runtime/log 下，便于核对生成过程与返回的图片URL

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
            \think\Log::record('[Qrcode.generate] 缺少文本或设备码 text/device_code 为空', 'warning');
            return json(['code' => 0, 'msg' => '缺少文本或设备码', 'data' => null]);
        }

        try {
            \think\Log::record('[Qrcode.generate] 开始生成，text=' . $text, 'info');
            $url = $this->makeQrImage($text);
            if ($url) {
                \think\Log::record('[Qrcode.generate] 生成成功，qrcode_url=' . $url, 'info');
                // 读取图片内容并返回base64，便于前端内联展示
                $root = ROOT_PATH;
                $public = $root . 'public' . DS;
                $dir = $public . 'uploads' . DS . 'qrcodes' . DS;
                $filename = md5($text) . '.png';
                $filepath = $dir . $filename;
                $base64 = null;
                if (is_file($filepath)) {
                    $img = @file_get_contents($filepath);
                    if ($img !== false && strlen($img) > 0) {
                        $base64 = 'data:image/png;base64,' . base64_encode($img);
                    }
                }
                return json(['code' => 1, 'msg' => '生成成功', 'data' => ['qrcode_url' => $url, 'qrcode_base64' => $base64]]);
            }
            \think\Log::record('[Qrcode.generate] 生成失败：未得到图片URL', 'error');
            return json(['code' => 0, 'msg' => '二维码生成失败', 'data' => null]);
        } catch (\Throwable $e) {
            \think\Log::record('[Qrcode.generate] 异常：' . $e->getMessage(), 'error');
            return json(['code' => 0, 'msg' => '二维码生成异常：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 供服务层内部直接调用的生成方法（避免HTTP自调用在内置服务器下阻塞）
     * @param string $text
     * @return array {code,msg,data}
     */
    public function generateDirect(string $text): array
    {
        if (!$text) {
            return ['code' => 0, 'msg' => '缺少文本', 'data' => null];
        }
        try {
            \think\Log::record('[Qrcode.generateDirect] 开始生成，text=' . $text, 'info');
            $url = $this->makeQrImage($text);
            if ($url) {
                \think\Log::record('[Qrcode.generateDirect] 生成成功，qrcode_url=' . $url, 'info');
                // 同步返回base64以便后台弹窗内联展示
                $root = ROOT_PATH;
                $public = $root . 'public' . DS;
                $dir = $public . 'uploads' . DS . 'qrcodes' . DS;
                $filename = md5($text) . '.png';
                $filepath = $dir . $filename;
                $base64 = null;
                if (is_file($filepath)) {
                    $img = @file_get_contents($filepath);
                    if ($img !== false && strlen($img) > 0) {
                        $base64 = 'data:image/png;base64,' . base64_encode($img);
                    }
                }
                return ['code' => 1, 'msg' => '生成成功', 'data' => ['qrcode_url' => $url, 'qrcode_base64' => $base64]];
            }
            \think\Log::record('[Qrcode.generateDirect] 生成失败：未得到图片URL', 'error');
            return ['code' => 0, 'msg' => '二维码生成失败', 'data' => null];
        } catch (\Throwable $e) {
            \think\Log::record('[Qrcode.generateDirect] 异常：' . $e->getMessage(), 'error');
            return ['code' => 0, 'msg' => '二维码生成异常：' . $e->getMessage(), 'data' => null];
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
            \think\Log::record('[Qrcode.verify] 缺少核销码', 'warning');
            return json(['code' => 0, 'msg' => '缺少核销码', 'data' => null]);
        }

        $text = "VERIFY:" . trim($code);
        try {
            \think\Log::record('[Qrcode.verify] 开始生成，text=' . $text, 'info');
            $url = $this->makeQrImage($text);
            if ($url) {
                \think\Log::record('[Qrcode.verify] 生成成功，qrcode_url=' . $url, 'info');
                // 返回base64内容，便于页面直接展示
                $root = ROOT_PATH;
                $public = $root . 'public' . DS;
                $dir = $public . 'uploads' . DS . 'qrcodes' . DS;
                $filename = md5($text) . '.png';
                $filepath = $dir . $filename;
                $base64 = null;
                if (is_file($filepath)) {
                    $img = @file_get_contents($filepath);
                    if ($img !== false && strlen($img) > 0) {
                        $base64 = 'data:image/png;base64,' . base64_encode($img);
                    }
                }
                return json(['code' => 1, 'msg' => '生成成功', 'data' => ['qrcode_url' => $url, 'qrcode_base64' => $base64]]);
            }
            \think\Log::record('[Qrcode.verify] 生成失败：未得到图片URL', 'error');
            return json(['code' => 0, 'msg' => '二维码生成失败', 'data' => null]);
        } catch (\Throwable $e) {
            \think\Log::record('[Qrcode.verify] 异常：' . $e->getMessage(), 'error');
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
            \think\Log::record('[Qrcode.makeQrImage] 已保存二维码文件：' . $filepath, 'info');
            return $this->buildUrl($filename);
        }

        \think\Log::record('[Qrcode.makeQrImage] 远程生成失败：' . $remote, 'error');
        throw new Exception('无法生成二维码图片');
    }

    private function buildUrl(string $filename): string
    {
        $domain = request()->domain();
        return $domain . '/uploads/qrcodes/' . $filename;
    }
}
