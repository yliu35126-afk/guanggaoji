<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\library\UnifiedResponse;
use think\Db;
use think\Log;

/**
 * 调试辅助接口
 */
class Debug extends Api
{
    protected $noNeedLogin = '*';
    protected $noNeedRight = '*';

    /**
     * 根据外部订单号查询分润记录
     * GET /api/debug/profits?order_id=ORDER_...
     */
    public function profits()
    {
        $orderId = $this->request->param('order_id');
        if (!$orderId) {
            return UnifiedResponse::error();
        }

        try {
            // 查找订单，获取内部订单ID
            $order = Db::name('order')->where('order_id', $orderId)->find();
            if (!$order) {
                return UnifiedResponse::error();
            }

            // 查询分润记录（fa_profit_record），并关联分润用户信息
            $records = Db::name('profit_record')
                ->alias('pr')
                ->join('admin a', 'pr.profit_user_id = a.id', 'LEFT')
                ->field('pr.*, a.username, a.nickname')
                ->where('pr.order_id', intval($order['id']))
                ->order('pr.id ASC')
                ->select();

            return UnifiedResponse::success('获取成功', [
                'order_id' => $orderId,
                'internal_order_id' => intval($order['id']),
                'device_id' => $order['device_id'] ?? '',
                'amount' => floatval($order['order_amount']),
                'count' => is_array($records) ? count($records) : 0,
                'records' => $records,
            ]);
        } catch (\think\exception\HttpResponseException $e) {
            // 让框架正常返回响应
            throw $e;
        } catch (\Exception $e) {
            Log::error('调试接口(profits)异常: ' . $e->getMessage());
            Log::error('调试接口(profits)堆栈: ' . $e->getTraceAsString());
            return UnifiedResponse::error('服务器异常: ' . (($e->getMessage() ?? '') !== '' ? $e->getMessage() : get_class($e)));
        }
    }

    /**
     * 获取最近订单列表（调试用）
     * GET /api/debug/orders?limit=10
     */
    public function orders()
    {
        $limit = intval($this->request->param('limit', 10));
        if ($limit <= 0 || $limit > 50) {
            $limit = 10;
        }

        try {
            $orders = Db::query('SELECT * FROM fa_order ORDER BY id DESC LIMIT ' . intval($limit));

            return UnifiedResponse::success('获取成功', [
                'count' => is_array($orders) ? count($orders) : 0,
                'orders' => $orders ?: []
            ]);
        } catch (\Exception $e) {
            Log::error('调试接口(orders)异常: ' . $e->getMessage());
            return UnifiedResponse::error('查询失败: ' . $e->getMessage());
        }
    }

