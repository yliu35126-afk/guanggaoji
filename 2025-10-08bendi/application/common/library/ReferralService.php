<?php

namespace app\common\library;

use think\Db;
use think\Exception;
use app\common\library\ReferralPermissionService;


/**
 * 推荐关系管理服务
 * Class ReferralService
 * @package app\common\library
 */
class ReferralService
{
    /**
     * 生成推荐码
     * @param int $length 推荐码长度，默认8位
     * @return string
     */
    public static function generateReferralCode($length = 8)
    {
        $characters = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789';
        $code = '';
        for ($i = 0; $i < $length; $i++) {
            $code .= $characters[rand(0, strlen($characters) - 1)];
        }
        
        // 检查推荐码是否已存在
        $exists = Db::name('admin')->where('referral_code', $code)->find();
        if ($exists) {
            return self::generateReferralCode($length); // 递归生成新的推荐码
        }
        
        return $code;
    }

    /**
     * 建立推荐关系
     * @param int $referrerId 推荐人ID
     * @param int $refereeId 被推荐人ID
     * @param string $referralCode 推荐码
     * @param string $deviceId 设备ID（可选）
     * @return bool
     * @throws Exception
     */
    public static function createReferralRelation($referrerId, $refereeId, $referralCode, $deviceId = '')
    {
        // 检查是否已存在推荐关系
        $existingRelation = Db::name('referral_relation')
            ->where('referee_id', $refereeId)
            ->find();

        if ($existingRelation) {
            throw new Exception('该用户已有推荐关系');
        }

        // 不能推荐自己
        if ($referrerId == $refereeId) {
            throw new Exception('不能推荐自己');
        }

        $data = [
            'referrer_id' => $referrerId,
            'referee_id' => $refereeId,
            'referral_code' => $referralCode,
            'device_id' => $deviceId,
            'status' => 1,
            'createtime' => time(),
            'updatetime' => time()
        ];

        return Db::name('referral_relation')->insert($data);
    }

    /**
     * 获取推荐关系
     * @param int $refereeId 被推荐人ID
     * @return array|false
     */
    public static function getReferralRelation($refereeId)
    {
        return Db::name('referral_relation')
            ->alias('rr')
            ->join('admin a', 'rr.referrer_id = a.id')
            ->where('rr.referee_id', $refereeId)
            ->where('rr.status', 1)
            ->field('rr.*, a.username as referrer_username, a.nickname as referrer_nickname')
            ->find();
    }

    /**
     * 获取推荐配置
     * @return array
     */
    public static function getReferralConfigActive()
    {
        $config = Db::name('referral_config')
            ->where('is_active', 1)
            ->order('id desc')
            ->find();

        if (!$config) {
            // 返回默认配置
            return [
                'reward_rate' => 10.00,
                'min_profit_amount' => 1.00,
                'max_reward_amount' => 0.00
            ];
        }

        return $config;
    }

    /**
     * 计算推荐奖励
     * @param float $profitAmount 被推荐人收益金额
     * @param array $config 推荐配置
     * @return float
     */
    public static function calculateReferralReward($profitAmount, $config = null)
    {
        if (!$config) {
            $config = self::getReferralConfig();
        }

        // 检查最小收益金额
        if ($profitAmount < $config['min_profit_amount']) {
            return 0;
        }

        // 计算推荐奖励
        $rewardAmount = $profitAmount * ($config['reward_rate'] / 100);

        // 检查最大奖励金额限制
        if ($config['max_reward_amount'] > 0 && $rewardAmount > $config['max_reward_amount']) {
            $rewardAmount = $config['max_reward_amount'];
        }

        return round($rewardAmount, 2);
    }

    /**
     * 记录推荐奖励
     * @param int $referrerId 推荐人ID
     * @param int $refereeId 被推荐人ID
     * @param string $deviceId 设备ID
     * @param int $orderId 订单ID
     * @param int $profitRecordId 分润记录ID
     * @param float $rewardAmount 奖励金额
     * @param float $rewardRate 奖励比例
     * @param float $refereeProfit 被推荐人收益
     * @param string $remark 备注
     * @return bool
     */
    public static function recordReferralReward($referrerId, $refereeId, $deviceId, $orderId, $profitRecordId, $rewardAmount, $rewardRate, $refereeProfit, $remark = '')
    {
        $data = [
            'referrer_id' => $referrerId,
            'referee_id' => $refereeId,
            'device_id' => $deviceId,
            'order_id' => $orderId,
            'profit_record_id' => $profitRecordId,
            'reward_amount' => $rewardAmount,
            'reward_rate' => $rewardRate,
            'referee_profit' => $refereeProfit,
            'status' => 1,
            'remark' => $remark,
            'createtime' => time(),
            'updatetime' => time()
        ];

        return Db::name('referral_reward')->insert($data);
    }

