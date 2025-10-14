<?php

namespace app\admin\controller;

use app\common\controller\Backend;

/**
 * 价格奖池（分润配置）数据接口
 */
class Pricepool extends Backend
{
    /**
     * 列出启用状态的价格奖池（分润配置）
     * GET/POST: /admin/pricepool/list
     * 返回：{ code:1, msg:'', data: [ {id, config_name, lottery_amount} ] }
     */
         protected $noNeedRight = ['*'];
    public function list()
    {
        try {
            if (!$this->auth || !$this->auth->isLogin()) {
                return json(['code' => 0, 'msg' => '未登录', 'data' => []]);
            }

            // 读取启用的分润配置，并携带配置数据以便统计数量
            $rows = \think\Db::name('profit_config')
                ->where('status', 1)
                ->field('id, config_name, lottery_amount, config_data')
                ->order('lottery_amount asc, id desc')
                ->select();

            $result = [];
            foreach ($rows as $row) {
                $merchantCount = 0;
                $supplierCount = 0;
                if (!empty($row['config_data'])) {
                    $configData = json_decode($row['config_data'], true);
                    if (is_array($configData) && isset($configData['prizes'])) {
                        if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                            $merchantCount = count($configData['prizes']['merchant']['data']);
                        }
                        if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                            $supplierCount = count($configData['prizes']['supplier']['data']);
                        }
                    }
                }

                $result[] = [
                    'id' => (int)$row['id'],
                    'config_name' => $row['config_name'],
                    'lottery_amount' => (float)$row['lottery_amount'],
                    'merchant_count' => $merchantCount,
                    'supplier_count' => $supplierCount,
                    'total_count' => $merchantCount + $supplierCount,
                ];
            }

            return json(['code' => 1, 'msg' => '获取成功', 'data' => $result]);
        } catch (\Throwable $e) {
            \think\Log::error('Pricepool/list 异常: ' . $e->getMessage());
            return json(['code' => 0, 'msg' => '获取失败', 'data' => []]);
        }
    }

    /**
     * 根据分润配置ID获取奖品（区分商家/供应商）
     * GET: /admin/pricepool/prizes?config_id=123
     * 返回：{ code:1, msg:'', data: { config:{id,config_name,lottery_amount}, merchant:{count,data:[]}, supplier:{count,data:[]} } }
     */
    public function prizes()
    {
        try {
            if (!$this->auth || !$this->auth->isLogin()) {
                return json(['code' => 0, 'msg' => '未登录', 'data' => null]);
            }

            $configId = (int)$this->request->param('config_id');
            if (!$configId) {
                return json(['code' => 0, 'msg' => '缺少参数config_id', 'data' => null]);
            }

            $config = \think\Db::name('profit_config')
                ->where('id', $configId)
                ->field('id, config_name, lottery_amount, config_data')
                ->find();

            if (!$config || empty($config['config_data'])) {
                return json(['code' => 0, 'msg' => '分润配置不存在或数据为空', 'data' => null]);
            }

            $configData = json_decode($config['config_data'], true);
            $supplierPrizes = [];
            $merchantPrizes = [];

            if (isset($configData['prizes'])) {
                if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                    $merchantPrizes = $configData['prizes']['merchant']['data'];
                }
                if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                    $supplierPrizes = $configData['prizes']['supplier']['data'];
                }
            }

            $data = [
                'config' => [
                    'id' => (int)$config['id'],
                    'config_name' => $config['config_name'],
                    'lottery_amount' => (float)$config['lottery_amount']
                ],
                'merchant' => [
                    'count' => is_array($merchantPrizes) ? count($merchantPrizes) : 0,
                    'data' => $merchantPrizes
                ],
                'supplier' => [
                    'count' => is_array($supplierPrizes) ? count($supplierPrizes) : 0,
                    'data' => $supplierPrizes
                ]
            ];

            return json(['code' => 1, 'msg' => '获取成功', 'data' => $data]);
        } catch (\Throwable $e) {
            \think\Log::error('Pricepool/prizes 异常: ' . $e->getMessage());
            return json(['code' => 0, 'msg' => '获取失败', 'data' => null]);
        }
    }
}