    /**
     * 调试：直接创建测试订单（免鉴权，仅用于本地验证）
     * POST /api/debug/createorder
     * 参数：device_id, amount, config_id(可选), openid(可选)
     */
    public function createorder()
    {
        $deviceId = $this->request->post('device_id');
        $amount = $this->request->post('amount');
        $configId = $this->request->post('config_id');
        $openid = $this->request->post('openid');
        $body = $this->request->post('body', '调试订单');

        if (empty($deviceId) || empty($amount)) {
            return UnifiedResponse::error();
        }

        // 校验设备存在
        $device = Db::name('device')->where('device_id', $deviceId)->find();
        if (!$device) {
            return UnifiedResponse::error();
        }

        // 生成订单号与核销码（与线上逻辑字段对齐）
        $orderId = 'ORDER_' . date('YmdHis') . '_' . mt_rand(100000, 999999);
        $verificationCode = strval(mt_rand(100000, 999999));

        // 组装订单数据（最小必要字段集）
        $now = time();
        $orderData = [
            'order_id' => $orderId,
            'device_id' => $deviceId,
            'pay_user' => 'debug_user',
            'openid' => $openid ?: '',
            'order_amount' => floatval($amount),
            'balance' => 0,
            'order_status' => 0,
            'pay_status' => 'pending',
            'verification_code' => $verificationCode,
            'prize_id' => 0,
            'prize_name' => $body,
            'config_id' => intval($configId) ?: 0,
            'shiti_shangjia_id' => intval($device['shiti_shangjia_id'] ?? 0),
            'createtime' => $now,
            'updatetime' => $now,
        ];

        // 为空字符串可能导致验证失败，移除空字段
        if (empty($openid)) {
            unset($orderData['openid']);
        }
        if (empty($configId)) {
            unset($orderData['config_id']);
        }

        try {
            // 尝试使用原生SQL插入以绕过ORM字段校验
            $columns = [];
            $placeholders = [];
            $values = [];
            foreach ($orderData as $col => $val) {
                $columns[] = $col;
                $placeholders[] = '?';
                $values[] = $val;
            }

            $sql = 'INSERT INTO fa_order (' . implode(',', $columns) . ') VALUES (' . implode(',', $placeholders) . ')';
            Db::execute($sql, $values);

            // 通过order_id回查自增ID
            $internalId = Db::name('order')->where('order_id', $orderId)->value('id');

            return UnifiedResponse::success('创建成功', [
                'order_id' => $orderId,
                'internal_id' => $internalId,
                'device_id' => $deviceId,
                'amount' => floatval($amount),
                'pay_status' => 'pending',
                'verification_code' => $verificationCode
            ]);
        } catch (\think\exception\HttpResponseException $e) {
            // 让框架正常返回响应
            throw $e;
        } catch (\Exception $e) {
            Log::error('调试创建订单失败: ' . $e->getMessage());
            Log::error('调试创建订单异常堆栈: ' . $e->getTraceAsString());
            // 返回更详细的错误信息，便于调试
            return UnifiedResponse::error(
                '创建失败: ' . (($e->getMessage() ?? '') !== '' ? $e->getMessage() : get_class($e)),
                [
                    'error_class' => get_class($e),
                    'sql' => isset($sql) ? $sql : null,
                    'values' => isset($values) ? $values : null,
                ]
            );
        }
    }

    /**
     * 调试：查看fa_order表字段
     * GET /api/debug/ordercolumns
     */
    public function ordercolumns()
    {
        try {
            $columns = Db::query('SHOW COLUMNS FROM fa_order');
            return UnifiedResponse::success('获取成功', [
                'columns' => $columns
            ]);
        } catch (\Exception $e) {
            Log::error('获取表字段失败: ' . $e->getMessage());
            return UnifiedResponse::error('获取失败: ' . $e->getMessage());
        }
    }

    /**
     * 调试：切换设备调试状态
     * GET /api/debug/setdevice?device_id=...&is_debug=0|1
     */
    public function setdevice()
    {
        $deviceId = $this->request->param('device_id');
        $isDebug = intval($this->request->param('is_debug', 0));

        if (empty($deviceId)) {
            return UnifiedResponse::error();
        }

        try {
            $device = Db::name('device')->where('device_id', $deviceId)->find();
            if (!$device) {
                return UnifiedResponse::error();
            }

            Db::name('device')->where('device_id', $deviceId)->update([
                'is_debug' => $isDebug,
                'updatetime' => time(),
            ]);

            return UnifiedResponse::success('更新成功', [
                'device_id' => $deviceId,
                'is_debug' => $isDebug,
            ]);
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('调试接口(setdevice)异常: ' . $e->getMessage());
            return UnifiedResponse::error('更新失败: ' . $e->getMessage());
        }
    }

