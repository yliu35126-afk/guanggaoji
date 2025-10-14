<?php

namespace app\api\controller;

use app\common\controller\Api;

/**
 * 抽奖记录接口
 */
class Lottery extends Api
{

    // 无需登录的接口
    protected $noNeedLogin = ['records', 'stats', 'recent', 'scan'];
    // 无需鉴权的接口
    protected $noNeedRight = ['records', 'stats', 'recent', 'scan'];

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