    /**
     * 处理推荐奖励（在分润时调用）
     * @param int $refereeId 被推荐人ID（设备购买者）
     * @param string $deviceId 设备ID
     * @param int $orderId 订单ID
     * @param int $profitRecordId 分润记录ID
     * @param float $profitAmount 被推荐人收益金额
     * @return bool
     */
    public static function processReferralReward($refereeId, $deviceId, $orderId, $profitRecordId, $profitAmount)
    {
        try {
            // 获取推荐关系
            $referralRelation = self::getReferralRelation($refereeId);
            if (!$referralRelation) {
                return true; // 没有推荐关系，正常返回
            }

            // 获取推荐配置
            $config = self::getReferralConfig();

            // 计算推荐奖励
            $rewardAmount = self::calculateReferralReward($profitAmount, $config);
            if ($rewardAmount <= 0) {
                return true; // 奖励金额为0，正常返回
            }

            // 开启事务
            Db::startTrans();

            // 记录推荐奖励
            $recordResult = self::recordReferralReward(
                $referralRelation['referrer_id'],
                $refereeId,
                $deviceId,
                $orderId,
                $profitRecordId,
                $rewardAmount,
                $config['reward_rate'],
                $profitAmount,
                '推荐奖励'
            );

            if (!$recordResult) {
                Db::rollback();
                return false;
            }

            // 更新推荐人余额
            $updateResult = Db::name('admin')
                ->where('id', $referralRelation['referrer_id'])
                ->setInc('balance', $rewardAmount);

            if (!$updateResult) {
                Db::rollback();
                return false;
            }

            Db::commit();
            return true;

        } catch (Exception $e) {
            Db::rollback();
            return false;
        }
    }

    /**
     * 获取推荐人的推荐列表
     * @param int $referrerId 推荐人ID
     * @param int $page 页码
     * @param int $limit 每页数量
     * @return array
     */
    public static function getReferralRelationsList($where, $sort, $order, $limit)
    {
        $list = Db::name('referral_relation')
            ->alias('rr')
            ->join('admin referrer', 'rr.referrer_id = referrer.id', 'LEFT')
            ->join('admin referee', 'rr.referee_id = referee.id', 'LEFT')
            ->field('rr.*, referrer.username as referrer_username, referrer.nickname as referrer_nickname, referee.username as referee_username, referee.nickname as referee_nickname')
            ->where($where)
            ->order($sort, $order)
            ->paginate($limit);
        return [
            'total' => $list->total(),
            'rows' => $list->items(),
        ];
    }

    /**
     * 获取推荐奖励列表
     * @param int $referrerId 推荐人ID
     * @param int $page 页码
     * @param int $limit 每页数量
     * @return array
     */
    public static function getReferralRewardsList($where, $sort, $order, $limit)
    {
        $list = Db::name('referral_reward')
            ->alias('rw')
            ->join('admin referrer', 'rw.referrer_id = referrer.id', 'LEFT')
            ->join('admin referee', 'rw.referee_id = referee.id', 'LEFT')
            ->join('device d', 'rw.device_id = d.device_id', 'LEFT')
            ->field('rw.*, referrer.username as referrer_username, referrer.nickname as referrer_nickname, referee.username as referee_username, referee.nickname as referee_nickname, d.name as device_name')
            ->where($where)
            ->order($sort, $order)
            ->paginate($limit);
        return [
            'total' => $list->total(),
            'rows' => $list->items(),
        ];
    }