    /**
     * 调试：为设备绑定指定抽奖金额的分润配置
     * GET /api/debug/bindconfig?device_id=...&lottery_amount=99.9
     */
    public function bindconfig()
    {
        $deviceId = $this->request->param('device_id');
        $lotteryAmount = floatval($this->request->param('lottery_amount'));

        if (empty($deviceId) || $lotteryAmount <= 0) {
            return UnifiedResponse::error();
        }

        try {
            $device = Db::name('device')->where('device_id', $deviceId)->find();
            if (!$device) {
                return UnifiedResponse::error();
            }

            $config = Db::name('profit_config')
                ->where('lottery_amount', $lotteryAmount)
                ->where('status', 1)
                ->find();
            if (!$config) {
                return UnifiedResponse::error();
            }

            $ids = [];
            if (!empty($device['profit_config_ids'])) {
                $decoded = json_decode($device['profit_config_ids'], true);
                if (is_array($decoded)) {
                    $ids = $decoded;
                }
            }

            if (!in_array(intval($config['id']), $ids)) {
                $ids[] = intval($config['id']);
            }

            Db::name('device')->where('device_id', $deviceId)->update([
                'profit_config_ids' => json_encode($ids, JSON_UNESCAPED_UNICODE),
                'updatetime' => time(),
            ]);

            return UnifiedResponse::success('绑定成功', [
                'device_id' => $deviceId,
                'config_id' => intval($config['id']),
                'config_name' => $config['config_name'] ?? '',
                'lottery_amount' => floatval($config['lottery_amount']),
                'profit_config_ids' => $ids,
            ]);
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('调试接口(bindconfig)异常: ' . $e->getMessage());
            return UnifiedResponse::error('绑定失败: ' . $e->getMessage());
        }
    }

    /**
     * 调试：为设备绑定角色管理员ID
     * GET /api/debug/bindroles?device_id=...&sheng_daili_id=...&shi_daili_id=...&quxian_daili_id=...&shebei_goumaizhe_id=...&shebei_pushezhe_id=...&shiti_shangjia_id=...&jiangpin_gongyingshang_ids=1,2
     */
    public function bindroles()
    {
        $deviceId = $this->request->param('device_id');
        if (empty($deviceId)) {
            return UnifiedResponse::error();
        }

        try {
            $device = Db::name('device')->where('device_id', $deviceId)->find();
            if (!$device) {
                return UnifiedResponse::error();
            }

            // 允许更新的角色字段
            $fields = [
                'sheng_daili_id',
                'shi_daili_id',
                'quxian_daili_id',
                'shebei_goumaizhe_id',
                'shebei_pushezhe_id',
                'shiti_shangjia_id',
                'jiangpin_gongyingshang_ids',
            ];

            $update = [];
            foreach ($fields as $field) {
                $val = $this->request->param($field);
                if ($val !== null && $val !== '') {
                    // 供应商可传多个ID，存JSON数组以便后续解析
                    if ($field === 'jiangpin_gongyingshang_ids') {
                        $ids = is_string($val) ? array_filter(explode(',', $val)) : (array)$val;
                        $update[$field] = json_encode($ids, JSON_UNESCAPED_UNICODE);
                    } else {
                        $update[$field] = intval($val);
                    }
                }
            }

            if (empty($update)) {
                return UnifiedResponse::error();
            }

            $update['updatetime'] = time();
            Db::name('device')->where('device_id', $deviceId)->update($update);

            return UnifiedResponse::success('绑定角色成功', [
                'device_id' => $deviceId,
                'updated_fields' => $update
            ]);
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('调试接口(bindroles)异常: ' . $e->getMessage());
            return UnifiedResponse::error('绑定失败: ' . $e->getMessage());
        }
    }

