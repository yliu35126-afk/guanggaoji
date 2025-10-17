<?php

namespace app\common\library;

use think\Db;
use think\Exception;
use think\Log;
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
        // id=1 独立账号不参与绑定（既不可做推荐人也不可做被推荐人）
        if ((int)$referrerId === 1 || (int)$refereeId === 1) {
            throw new Exception('ID为1的系统账号不参与推荐绑定');
        }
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
    public static function recordReferralReward($referrerId, $refereeId, $deviceId, $orderId, $profitRecordId, $rewardAmount, $rewardRate, $refereeProfit, $remark = '', $baseRate = null)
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
        // 记录实际使用的比例（用于审计与回溯）；兼容无此字段的表结构
        if ($baseRate !== null) {
            $data['base_rate'] = $baseRate;
        }

        try {
            return Db::name('referral_reward')->insert($data);
        } catch (\Exception $e) {
            // 如果数据库缺少 base_rate 字段，移除此字段后重试，确保不影响主流程
            if (stripos($e->getMessage(), 'base_rate') !== false) {
                unset($data['base_rate']);
                return Db::name('referral_reward')->insert($data);
            }
            throw $e;
        }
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

            // 校验订单是否已核销，仅对已核销订单发放推荐奖励
            $order = Db::name('order')->where('id', $orderId)->find();
            if (!$order || intval($order['verification_status']) !== 1) {
                \think\Log::record('[ReferralService.processReferralReward] 订单未核销或不存在 order_id=' . $orderId, 'info');
                return true; // 未核销，不发放推荐奖励
            }

            // 获取推荐配置（用于最小/最大金额限制等）
            $config = self::getReferralConfig();

            // 从分润记录中获取实际收入比例（profit_percentage），否则回退到配置比例
            $profitRecord = Db::name('profit_record')->where('id', $profitRecordId)->find();
            $baseRate = null;
            if ($profitRecord && isset($profitRecord['profit_percentage'])) {
                $baseRate = floatval($profitRecord['profit_percentage']);
            }
            if ($baseRate === null) {
                $baseRate = floatval($config['reward_rate']);
            }

            // 检查最小收益金额
            if ($profitAmount < floatval($config['min_profit_amount'])) {
                return true;
            }

            // 计算推荐奖励，基于实际收入比例（或配置比例回退）
            $rewardAmount = $profitAmount * ($baseRate / 100);
            // 应用最大奖励金额限制
            if (floatval($config['max_reward_amount']) > 0 && $rewardAmount > floatval($config['max_reward_amount'])) {
                $rewardAmount = floatval($config['max_reward_amount']);
            }
            $rewardAmount = round($rewardAmount, 2);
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
                $baseRate, // 记录实际使用的比例
                $profitAmount,
                '推荐奖励',
                $baseRate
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
        try {
            Log::info('[ReferralService.getReferralRelationsList] where=' . json_encode($where, JSON_UNESCAPED_UNICODE) . 
                ', sort=' . $sort . ', order=' . $order . ', limit=' . $limit);

            $list = Db::name('referral_relation')
                ->alias('rr')
                ->join('admin referrer', 'rr.referrer_id = referrer.id', 'LEFT')
                ->join('admin referee', 'rr.referee_id = referee.id', 'LEFT')
                ->field('rr.*, referrer.username as referrer_username, referrer.nickname as referrer_nickname, referee.username as referee_username, referee.nickname as referee_nickname')
                ->where($where)
                ->order($sort, $order)
                ->paginate($limit);

            $result = [
                'total' => $list->total(),
                'rows' => $list->items(),
            ];
            Log::info('[ReferralService.getReferralRelationsList] total=' . $result['total']);
            return $result;
        } catch (\Throwable $e) {
            Log::error('[ReferralService.getReferralRelationsList] error: ' . $e->getMessage());
            return ['total' => 0, 'rows' => []];
        }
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
        try {
            Log::info('[ReferralService.getReferralRewardsList] where=' . json_encode($where, JSON_UNESCAPED_UNICODE) . 
                ', sort=' . $sort . ', order=' . $order . ', limit=' . $limit);

            $list = Db::name('referral_reward')
                ->alias('rw')
                ->join('admin referrer', 'rw.referrer_id = referrer.id', 'LEFT')
                ->join('admin referee', 'rw.referee_id = referee.id', 'LEFT')
                ->join('device d', 'rw.device_id = d.device_id', 'LEFT')
                ->field('rw.*, referrer.username as referrer_username, referrer.nickname as referrer_nickname, referee.username as referee_username, referee.nickname as referee_nickname, d.name as device_name')
                ->where($where)
                ->order($sort, $order)
                ->paginate($limit);

            $result = [
                'total' => $list->total(),
                'rows' => $list->items(),
            ];
            Log::info('[ReferralService.getReferralRewardsList] total=' . $result['total']);
            return $result;
        } catch (\Throwable $e) {
            Log::error('[ReferralService.getReferralRewardsList] error: ' . $e->getMessage());
            return ['total' => 0, 'rows' => []];
        }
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
            \think\Log::info('推荐配置保存参数: ' . json_encode($params, JSON_UNESCAPED_UNICODE));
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
            \think\Log::info('推荐配置处理后数据: ' . json_encode($data, JSON_UNESCAPED_UNICODE));
            if ($data['reward_rate'] < 0 || $data['reward_rate'] > 100) {
                return ['code' => 0, 'msg' => '奖励比例必须在0-100之间'];
            }
            if ($data['min_profit_amount'] < 0) {
                return ['code' => 0, 'msg' => '最小收益金额不能小于0'];
            }
            if ($data['max_reward_amount'] < 0) {
                return ['code' => 0, 'msg' => '最大奖励金额不能小于0'];
            }

            // 事务：保存配置 + 若启用则唯一化
            Db::startTrans();
            $currentId = 0;
            if (isset($params['id']) && $params['id']) {
                $currentId = intval($params['id']);
                $result = Db::name('referral_config')->where('id', $currentId)->update($data);
                \think\Log::info('更新配置结果: ' . ($result !== false ? '成功' : '失败') . ', ID=' . $currentId);
                if ($result === false) {
                    throw new \Exception('更新配置失败');
                }
            } else {
                $data['createtime'] = time();
                // 使用 insertGetId 获取插入主键ID，便于唯一化操作
                $currentId = Db::name('referral_config')->insertGetId($data);
                \think\Log::info('新增配置结果: ' . ($currentId ? '成功' : '失败') . ', 插入ID: ' . $currentId);
                if (!$currentId) {
                    throw new \Exception('新增配置失败');
                }
            }

            // 若本次保存的配置被标记为启用，则将其他配置禁用，确保唯一启用
            if (intval($data['is_active']) === 1) {
                $affected = Db::name('referral_config')
                    ->where('id', '<>', $currentId)
                    ->where('is_active', 1)
                    ->update(['is_active' => 0, 'updatetime' => time()]);
                \think\Log::info('唯一化启用配置，禁用其它条数: ' . intval($affected));
            }

            Db::commit();
            return ['code' => 1, 'msg' => '保存成功', 'id' => $currentId];
        } catch (\Exception $e) {
            Db::rollback();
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
        if ($user && (int)$user['id'] === 1) {
            // id=1 独立账号不作为推荐人
            return null;
        }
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
        // id=1 独立账号不参与推荐码生成
        if ((int)$userId === 1) {
            return ['code' => 0, 'msg' => 'ID为1的系统账号不参与推荐码'];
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
                    \think\Log::record('[ReferralService.generateReferralQrcode] 用户不存在 userId=' . $userId, 'warning');
                    return ['code' => 0, 'msg' => '用户不存在'];
                }
                if (empty($user['referral_code'])) {
                    \think\Log::record('[ReferralService.generateReferralQrcode] 用户无推荐码，需要先生成 userId=' . $userId, 'warning');
                    return ['code' => 0, 'msg' => '该用户没有推荐码，请先生成'];
                }
                $code = trim(strtoupper($user['referral_code']));
            }
            if ($code === '') {
                \think\Log::record('[ReferralService.generateReferralQrcode] 缺少推荐码或用户ID', 'warning');
                return ['code' => 0, 'msg' => '推荐码或用户ID必须提供其一'];
            }

            $base = rtrim($domain ?: request()->domain(), '/');
            $payload = [
                'device_code' => $code,
                'type' => 'referral',
                'page' => $page,
            ];

            // 在PHP内置服务器(cli-server)环境下避免HTTP自调用造成阻塞，改用内部直接生成
            $result = null; $usedUrl = '';
            if (PHP_SAPI === 'cli-server') {
                try {
                    \think\Log::record('[ReferralService.generateReferralQrcode] 检测到cli-server环境，走内部生成', 'info');
                    $ctrl = new \app\api\controller\Qrcode();
                    $result = $ctrl->generateDirect('DEVICE:' . $code);
                    $usedUrl = 'internal';
                } catch (\Throwable $e) {
                    \think\Log::record('[ReferralService.generateReferralQrcode] 内部生成异常：' . $e->getMessage(), 'error');
                    $result = null;
                }
            }

            // 若内部生成不可用或失败，回退HTTP调用（适配不同路由环境）
            if (!is_array($result) || !isset($result['code'])) {
                $urls = [
                    $base . '/api/qrcode/generate',
                    $base . '/index.php/api/qrcode/generate',
                ];
                foreach ($urls as $candidate) {
                    $usedUrl = $candidate;
                    \think\Log::record('[ReferralService.generateReferralQrcode] 尝试接口 url=' . $candidate . ' payload=' . json_encode($payload, JSON_UNESCAPED_UNICODE), 'info');
                    $result = self::curlPost($candidate, $payload);
                    if (is_array($result) && isset($result['code'])) {
                        break;
                    }
                }
            }
            \think\Log::record('[ReferralService.generateReferralQrcode] 最终接口返回 used=' . $usedUrl . ' result=' . json_encode($result, JSON_UNESCAPED_UNICODE), 'info');
            if (is_array($result) && isset($result['code']) && intval($result['code']) === 1 && isset($result['data']['qrcode_url'])) {
                $baseDomain = rtrim($domain ?: request()->domain(), '/');
                $frontLanding = $baseDomain . '/index.php/index/user/register?referral=' . urlencode($code);
                $adminLanding = $baseDomain . '/gWRGDVqZTd.php/referral/confirmbind?referral=' . urlencode($code);
                \think\Log::record('[ReferralService.generateReferralQrcode] 生成成功 qrcode_url=' . $result['data']['qrcode_url'] . ' admin_landing=' . $adminLanding . ' front_landing=' . $frontLanding, 'info');
                return [
                    'code' => 1,
                    'msg' => '生成成功',
                    'data' => [
                        'qrcode_url' => $result['data']['qrcode_url'],
                        // 透传后端返回的base64，便于前端内联展示避免跨域/重定向问题
                        'qrcode_base64' => isset($result['data']['qrcode_base64']) ? $result['data']['qrcode_base64'] : null,
                        'landing_url' => $frontLanding,
                        'admin_landing_url' => $adminLanding,
                        'page' => $page,
                    ]
                ];
            }
            $msg = is_array($result) && isset($result['msg']) ? $result['msg'] : '生成失败';
            \think\Log::record('[ReferralService.generateReferralQrcode] 生成失败 msg=' . $msg, 'error');
            return ['code' => 0, 'msg' => $msg];
        } catch (\Exception $e) {
            \think\Log::record('[ReferralService.generateReferralQrcode] 异常：' . $e->getMessage(), 'error');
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
            \think\Log::record('[ReferralService.curlPost] 请求失败 url=' . $url . ' data=' . json_encode($data, JSON_UNESCAPED_UNICODE), 'error');
            return null;
        }
        $decoded = json_decode($resp, true);
        \think\Log::record('[ReferralService.curlPost] 响应 body=' . (is_string($resp) ? mb_substr($resp, 0, 500) : ''), 'info');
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
    // 删除重复定义的带权限版本，避免方法重复声明错误（保留上方实现）

    /**
     * 获取推荐奖励列表（带权限控制）
     * @param array $where 查询条件
     * @param string $sort 排序字段
     * @param string $order 排序方式
     * @param int $limit 分页限制
     * @param int $userId 当前用户ID
     * @return array
     */
    // 删除重复定义的带权限版本，避免方法重复声明错误（保留上方实现）

}