    /**
     * 获取推荐奖励统计
     * @param int $referrerId 推荐人ID
     * @return array
     */
    public static function getReferralRewardStats($referrerId)
    {
        // 总推荐奖励
        $totalReward = Db::name('referral_reward')
            ->where('referrer_id', $referrerId)
            ->where('status', 1)
            ->sum('reward_amount');

        // 今日推荐奖励
        $todayStart = strtotime(date('Y-m-d'));
        $todayEnd = $todayStart + 86400;
        $todayReward = Db::name('referral_reward')
            ->where('referrer_id', $referrerId)
            ->where('status', 1)
            ->where('createtime', 'between', [$todayStart, $todayEnd])
            ->sum('reward_amount');

        // 本月推荐奖励
        $monthStart = strtotime(date('Y-m-01'));
        $monthReward = Db::name('referral_reward')
            ->where('referrer_id', $referrerId)
            ->where('status', 1)
            ->where('createtime', '>=', $monthStart)
            ->sum('reward_amount');

        // 推荐人数
        $refereeCount = Db::name('referral_relation')
            ->where('referrer_id', $referrerId)
            ->where('status', 1)
            ->count();

        return [
            'total_reward' => round($totalReward ?: 0, 2),
            'today_reward' => round($todayReward ?: 0, 2),
            'month_reward' => round($monthReward ?: 0, 2),
            'referee_count' => $refereeCount
        ];
    }

    /**
     * 获取推荐人的被推荐人列表
     * @param int $referrerId 推荐人ID
     * @param int $page 页码
     * @param int $limit 每页数量
     * @return array
     */
    public static function getRefereeList($referrerId, $page = 1, $limit = 10)
    {
        $offset = ($page - 1) * $limit;
        
        $list = Db::name('referral_relation')
            ->alias('rr')
            ->join('admin referee', 'rr.referee_id = referee.id', 'LEFT')
            ->where('rr.referrer_id', $referrerId)
            ->where('rr.status', 1)
            ->field('rr.*, referee.username as referee_username, referee.nickname as referee_nickname')
            ->order('rr.createtime desc')
            ->limit($offset, $limit)
            ->select();
            
        $total = Db::name('referral_relation')
            ->where('referrer_id', $referrerId)
            ->where('status', 1)
            ->count();
            
        return [
            'total' => $total,
            'rows' => $list,
            'page' => $page,
            'limit' => $limit
        ];
    }

    /**
     * 获取全局推荐统计
     * @return array
     */
    public static function getGlobalReferralStats()
    {
        // 总推荐奖励
        $totalReward = Db::name('referral_reward')
            ->where('status', 1)
            ->sum('reward_amount');

        // 今日推荐奖励
        $todayStart = strtotime(date('Y-m-d'));
        $todayEnd = $todayStart + 86400;
        $todayReward = Db::name('referral_reward')
            ->where('status', 1)
            ->where('createtime', 'between', [$todayStart, $todayEnd])
            ->sum('reward_amount');

        // 总推荐关系数
        $totalRelations = Db::name('referral_relation')
            ->where('status', 1)
            ->count();

        // 推荐人排行榜（前10名）
        $topReferrers = Db::name('referral_reward')
            ->alias('rw')
            ->join('admin a', 'rw.referrer_id = a.id', 'LEFT')
            ->where('rw.status', 1)
            ->field('rw.referrer_id, a.username, a.nickname, SUM(rw.reward_amount) as total_reward, COUNT(rw.id) as reward_count')
            ->group('rw.referrer_id')
            ->order('total_reward desc')
            ->limit(10)
            ->select();

        return [
            'total_reward' => round($totalReward ?: 0, 2),
            'today_reward' => round($todayReward ?: 0, 2),
            'total_relations' => $totalRelations,
            'top_referrers' => $topReferrers
        ];
    }

    /**
     * 获取推荐配置
     * @return array
     */
    public static function getReferralConfig()
    {
        $config = Db::name('referral_config')
            ->where('is_active', 1)
            ->order('id desc')
            ->find();

        if (!$config) {
            // 返回默认配置
            return [
                'reward_rate' => 10.00,
                'min_profit_amount' => 1.00,
                'max_reward_amount' => 0.00
            ];
        }

        return $config;
    }