    /**
     * 调试：将订单置为已支付并立即触发分润
     * POST /api/debug/markpaidandprofit
     * 参数：order_id
     */
    public function markpaidandprofit()
    {
        $orderId = $this->request->post('order_id');
        if (empty($orderId)) {
            return UnifiedResponse::error();
        }

        try {
            $order = Db::name('order')->where('order_id', $orderId)->find();
            if (!$order) {
                return UnifiedResponse::error();
            }

            // 将订单置为已支付
            Db::name('order')->where('id', intval($order['id']))->update([
                'pay_status' => 'paid',
                'updatetime' => time(),
            ]);

            // 获取抽奖用户ID（如果存在）
            $lotteryUserId = 0;
            if (!empty($order['openid'])) {
                $user = Db::name('user')->where('openid', $order['openid'])->find();
                if ($user) {
                    $lotteryUserId = intval($user['id']);
                }
            }

            // 触发分润计算
            $profitService = new \app\admin\service\ProfitService();
            $result = $profitService->calculateProfit(
                intval($order['id']),
                $order['device_id'],
                $lotteryUserId,
                floatval($order['order_amount']),
                null,
                isset($order['config_id']) ? intval($order['config_id']) : null
            );

            if (!isset($result['success']) || !$result['success']) {
                return UnifiedResponse::error('分润计算失败: ' . ($result['message'] ?? '未知错误'));
                return;
            }

            return UnifiedResponse::success('处理成功', [
                'order_id' => $orderId,
                'internal_order_id' => intval($order['id']),
                'device_id' => $order['device_id'],
                'amount' => floatval($order['order_amount']),
                'profit_result' => $result,
            ]);
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('调试接口(markpaidandprofit)异常: ' . $e->getMessage());
            return UnifiedResponse::error('处理失败: ' . $e->getMessage());
        }
    }

    /**
     * 调试：诊断设备分润前置条件（配置与角色键）
     * GET /api/debug/diagnoseprofit?device_id=...&amount=99.9
     */
    public function diagnoseprofit()
    {
        $deviceId = $this->request->param('device_id');
        $amount = floatval($this->request->param('amount'));
        if (empty($deviceId) || $amount <= 0) {
            return UnifiedResponse::error();
        }

        try {
            $device = Db::name('device')->where('device_id', $deviceId)->find();
            if (!$device) {
                return UnifiedResponse::error();
            }

            $profitConfigIds = [];
            if (!empty($device['profit_config_ids'])) {
                $decoded = json_decode($device['profit_config_ids'], true);
                if (is_array($decoded)) {
                    $profitConfigIds = $decoded;
                }
            }

            $config = null;
            if (!empty($profitConfigIds)) {
                $config = Db::name('profit_config')
                    ->where('id', 'in', $profitConfigIds)
                    ->where('lottery_amount', $amount)
                    ->where('status', 1)
                    ->find();
            }

            $configRoles = [];
            if ($config && !empty($config['config_data'])) {
                $configData = json_decode($config['config_data'], true);
                if (isset($configData['version']) && $configData['version'] === '2.0' && isset($configData['roles'])) {
                    foreach ($configData['roles'] as $roleKey => $role) {
                        $configRoles[$roleKey] = $role['role_name'] ?? $roleKey;
                    }
                } else {
                    foreach ($configData as $key => $item) {
                        if ($key !== 'prizes' && isset($item['role_name'])) {
                            $configRoles[$key] = $item['role_name'];
                        }
                    }
                }
            }

            // 使用 AgentRegionService 获取设备可用角色键
            $agentRegionService = new \app\admin\service\AgentRegionService();
            $rolesByDevice = $agentRegionService->getAllRolesByDevice($deviceId);

            return UnifiedResponse::success('诊断成功', [
                'device_id' => $deviceId,
                'amount' => $amount,
                'is_debug' => intval($device['is_debug'] ?? 0),
                'profit_config_ids' => $profitConfigIds,
                'matched_config_id' => $config['id'] ?? null,
                'matched_config_name' => $config['config_name'] ?? null,
                'config_role_keys' => array_keys($configRoles),
                'config_role_names' => $configRoles,
                'device_role_keys' => array_keys($rolesByDevice),
                'device_roles' => $rolesByDevice,
            ]);
        } catch (\think\exception\HttpResponseException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('调试接口(diagnoseprofit)异常: ' . $e->getMessage());
            return UnifiedResponse::error('诊断失败: ' . $e->getMessage());
        }
    }
}