<?php

namespace app\index\controller;

use think\Controller;

/**
 * 小程序码演示页面
 */
class Minicode extends Controller
{
    /**
     * 演示页面
     */
    public function index()
    {
        return $this->fetch();
    }
    
    /**
     * 模拟生成接口
     */
    public function demo()
    {
        $device_code = $this->request->post('device_code', 'DEMO_001');
        
        // 模拟小程序码生成流程
        $result = [
            'device_code' => $device_code,
            'scene' => "device={$device_code}&t=" . time(),
            'page' => 'pages/game/index',
            'api_url' => 'https://api.weixin.qq.com/wxa/getwxacodeunlimit',
            'need_appid' => true,
            'demo_qrcode' => request()->domain() . '/assets/img/demo_qrcode.png'
        ];
        
        return json([
            'code' => 1,
            'msg' => '模拟生成成功',
            'data' => $result,
            'tips' => [
                '这是模拟演示，真实生成需要微信小程序AppID',
                '用户扫码后将进入小程序并获取参数：device=' . $device_code,
                '小程序通过onLoad函数中的options.scene获取参数'
            ]
        ]);
    }
}
