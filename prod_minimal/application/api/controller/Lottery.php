<?php

namespace app\api\controller;

use app\common\controller\Api;

/**
 * 抽奖记录接口
 */
class Lottery extends Api
{

    // 无需登录的接口
    protected $noNeedLogin = ['records', 'stats', 'recent', 'scan', 'callback'];
    // 无需鉴权的接口
    protected $noNeedRight = ['records', 'stats', 'recent', 'scan', 'callback'];

    /**
     * 获取抽奖记录列表
     */
    public function records()
    {
        $page = $this->request->param('page', 1, 'intval');
        $limit = $this->request->param('limit', 10, 'intval');
        $device_id = $this->request->param('device_id', '');
        $is_claimed = $this->request->param('is_claimed', null);

        try {
            $where = [];
            if ($device_id) {
                $where['device_id'] = $device_id;
            }
            if ($is_claimed !== null) {
                $where['is_claimed'] = $is_claimed;
            }

            $count = \think\Db::name('lottery_record')->where($where)->count();
            $offset = ($page - 1) * $limit;
            $list = \think\Db::name('lottery_record')
                ->where($where)
                ->order('createtime', 'desc')
                ->limit($offset, $limit)
                ->select();
            
            foreach ($list as &$item) {
                $item['lottery_type_text'] = $this->getLotteryTypeText($item['lottery_type']);
                $item['is_claimed_text'] = $item['is_claimed'] == 1 ? '已领取' : '未领取';
                $item['createtime_text'] = date('Y-m-d H:i:s', $item['createtime']);
                $item['claim_time_text'] = $item['claim_time'] ? date('Y-m-d H:i:s', $item['claim_time']) : '';
            }
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'total' => $count,
                    'list' => $list,
                    'page' => $page,
                    'limit' => $limit
                ]
            ]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 设备启动确认后开奖入口（防止提前开奖）
     * POST /api/lottery/deviceConfirm
     */
    public function deviceConfirm()
    {
        try {
            $deviceId = $this->request->post('device_id');
            $userId = $this->request->post('user_id');
            $configId = $this->request->post('config_id');

            if (!$deviceId || !$userId) {
                return json(['code' => 0, 'msg' => '参数缺失', 'data' => null]);
            }

            // 此处仅记录设备确认，真正开奖由设备侧结果回传或其它业务服务触发
            // 若后续需要服务端开奖，可在此调用对应服务方法
            try {
                \app\common\service\BusinessMonitorService::recordEvent(
                    \app\common\service\BusinessMonitorService::MONITOR_ORDER_STATUS_ABNORMAL,
                    \app\common\service\BusinessMonitorService::LEVEL_INFO,
                    '设备启动确认',
                    '设备 ' . $deviceId . ' 已确认启动，用户 ' . $userId,
                    0,
                    $deviceId
                );
            } catch (\Throwable $e) {
                // 记录失败不影响主流程
            }

            return json(['code' => 1, 'msg' => '抽奖启动中，请等待设备结果', 'data' => [
                'device_id' => $deviceId,
                'user_id' => $userId,
                'config_id' => $configId
            ]]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '设备确认处理异常: ' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 抽奖结果统一回调（WS改为调用该接口，不直接写库）
     * POST /api.php/lottery/callback
     * 入参（JSON或x-www-form-urlencoded）：
     * - device_id, order_id, user_id, lottery_record_id
     * - prize_id, prize_name, amount, result
     * 幂等依据：order_id + lottery_record_id（若表结构不支持则基于订单现有奖品信息兜底）
     */
    public function callback()
    {
        // 允许未登录访问（前面已加入 noNeedLogin/noNeedRight）
        try {
            $raw = $this->request->getContent();
            $ct = strtolower($this->request->header('content-type') ?? '');
            $isJson = (strpos($ct, 'application/json') !== false) || (is_string($raw) && strlen($raw) > 0 && ($raw[0] === '{' || $raw[0] === '['));
            $input = $isJson ? json_decode($raw, true) : $this->request->post();
            if (!is_array($input)) { $input = $this->request->post(); }
            $orderNo = trim($input['order_id'] ?? '');
            if ($orderNo === '') {
                return json(['code' => 0, 'msg' => '缺少参数：order_id', 'data' => null]);
            }

            $deviceId = trim($input['device_id'] ?? '');
            $userId = intval($input['user_id'] ?? 0);
            $lotteryRecordId = trim($input['lottery_record_id'] ?? '');
            $prizeId = intval($input['prize_id'] ?? 0);
            $prizeName = trim($input['prize_name'] ?? '');
            $amount = floatval($input['amount'] ?? 0);
            $result = strtolower(trim($input['result'] ?? 'winner'));

            // 查询订单主键ID
            $order = \think\Db::name('order')->where('order_id', $orderNo)->find();
            if (!$order) {
                return json(['code' => 0, 'msg' => '订单不存在', 'data' => null]);
            }

            $orderId = intval($order['id']);

            // 幂等判断：
            // - 若为中奖(prize_id>0)且与现有一致，直接返回成功；
            // - 若为未中奖(prize_id<=0 或 result表示未中奖)，不做幂等短路，后续将清空兜底奖品并更新状态。
            $existingPrizeId = intval($order['prize_id'] ?? 0);
            $existingPrizeName = trim($order['prize_name'] ?? '');
            $isNoPrizeResult = ($prizeId <= 0) || in_array($result, ['no_prize', 'error', 'lose', 'notwin']);
            if (!$isNoPrizeResult && ($existingPrizeId > 0 || $existingPrizeName !== '') && ($prizeId == $existingPrizeId)) {
                return json(['code' => 1, 'msg' => '已处理（幂等返回）', 'data' => [
                    'order_internal_id' => (string)$orderId,
                    'order_id' => $orderNo,
                    'prize_id' => $existingPrizeId,
                    'prize_name' => $existingPrizeName,
                    'order_status' => intval($order['order_status'] ?? 1)
                ]]);
            }

            // 若 prize 属设备绑定配置但订单的 config_id 不一致，则动态修正
            try {
                if ($prizeId > 0 && $deviceId !== '') {
                    $prizeRow = \think\Db::name('prize')->where('id', $prizeId)->field('id, profit_config_id')->find();
                    $deviceRow = \think\Db::name('device')->where('device_id', $deviceId)->field('device_id, profit_config_ids')->find();
                    $orderCfgId = intval($order['config_id'] ?? 0);
                    $newCfgId = 0;
                    if ($prizeRow) {
                        $prizeCfgId = intval($prizeRow['profit_config_id'] ?? 0);
                        if ($deviceRow && !empty($deviceRow['profit_config_ids'])) {
                            $bindings = json_decode($deviceRow['profit_config_ids'], true);
                            $bindingsInt = is_array($bindings) ? array_map('intval', $bindings) : [];
                            if ($prizeCfgId > 0 && in_array($prizeCfgId, $bindingsInt)) {
                                $newCfgId = $prizeCfgId;
                            } else if ($orderCfgId > 0 && in_array($orderCfgId, $bindingsInt)) {
                                $newCfgId = $orderCfgId;
                            } else if (!empty($bindingsInt)) {
                                // 兜底为设备绑定的最小ID，避免前后端不一致
                                sort($bindingsInt);
                                $newCfgId = intval($bindingsInt[0]);
                            }
                        } else if ($prizeCfgId > 0) {
                            // 设备未绑定时，以奖品所属配置兜底
                            $newCfgId = $prizeCfgId;
                        }
                    }
                    if ($newCfgId > 0 && $newCfgId !== $orderCfgId) {
                        \think\Db::name('order')->where('id', $orderId)->update(['config_id' => $newCfgId, 'updatetime' => time()]);
                        \think\Log::info('[Lottery.callback] 修正订单config_id: order=' . $orderNo . ', from=' . $orderCfgId . ' to=' . $newCfgId . ', device=' . $deviceId . ', prize=' . $prizeId);
                    }
                }
            } catch (\Throwable $e) {
                \think\Log::warning('[Lottery.callback] 修正订单config_id失败: ' . $e->getMessage());
            }

            // 写入抽奖记录表（尽力而为，动态过滤不存在字段）
            try {
                $fields = \think\Db::name('lottery_record')->getTableFields();
                $recordData = [
                    'device_id' => $deviceId,
                    'order_id' => $orderNo,
                    'user_id' => $userId,
                    'lottery_record_id' => $lotteryRecordId,
                    'lottery_type' => 'device',
                    'is_claimed' => 0,
                    'result' => $result,
                    'amount' => $amount,
                    'createtime' => time()
                ];
                $recordData = array_intersect_key($recordData, array_flip($fields));
                if (!empty($recordData)) {
                    // 幂等：若存在唯一键则优先更新，否则插入
                    if (in_array('lottery_record_id', $fields) && $lotteryRecordId !== '') {
                        $exists = \think\Db::name('lottery_record')->where('lottery_record_id', $lotteryRecordId)->find();
                        if ($exists) {
                            \think\Db::name('lottery_record')->where('id', $exists['id'])->update(array_merge($recordData, ['updatetime' => time()]));
                        } else {
                            \think\Db::name('lottery_record')->insert($recordData);
                        }
                    } else {
                        \think\Db::name('lottery_record')->insert($recordData);
                    }
                }
            } catch (\Throwable $e) {
                // 记录失败不影响主流程
                \think\Log::error('写入抽奖记录失败: ' . $e->getMessage());
            }

            // 统一更新订单状态（集中写库与审计），未中奖需显式清空奖品
            try {
                $service = new \app\common\service\OrderStatusService();
                if ($isNoPrizeResult) {
                    $update = $service::handleLotteryNoWin($orderId);
                } else {
                    $update = $service::handleLotteryComplete($orderId, $prizeId, $prizeName);
                }
                if (!$update['success']) {
                    return json(['code' => 0, 'msg' => '状态更新失败: ' . $update['message'], 'data' => null]);
                }
            } catch (\Throwable $e) {
                return json(['code' => 0, 'msg' => '状态更新异常: ' . $e->getMessage(), 'data' => null]);
            }

            // 触发后续分润/消息推送（尽力而为）
            try {
                // 示例：记录业务监控指标（抽奖成功率/设备在线率可在定时任务中统计）
                \app\common\service\BusinessMonitorService::recordEvent(
                    \app\common\service\BusinessMonitorService::MONITOR_ORDER_STATUS_ABNORMAL,
                    \app\common\service\BusinessMonitorService::LEVEL_INFO,
                    '抽奖结果回调',
                    '订单' . $orderNo . ' 抽奖结果已入库',
                    $orderId,
                    $deviceId
                );
            } catch (\Throwable $e) {
                // 忽略后续处理异常
            }

            // =============================================
            // ✅ 记录回调处理成功（移除重复推送逻辑）
            // =============================================
            // 注意：WebSocket服务器已经在处理设备结果时推送了lottery_result事件
            // 这里不再重复推送，避免用户收到重复的抽奖结果
            \think\Log::info("🎯 抽奖回调处理完成", [
                'device_id' => $deviceId, 
                'order_id' => $orderNo,
                'prize_id' => $isNoPrizeResult ? 0 : $prizeId,
                'result' => $result
            ]);

            return json([
                'code' => 1,
                'msg' => '回调处理成功',
                'data' => [
                    'order_internal_id' => (string)$orderId,
                    'order_id' => $orderNo,
                    'prize_id' => $isNoPrizeResult ? 0 : $prizeId,
                    'prize_name' => $isNoPrizeResult ? '' : $prizeName,
                    'order_status' => $service::getActualOrderStatus(\think\Db::name('order')->where('id', $orderId)->find())
                ]
            ]);
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '回调处理异常: ' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 获取最近中奖记录
     */
    public function recent()
    {
        $limit = $this->request->param('limit', 10, 'intval');

        try {
            $list = \think\Db::name('lottery_record')
                ->order('createtime', 'desc')
                ->limit($limit)
                ->select();
            
            foreach ($list as &$item) {
                $item['lottery_type_text'] = $this->getLotteryTypeText($item['lottery_type']);
                $item['is_claimed_text'] = $item['is_claimed'] == 1 ? '已领取' : '未领取';
                $item['createtime_text'] = date('Y-m-d H:i:s', $item['createtime']);
                // 隐藏手机号中间4位
                $item['user_phone_masked'] = substr($item['user_phone'], 0, 3) . '****' . substr($item['user_phone'], -4);
            }
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => $list
            ]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 获取抽奖统计
     */
    public function stats()
    {
        try {
            $total = \think\Db::name('lottery_record')->count();
            $claimed = \think\Db::name('lottery_record')->where('is_claimed', 1)->count();
            $unclaimed = \think\Db::name('lottery_record')->where('is_claimed', 0)->count();
            
            // 按抽奖类型统计
            $typeStats = \think\Db::name('lottery_record')
                ->field('lottery_type, COUNT(*) as count')
                ->group('lottery_type')
                ->select();
            
            $typeData = [];
            foreach ($typeStats as $item) {
                $typeData[] = [
                    'type' => $item['lottery_type'],
                    'type_text' => $this->getLotteryTypeText($item['lottery_type']),
                    'count' => $item['count']
                ];
            }

            // 今日抽奖统计
            $todayStart = strtotime('today');
            $todayEnd = strtotime('tomorrow') - 1;
            $todayCount = \think\Db::name('lottery_record')
                ->where('createtime', 'between', [$todayStart, $todayEnd])
                ->count();

            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'total' => $total,
                    'claimed' => $claimed,
                    'unclaimed' => $unclaimed,
                    'today_count' => $todayCount,
                    'type_stats' => $typeData
                ]
            ]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 获取抽奖类型文本
     */
    private function getLotteryTypeText($type)
    {
        $types = [
            1 => '投币抽奖',
            2 => '扫码抽奖', 
            3 => '免费抽奖'
        ];
        return $types[$type] ?? '未知类型';
    }

    /**
     * 小程序扫码核销：解析核销码并返回订单信息
     * POST /api/lottery/scan
     */
    public function scan()
    {
        // 需要登录
        if (!$this->auth->isLogin()) {
            return json(['code' => 401, 'msg' => '请先登录', 'data' => null]);
        }

        $code = $this->request->post('code', '');
        if ($code === '') {
            return json(['code' => 0, 'msg' => '核销码不能为空', 'data' => null]);
        }

        try {
            // 兼容不同二维码内容格式：
            // 1) 直接是核销码
            // 2) verification=XXXXXX
            // 3) URL 带 query，如 ?verification=XXXX 或 ?scene=verification=XXXX
            $verificationCode = $this->extractVerificationCode($code);
            if ($verificationCode === '') {
                return json(['code' => 0, 'msg' => '未识别到有效核销码', 'data' => null]);
            }

            $order = \think\Db::name('order')
                ->where('verification_code', $verificationCode)
                ->find();

            if (!$order) {
                return json(['code' => 0, 'msg' => '核销码无效或不存在', 'data' => null]);
            }

            // 状态判断
            $status = 'ready';
            $tips = '';
            $canVerify = true;

            if (intval($order['verification_status']) === 1) {
                $status = 'already_verified';
                $tips = '该订单已核销，无法重复核销';
                $canVerify = false;
            } elseif (($order['pay_status'] ?? '') !== 'paid') {
                $status = 'not_paid';
                $tips = '订单未支付，无法核销';
                $canVerify = false;
            } elseif (intval($order['prize_id'] ?? 0) <= 0) {
                $status = 'no_prize';
                $tips = '该订单未中奖或暂无可核销奖品';
                $canVerify = false;
            }

            $data = [
                'order_id' => $order['order_id'] ?? '',
                'internal_id' => intval($order['id'] ?? 0),
                'device_id' => $order['device_id'] ?? '',
                'verification_code' => $order['verification_code'] ?? $verificationCode,
                'pay_status' => $order['pay_status'] ?? '',
                'verification_status' => intval($order['verification_status'] ?? 0),
                'prize_id' => intval($order['prize_id'] ?? 0),
                'prize_name' => $order['prize_name'] ?? '',
                'status' => $status,
                'can_verify' => $canVerify,
                'tips' => $tips,
            ];

            return json(['code' => 1, 'msg' => '扫码成功', 'data' => $data]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '处理失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 从扫码内容中提取核销码
     */
    private function extractVerificationCode($raw)
    {
        if (!is_string($raw)) {
            return '';
        }
        $text = trim($raw);
        if ($text === '') {
            return '';
        }

        // 尝试解析 URL
        $decoded = urldecode($text);
        try {
            if (stripos($decoded, 'http://') === 0 || stripos($decoded, 'https://') === 0 || strpos($decoded, '?') !== false) {
                $parts = parse_url($decoded);
                $query = isset($parts['query']) ? $parts['query'] : (strpos($decoded, '?') !== false ? substr($decoded, strpos($decoded, '?') + 1) : '');
                $params = [];
                parse_str($query, $params);
                if (!empty($params['verification'])) {
                    return strtoupper(trim($params['verification']));
                }
                if (!empty($params['code'])) {
                    return strtoupper(trim($params['code']));
                }
                if (!empty($params['v'])) {
                    return strtoupper(trim($params['v']));
                }
                if (!empty($params['scene'])) {
                    $scene = urldecode($params['scene']);
                    $sceneParams = [];
                    parse_str($scene, $sceneParams);
                    if (!empty($sceneParams['verification'])) {
                        return strtoupper(trim($sceneParams['verification']));
                    }
                    if (!empty($sceneParams['code'])) {
                        return strtoupper(trim($sceneParams['code']));
                    }
                    if (!empty($sceneParams['v'])) {
                        return strtoupper(trim($sceneParams['v']));
                    }
                }
            }

            // k=v 形式
            if (strpos($decoded, '=') !== false) {
                $tmp = [];
                parse_str($decoded, $tmp);
                if (!empty($tmp['verification'])) {
                    return strtoupper(trim($tmp['verification']));
                }
                if (!empty($tmp['code'])) {
                    return strtoupper(trim($tmp['code']));
                }
                if (!empty($tmp['v'])) {
                    return strtoupper(trim($tmp['v']));
                }
            }

            // 默认返回原始内容（可能就是核销码）
            return strtoupper($decoded);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /**
     * 扫码结果查询：通过订单ID返回核销与奖品信息
     * GET /api/lottery/result?order_id=xxx
     */
    public function getResult()
    {
        if (!$this->auth->isLogin()) {
            return json(['code' => 401, 'msg' => '请先登录', 'data' => null]);
        }

        $orderId = $this->request->get('order_id', '');
        if ($orderId === '') {
            return json(['code' => 0, 'msg' => '缺少参数：order_id', 'data' => null]);
        }

        try {
            $order = \think\Db::name('order')->where('order_id', $orderId)->find();
            if (!$order) {
                return json(['code' => 0, 'msg' => '订单不存在', 'data' => null]);
            }

            $status = 'ready';
            $tips = '';
            $canVerify = true;

            if (intval($order['verification_status']) === 1) {
                $status = 'already_verified';
                $tips = '该订单已核销';
                $canVerify = false;
            } elseif (($order['pay_status'] ?? '') !== 'paid') {
                $status = 'not_paid';
                $tips = '订单未支付';
                $canVerify = false;
            } elseif (intval($order['prize_id'] ?? 0) <= 0) {
                $status = 'no_prize';
                $tips = '未中奖或暂无奖品';
                $canVerify = false;
            }

            $data = [
                'order_id' => $order['order_id'] ?? '',
                'internal_id' => intval($order['id'] ?? 0),
                'device_id' => $order['device_id'] ?? '',
                'verification_code' => $order['verification_code'] ?? '',
                'pay_status' => $order['pay_status'] ?? '',
                'verification_status' => intval($order['verification_status'] ?? 0),
                'prize_id' => intval($order['prize_id'] ?? 0),
                'prize_name' => $order['prize_name'] ?? '',
                'status' => $status,
                'can_verify' => $canVerify,
                'tips' => $tips,
            ];

            return json(['code' => 1, 'msg' => '获取成功', 'data' => $data]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '处理失败：' . $e->getMessage(), 'data' => null]);
        }
    }
}
