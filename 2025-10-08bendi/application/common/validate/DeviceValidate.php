<?php

namespace app\common\validate;

use think\Validate;

/**
 * 设备验证器
 */
class DeviceValidate extends Validate
{
    protected $rule = [
        'device_id' => 'require|max:50',
        'lottery_mode' => 'require|in:round,random',
        'config_id' => 'require|integer|gt:0',
        'round_quota' => 'integer|egt:1|elt:1000',
        'weight' => 'float|egt:0.01|elt:1000',
        'stock' => 'integer|egt:0|elt:10000',
        'prize_id' => 'require|integer|gt:0'
    ];

    protected $message = [
        'device_id.require' => '设备ID不能为空',
        'device_id.max' => '设备ID长度不能超过50个字符',
        'lottery_mode.require' => '抽奖模式不能为空',
        'lottery_mode.in' => '抽奖模式只能是round或random',
        'config_id.require' => '配置ID不能为空',
        'config_id.integer' => '配置ID必须是整数',
        'config_id.gt' => '配置ID必须大于0',
        'round_quota.integer' => '轮次份额必须是整数',
        'round_quota.egt' => '轮次份额不能小于1',
        'round_quota.elt' => '轮次份额不能大于1000',
        'weight.float' => '权重必须是数字',
        'weight.egt' => '权重不能小于0.01',
        'weight.elt' => '权重不能大于1000',
        'stock.integer' => '库存必须是整数',
        'stock.egt' => '库存不能小于0',
        'stock.elt' => '库存不能大于10000',
        'prize_id.require' => '奖品ID不能为空',
        'prize_id.integer' => '奖品ID必须是整数',
        'prize_id.gt' => '奖品ID必须大于0'
    ];

    protected $scene = [
        'lottery' => ['device_id', 'config_id'],
        'round_lottery' => ['device_id', 'config_id', 'lottery_mode'],
        'random_lottery' => ['device_id', 'config_id', 'lottery_mode'],
        'prize_config' => ['prize_id', 'stock'],
        'round_config' => ['prize_id', 'round_quota', 'stock'],
        'random_config' => ['prize_id', 'weight', 'stock']
    ];

    /**
     * 验证奖品配置数组
     * @param array $prizeConfigs 奖品配置数组
     * @param string $mode 模式：round 或 random
     * @return array
     */
    public function validatePrizeConfigs($prizeConfigs, $mode = 'random')
    {
        if (empty($prizeConfigs) || !is_array($prizeConfigs)) {
            return ['code' => 0, 'msg' => '奖品配置不能为空', 'data' => null];
        }

        $errors = [];
        $totalValue = 0;
        $totalStock = 0;

        foreach ($prizeConfigs as $index => $config) {
            $position = $index + 1;
            
            // 验证奖品ID
            if (!isset($config['prize_id']) || !is_numeric($config['prize_id']) || $config['prize_id'] <= 0) {
                $errors[] = "第{$position}个配置：奖品ID无效";
                continue;
            }

            // 验证库存
            if (!isset($config['stock']) || !is_numeric($config['stock']) || $config['stock'] < 0) {
                $errors[] = "第{$position}个配置：库存数量无效";
            } else {
                $totalStock += intval($config['stock']);
            }

            // 根据模式验证不同字段
            if ($mode === 'round') {
                if (!isset($config['round_quota']) || !is_numeric($config['round_quota']) || $config['round_quota'] <= 0) {
                    $errors[] = "第{$position}个配置：轮次份额无效";
                } else {
                    $quota = intval($config['round_quota']);
                    if ($quota > 1000) {
                        $errors[] = "第{$position}个配置：轮次份额不能超过1000";
                    } else {
                        $totalValue += $quota;
                    }
                }
            } else {
                if (!isset($config['weight']) || !is_numeric($config['weight']) || $config['weight'] <= 0) {
                    $errors[] = "第{$position}个配置：权重无效";
                } else {
                    $weight = floatval($config['weight']);
                    if ($weight > 1000) {
                        $errors[] = "第{$position}个配置：权重不能超过1000";
                    } else {
                        $totalValue += $weight;
                    }
                }
            }
        }

        // 验证总值限制
        if ($totalStock > 10000) {
            $errors[] = "总库存超出限制，最大允许10000，当前：{$totalStock}";
        }

        if ($totalValue > 1000) {
            $valueName = $mode === 'round' ? '份额' : '权重';
            $errors[] = "总{$valueName}超出限制，最大允许1000，当前：{$totalValue}";
        }

        if (!empty($errors)) {
            return ['code' => 0, 'msg' => '配置验证失败', 'data' => ['errors' => $errors]];
        }

        return [
            'code' => 1,
            'msg' => '验证通过',
            'data' => [
                'total_stock' => $totalStock,
                'total_value' => $totalValue,
                'mode' => $mode,
                'config_count' => count($prizeConfigs)
            ]
        ];
    }