    /**
     * 保存推荐配置
     * @param array $params
     * @return array
     */
    public static function saveReferralConfig($params)
    {
        try {
            \think\Log::info('推荐配置保存参数: ' . json_encode($params));
            if (empty($params['name'])) {
                return ['code' => 0, 'msg' => '配置名称不能为空'];
            }
            $data = [
                'name' => trim($params['name']),
                'reward_rate' => floatval($params['reward_rate'] ?? 10.00),
                'min_profit_amount' => floatval($params['min_profit_amount'] ?? 0.00),
                'max_reward_amount' => floatval($params['max_reward_amount'] ?? 0.00),
                'is_active' => intval($params['is_active'] ?? 1),
                'description' => trim($params['description'] ?? ''),
                'updatetime' => time()
            ];
            \think\Log::info('推荐配置处理后数据: ' . json_encode($data));
            if ($data['reward_rate'] < 0 || $data['reward_rate'] > 100) {
                return ['code' => 0, 'msg' => '奖励比例必须在0-100之间'];
            }
            if ($data['min_profit_amount'] < 0) {
                return ['code' => 0, 'msg' => '最小收益金额不能小于0'];
            }
            if ($data['max_reward_amount'] < 0) {
                return ['code' => 0, 'msg' => '最大奖励金额不能小于0'];
            }
            if (isset($params['id']) && $params['id']) {
                $result = Db::name('referral_config')->where('id', intval($params['id']))->update($data);
                \think\Log::info('更新配置结果: ' . ($result !== false ? '成功' : '失败'));
            } else {
                $data['createtime'] = time();
                $result = Db::name('referral_config')->insert($data);
                \think\Log::info('新增配置结果: ' . ($result !== false ? '成功' : '失败') . ', 插入ID: ' . $result);
            }
            if ($result !== false) {
                return ['code' => 1, 'msg' => '保存成功'];
            }
            return ['code' => 0, 'msg' => '保存失败，请稍后重试'];
        } catch (\Exception $e) {
            \think\Log::error('推荐配置保存失败: ' . $e->getMessage() . ' 文件: ' . $e->getFile() . ' 行号: ' . $e->getLine());
            return ['code' => 0, 'msg' => '系统错误: ' . $e->getMessage()];
        }
    }

    /**
     * 获取推荐配置列表
     * @return array
     */
    public static function getReferralConfigList()
    {
        return Db::name('referral_config')->order('id desc')->select();
    }

    /**
     * 验证推荐码，返回推荐人
     * @param string $referralCode
     * @return array|null
     */
    public static function validateReferralCode(string $referralCode)
    {
        $referralCode = trim(strtoupper($referralCode));
        if ($referralCode === '') {
            return null;
        }
        $user = Db::name('admin')->where('referral_code', $referralCode)->find();
        return $user ?: null;
    }

    /**
     * 为指定用户生成并绑定推荐码（带幂等与事务）
     * @param int $userId
     * @return array {code,msg,data}
     */
    public static function assignReferralCode(int $userId): array
    {
        if ($userId <= 0) {
            return ['code' => 0, 'msg' => '用户ID不能为空'];
        }
        try {
            $user = Db::name('admin')->where('id', $userId)->find();
            if (!$user) {
                return ['code' => 0, 'msg' => '用户不存在'];
            }
            if (!empty($user['referral_code'])) {
                return ['code' => 0, 'msg' => '该用户已有推荐码: ' . $user['referral_code']];
            }

            Db::startTrans();
            $referralCode = self::generateReferralCode();
            $affected = Db::name('admin')->where('id', $userId)->update([
                'referral_code' => $referralCode,
                'updatetime' => time()
            ]);
            if ($affected) {
                Db::commit();
                return ['code' => 1, 'msg' => '生成成功', 'data' => ['referral_code' => $referralCode]];
            }
            Db::rollback();
            return ['code' => 0, 'msg' => '生成失败'];
        } catch (\Exception $e) {
            Db::rollback();
            return ['code' => 0, 'msg' => $e->getMessage()];
        }
    }

