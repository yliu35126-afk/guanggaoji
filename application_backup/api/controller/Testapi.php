<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\admin\model\Prize as PrizeModel;
use app\admin\model\Device as DeviceModel;

/**
 * 测试接口
 */
class Testapi extends Api
{

    // 无需登录的接口
    protected $noNeedLogin = ['*'];
    // 无需鉴权的接口  
    protected $noNeedRight = ['*'];

    /**
     * 简单测试
     */
    public function test()
    {
        $device_id = $this->request->param('device_id', 'DEV_D10CC325258AF761');
        
        // 使用模型查询
        $deviceModel = new DeviceModel();
        $device = $deviceModel->where('device_id', $device_id)
                             ->field('id,device_id,jiangpin_gongyingshang_id')
                             ->find();
        
        $result = [
            'device_id' => $device_id,
            'query_result' => $device ? $device->toArray() : null,
            'has_device' => !empty($device),
            'supplier_id' => $device ? $device['jiangpin_gongyingshang_id'] : null
        ];
        
        $this->success('查询完成', $result);
    }

    /**
     * 测试设备奖品绑定
     */
    public function device()
    {
        $device_id = $this->request->param('device_id', '');
        
        if (empty($device_id)) {
            $this->error('设备ID不能为空');
        }

        try {
            // 1. 使用模型查询设备表
            $deviceModel = new DeviceModel();
            $device = $deviceModel->where('device_id', $device_id)->find();
            
            $debug_info = [
                'requested_device_id' => $device_id,
                'device_found' => !empty($device),
                'device_data' => $device ? $device->toArray() : null,
                'timestamp' => date('Y-m-d H:i:s')
            ];
            
            if (!$device) {
                $this->success('设备不存在', $debug_info);
                return;
            }

            // 2. 检查奖品供应商绑定情况
            $supplier_id = $device['jiangpin_gongyingshang_id'];
            $debug_info['supplier_bound'] = !empty($supplier_id);
            $debug_info['supplier_id'] = $supplier_id;
            
            if (!empty($supplier_id)) {
                // 3. 使用模型查询该供应商的奖品
                $prizeModel = new PrizeModel();
                $prizes = $prizeModel->where('supplier_user_id', $supplier_id)
                    ->where('status', 1)
                    ->select();
                
                $debug_info['prizes_count'] = count($prizes);
                $debug_info['prizes'] = $prizes ? $prizes->toArray() : [];
            } else {
                $debug_info['prizes_count'] = 0;
                $debug_info['prizes'] = [];
                $debug_info['message'] = '设备未绑定奖品供应商';
            }

            $this->success('设备信息查询成功', $debug_info);

        } catch (\Exception $e) {
            $this->error('查询失败：' . $e->getMessage() . ' Line: ' . $e->getLine() . ' File: ' . $e->getFile());
        }
    }
}
