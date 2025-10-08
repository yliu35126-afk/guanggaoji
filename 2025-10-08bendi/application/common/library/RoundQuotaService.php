<?php

namespace app\common\library;

use think\Db;
use think\Exception;

/**
 * 轮次配额管理服务
 * 实现left_qty动态扣减和重置机制
 */
class RoundQuotaService
{
    /**
     * 初始化设备轮次配额
     * @param string $deviceId 设备ID
     * @param int $configId 分润配置ID
     * @param array $prizeConfigs 奖品配置数组
     * @return array
     */
    public function initRoundQuota($deviceId, $configId, $prizeConfigs)
    {
        if (empty($deviceId) || empty($configId) || empty($prizeConfigs)) {
            return ['code' => 0, 'msg' => '参数不能为空', 'data' => null];
        }

        try {
            Db::startTrans();

            foreach ($prizeConfigs as $config) {
                $prizeId = intval($config['prize_id']);
                $roundQuota = intval($config['round_quota']);

                if ($prizeId <= 0 || $roundQuota <= 0) {
                    continue;
                }

                // 检查是否已存在配额记录
                $existing = Db::name('device_round_quota')
                    ->where([
                        'device_id' => $deviceId,
                        'config_id' => $configId,
                        'prize_id' => $prizeId
                    ])
                    ->find();

                if ($existing) {
                    // 更新现有记录
                    Db::name('device_round_quota')
                        ->where('id', $existing['id'])
                        ->update([
                            'round_quota' => $roundQuota,
                            'left_qty' => $roundQuota, // 重置剩余配额
                            'updatetime' => time()
                        ]);
                } else {
                    // 创建新记录
                    Db::name('device_round_quota')
                        ->insert([
                            'device_id' => $deviceId,
                            'config_id' => $configId,
                            'prize_id' => $prizeId,
                            'round_quota' => $roundQuota,
                            'left_qty' => $roundQuota,
                            'round_number' => 1,
                            'last_reset_time' => time(),
                            'total_drawn' => 0,
                            'status' => 1,
                            'createtime' => time(),
                            'updatetime' => time()
                        ]);
                }
            }

            Db::commit();
            return ['code' => 1, 'msg' => '初始化成功', 'data' => null];

        } catch (Exception $e) {
            Db::rollback();
            return ['code' => 0, 'msg' => '初始化失败：' . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * 获取轮次配额信息
     * @param string $deviceId 设备ID
     * @param int $configId 分润配置ID
     * @return array
     */
    public function getRoundQuotas($deviceId, $configId)
    {
        if (empty($deviceId) || empty($configId)) {
            return ['code' => 0, 'msg' => '参数不能为空', 'data' => null];
        }

        try {
            $quotas = Db::name('device_round_quota')
                ->where([
                    'device_id' => $deviceId,
                    'config_id' => $configId,
                    'status' => 1
                ])
                ->select();

            return ['code' => 1, 'msg' => '获取成功', 'data' => $quotas];

        } catch (Exception $e) {
            return ['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * 计算轮次模式概率（基于left_qty）
     * @param string $deviceId 设备ID
     * @param int $configId 分润配置ID
     * @return array
     */
    public function calculateRoundProbability($deviceId, $configId)
    {
        if (empty($deviceId) || empty($configId)) {
            return ['code' => 0, 'msg' => '参数不能为空', 'data' => null];
        }

        try {
            // 获取当前轮次配额信息
            $quotas = Db::name('device_round_quota')
                ->where([
                    'device_id' => $deviceId,
                    'config_id' => $configId,
                    'status' => 1,
                    'left_qty' => ['>', 0] // 只计算有剩余配额的奖品
                ])
                ->select();

            if (empty($quotas)) {
                // 检查是否需要重置轮次
                $resetResult = $this->checkAndResetRound($deviceId, $configId);
                if ($resetResult['code'] === 1) {
                    // 重置成功，重新获取配额
                    $quotas = Db::name('device_round_quota')
                        ->where([
                            'device_id' => $deviceId,
                            'config_id' => $configId,
                            'status' => 1,
                            'left_qty' => ['>', 0]
                        ])
                        ->select();
                }

                if (empty($quotas)) {
                    return ['code' => 0, 'msg' => '当前轮次没有可用奖品', 'data' => null];
                }
            }

            // 计算总剩余配额
            $totalLeftQty = 0;
            foreach ($quotas as $quota) {
                $totalLeftQty += $quota['left_qty'];
            }

            if ($totalLeftQty <= 0) {
                return ['code' => 0, 'msg' => '总剩余配额为0', 'data' => null];
            }

            // 计算每个奖品的概率
            $probabilities = [];
            foreach ($quotas as $quota) {
                $probability = ($quota['left_qty'] / $totalLeftQty) * 100;
                $probabilities[] = [
                    'prize_id' => $quota['prize_id'],
                    'round_quota' => $quota['round_quota'],
                    'left_qty' => $quota['left_qty'],
                    'probability' => round($probability, 2)
                ];
            }

            return [
                'code' => 1,
                'msg' => '计算成功',
                'data' => [
                    'total_left_qty' => $totalLeftQty,
                    'probabilities' => $probabilities
                ]
            ];

        } catch (Exception $e) {
            return ['code' => 0, 'msg' => '计算失败：' . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * 扣减奖品配额
     * @param string $deviceId 设备ID
     * @param int $configId 分润配置ID
     * @param int $prizeId 奖品ID
     * @param int $quantity 扣减数量，默认1
     * @return array
     */
    public function deductQuota($deviceId, $configId, $prizeId, $quantity = 1)
    {
        if (empty($deviceId) || empty($configId) || empty($prizeId)) {
            return ['code' => 0, 'msg' => '参数不能为空', 'data' => null];
        }

        try {
            Db::startTrans();

            // 获取当前配额记录
            $quota = Db::name('device_round_quota')
                ->where([
                    'device_id' => $deviceId,
                    'config_id' => $configId,
                    'prize_id' => $prizeId,
                    'status' => 1
                ])
                ->lock(true) // 加锁防止并发问题
                ->find();

            if (!$quota) {
                Db::rollback();
                return ['code' => 0, 'msg' => '配额记录不存在', 'data' => null];
            }

            if ($quota['left_qty'] < $quantity) {
                Db::rollback();
                return ['code' => 0, 'msg' => '剩余配额不足', 'data' => ['left_qty' => $quota['left_qty']]];
            }

            // 扣减配额
            $newLeftQty = $quota['left_qty'] - $quantity;
            $newTotalDrawn = $quota['total_drawn'] + $quantity;

            Db::name('device_round_quota')
                ->where('id', $quota['id'])
                ->update([
                    'left_qty' => $newLeftQty,
                    'total_drawn' => $newTotalDrawn,
                    'updatetime' => time()
                ]);

            Db::commit();

            return [
                'code' => 1,
                'msg' => '扣减成功',
                'data' => [
                    'old_left_qty' => $quota['left_qty'],
                    'new_left_qty' => $newLeftQty,
                    'deducted_qty' => $quantity,
                    'total_drawn' => $newTotalDrawn
                ]
            ];

        } catch (Exception $e) {
            Db::rollback();
            return ['code' => 0, 'msg' => '扣减失败：' . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * 检查并重置轮次
     * @param string $deviceId 设备ID
     * @param int $configId 分润配置ID
     * @param string $resetType 重置类型：auto=自动，manual=手动
     * @param int $operatorId 操作员ID
     * @param string $operatorName 操作员姓名
     * @return array
     */
    public function checkAndResetRound($deviceId, $configId, $resetType = 'auto', $operatorId = 0, $operatorName = 'system')
    {
        if (empty($deviceId) || empty($configId)) {
            return ['code' => 0, 'msg' => '参数不能为空', 'data' => null];
        }

        try {
            // 检查是否所有奖品的left_qty都为0
            $totalLeftQty = Db::name('device_round_quota')
                ->where([
                    'device_id' => $deviceId,
                    'config_id' => $configId,
                    'status' => 1
                ])
                ->sum('left_qty');

            if ($totalLeftQty > 0) {
                return ['code' => 0, 'msg' => '当前轮次尚未结束，无需重置', 'data' => null];
            }

            Db::startTrans();

            // 获取当前轮次信息
            $currentRound = Db::name('device_round_quota')
                ->where([
                    'device_id' => $deviceId,
                    'config_id' => $configId,
                    'status' => 1
                ])
                ->value('round_number');

            $newRoundNumber = ($currentRound ?? 0) + 1;

            // 重置所有奖品的left_qty为round_quota
            $affectedPrizes = Db::name('device_round_quota')
                ->where([
                    'device_id' => $deviceId,
                    'config_id' => $configId,
                    'status' => 1
                ])
                ->select();

            foreach ($affectedPrizes as $prize) {
                Db::name('device_round_quota')
                    ->where('id', $prize['id'])
                    ->update([
                        'left_qty' => $prize['round_quota'],
                        'round_number' => $newRoundNumber,
                        'last_reset_time' => time(),
                        'updatetime' => time()
                    ]);
            }

            // 记录重置日志
            Db::name('round_reset_log')
                ->insert([
                    'device_id' => $deviceId,
                    'config_id' => $configId,
                    'old_round_number' => $currentRound ?? 0,
                    'new_round_number' => $newRoundNumber,
                    'reset_type' => $resetType,
                    'reset_reason' => $resetType === 'auto' ? '所有奖品配额已用完，自动重置' : '手动重置轮次',
                    'affected_prizes' => json_encode($affectedPrizes, JSON_UNESCAPED_UNICODE),
                    'operator_id' => $operatorId,
                    'operator_name' => $operatorName,
                    'createtime' => time()
                ]);

            Db::commit();

            return [
                'code' => 1,
                'msg' => '轮次重置成功',
                'data' => [
                    'old_round_number' => $currentRound ?? 0,
                    'new_round_number' => $newRoundNumber,
                    'affected_count' => count($affectedPrizes),
                    'reset_type' => $resetType
                ]
            ];

        } catch (Exception $e) {
            Db::rollback();
            return ['code' => 0, 'msg' => '重置失败：' . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * 手动重置轮次
     * @param string $deviceId 设备ID
     * @param int $configId 分润配置ID
     * @param int $operatorId 操作员ID
     * @param string $operatorName 操作员姓名
     * @return array
     */
    public function manualResetRound($deviceId, $configId, $operatorId, $operatorName)
    {
        return $this->checkAndResetRound($deviceId, $configId, 'manual', $operatorId, $operatorName);
    }

    /**
     * 获取轮次统计信息
     * @param string $deviceId 设备ID
     * @param int $configId 分润配置ID
     * @return array
     */
    public function getRoundStatistics($deviceId, $configId)
    {
        if (empty($deviceId) || empty($configId)) {
            return ['code' => 0, 'msg' => '参数不能为空', 'data' => null];
        }

        try {
            // 获取当前轮次配额统计
            $quotaStats = Db::name('device_round_quota')
                ->where([
                    'device_id' => $deviceId,
                    'config_id' => $configId,
                    'status' => 1
                ])
                ->field([
                    'COUNT(*) as total_prizes',
                    'SUM(round_quota) as total_quota',
                    'SUM(left_qty) as total_left_qty',
                    'SUM(total_drawn) as total_drawn',
                    'MAX(round_number) as current_round'
                ])
                ->find();

            // 获取重置历史统计
            $resetStats = Db::name('round_reset_log')
                ->where([
                    'device_id' => $deviceId,
                    'config_id' => $configId
                ])
                ->field([
                    'COUNT(*) as total_resets',
                    'MAX(createtime) as last_reset_time'
                ])
                ->find();

            return [
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'quota_stats' => $quotaStats,
                    'reset_stats' => $resetStats,
                    'completion_rate' => $quotaStats['total_quota'] > 0 
                        ? round((($quotaStats['total_quota'] - $quotaStats['total_left_qty']) / $quotaStats['total_quota']) * 100, 2) 
                        : 0
                ]
            ];

        } catch (Exception $e) {
            return ['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null];
        }
    }
}