    /**
     * 验证概率范围
     * @param float $probability 概率值
     * @param float $minProbability 最小概率
     * @param float $maxProbability 最大概率
     * @return bool
     */
    public function validateProbabilityRange($probability, $minProbability = 0.01, $maxProbability = 30.0)
    {
        return $probability >= $minProbability && $probability <= $maxProbability;
    }

    /**
     * 验证设备状态（兼容传入 device_id 或设备数组）
     * - 优先使用 is_online 与 last_heartbeat_time 判定
     * - 回退使用 updatetime（5分钟阈值）
     * @param mixed $deviceOrId 设备数组或设备ID
     * @return array
     */
    public function validateDeviceStatus($deviceOrId)
    {
        // 允许直接传入 device_id
        if (is_string($deviceOrId) || is_numeric($deviceOrId)) {
            $deviceId = (string)$deviceOrId;
            $device = \think\Db::name('device')
                ->where('device_id', $deviceId)
                ->field('id,device_id,status,is_online,updatetime,last_heartbeat_time,last_online_time,lottery_mode,profit_config_ids')
                ->find();
        } else {
            $device = $deviceOrId;
        }

        if (empty($device)) {
            return ['code' => 0, 'msg' => '设备不存在', 'data' => null];
        }

        if (!isset($device['status']) || intval($device['status']) != 1) {
            return ['code' => 0, 'msg' => '设备已禁用', 'data' => null];
        }

        // 统一离线阈值（秒），与WS默认配置保持一致（300s）
        $timeout = 300;

        // 解析心跳时间戳
        $lastHeartbeatTs = 0;
        if (!empty($device['last_heartbeat_time'])) {
            $v = $device['last_heartbeat_time'];
            if (is_numeric($v)) {
                $lastHeartbeatTs = intval($v);
                // 兼容毫秒级时间戳
                if ($lastHeartbeatTs > 2000000000) {
                    $lastHeartbeatTs = intval($lastHeartbeatTs / 1000);
                }
            } else {
                $lastHeartbeatTs = strtotime((string)$v) ?: 0;
            }
        } elseif (!empty($device['last_online_time'])) {
            $v = $device['last_online_time'];
            if (is_numeric($v)) {
                $lastHeartbeatTs = intval($v);
                if ($lastHeartbeatTs > 2000000000) {
                    $lastHeartbeatTs = intval($lastHeartbeatTs / 1000);
                }
            } else {
                $lastHeartbeatTs = strtotime((string)$v) ?: 0;
            }
        } else {
            // 回退：使用 updatetime
            $lastHeartbeatTs = isset($device['updatetime']) ? intval($device['updatetime']) : 0;
        }

        $now = time();
        $isOnlineFlag = isset($device['is_online']) ? intval($device['is_online']) : null;

        // 判定在线：is_online 为1 或者 心跳时间在阈值内
        $online = false;
        if ($isOnlineFlag !== null) {
            $online = ($isOnlineFlag === 1);
            if (!$online && $lastHeartbeatTs > 0 && ($now - $lastHeartbeatTs) <= $timeout) {
                $online = true;
            }
        } else {
            $online = ($lastHeartbeatTs > 0 && ($now - $lastHeartbeatTs) <= $timeout);
        }

        if (!$online) {
            return ['code' => 0, 'msg' => '设备离线', 'data' => null];
        }

        return ['code' => 1, 'msg' => '设备状态正常', 'data' => $device];
    }
}