    /**
     * 生成推荐二维码（服务层封装 HTTP 调用与落地页计算）
     * @param string $referralCode 可空（当提供 userId 时从用户表取）
     * @param int $userId 可空（当提供 referralCode 时忽略）
     * @param string $page 小程序页面路径
     * @param string|null $domain 站点域名（用于生成落地链接）
     * @return array {code,msg,data}
     */
    public static function generateReferralQrcode(string $referralCode = '', int $userId = 0, string $page = 'pages/index/index', ?string $domain = null): array
    {
        try {
            $code = trim(strtoupper($referralCode));
            if ($code === '' && $userId > 0) {
                $user = Db::name('admin')->where('id', $userId)->find();
                if (!$user) {
                    return ['code' => 0, 'msg' => '用户不存在'];
                }
                if (empty($user['referral_code'])) {
                    return ['code' => 0, 'msg' => '该用户没有推荐码，请先生成'];
                }
                $code = trim(strtoupper($user['referral_code']));
            }
            if ($code === '') {
                return ['code' => 0, 'msg' => '推荐码或用户ID必须提供其一'];
            }

            $apiUrl = rtrim($domain ?: request()->domain(), '/') . '/api/qrcode/generate';
            $payload = [
                'device_code' => $code,
                'type' => 'referral',
                'page' => $page,
            ];
            $result = self::curlPost($apiUrl, $payload);
            if (is_array($result) && isset($result['code']) && intval($result['code']) === 1 && isset($result['data']['qrcode_url'])) {
                $landingUrl = rtrim($domain ?: request()->domain(), '/') . '/index.php/index/user/register?referral=' . urlencode($code);
                return [
                    'code' => 1,
                    'msg' => '生成成功',
                    'data' => [
                        'qrcode_url' => $result['data']['qrcode_url'],
                        'landing_url' => $landingUrl,
                        'page' => $page,
                    ]
                ];
            }
            $msg = is_array($result) && isset($result['msg']) ? $result['msg'] : '生成失败';
            return ['code' => 0, 'msg' => $msg];
        } catch (\Exception $e) {
            return ['code' => 0, 'msg' => $e->getMessage()];
        }
    }

    /**
     * 简易 CURL POST
     * @param string $url
     * @param array $data
     * @return array|null
     */
    private static function curlPost(string $url, array $data)
    {
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_POST, 1);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($data));
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, 1);
        curl_setopt($ch, CURLOPT_TIMEOUT, 30);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        $resp = curl_exec($ch);
        curl_close($ch);
        if ($resp === false) {
            return null;
        }
        $decoded = json_decode($resp, true);
        return is_array($decoded) ? $decoded : null;
    }

    /**
     * 获取推荐关系列表（带权限控制）
     * @param array $where 查询条件
     * @param string $sort 排序字段
     * @param string $order 排序方式
     * @param int $limit 分页限制
     * @param int $userId 当前用户ID
     * @return array
     */
    public static function getReferralRelationsList($where = [], $sort = "id", $order = "desc", $limit = 10, $userId = null)
    {
        if (!$userId) {
            $userId = session("admin.id");
        }
        
        $query = Db::name("referral_relation")
            ->alias("rr")
            ->join("admin a1", "rr.referrer_id = a1.id", "LEFT")
            ->join("admin a2", "rr.referee_id = a2.id", "LEFT")
            ->field("rr.*, a1.username as referrer_username, a1.nickname as referrer_nickname, 
                     a2.username as referee_username, a2.nickname as referee_nickname");
        
        // 应用数据权限过滤
        $query = ReferralPermissionService::applyReferralRelationFilter($query, $userId);
        
        // 应用查询条件
        if (!empty($where)) {
            $query->where($where);
        }
        
        $total = $query->count();
        $list = $query->order($sort, $order)->limit($limit)->select();
        
        return [
            "total" => $total,
            "rows" => $list
        ];
    }

    /**
     * 获取推荐奖励列表（带权限控制）
     * @param array $where 查询条件
     * @param string $sort 排序字段
     * @param string $order 排序方式
     * @param int $limit 分页限制
     * @param int $userId 当前用户ID
     * @return array
     */
    public static function getReferralRewardsList($where = [], $sort = "id", $order = "desc", $limit = 10, $userId = null)
    {
        if (!$userId) {
            $userId = session("admin.id");
        }
        
        $query = Db::name("referral_reward")
            ->alias("rr")
            ->join("admin a", "rr.user_id = a.id", "LEFT")
            ->field("rr.*, a.username, a.nickname");
        
        // 应用数据权限过滤
        $query = ReferralPermissionService::applyReferralRewardFilter($query, $userId);
        
        // 应用查询条件
        if (!empty($where)) {
            $query->where($where);
        }
        
        $total = $query->count();
        $list = $query->order($sort, $order)->limit($limit)->select();
        
        return [
            "total" => $total,
            "rows" => $list
        ];
    }

}