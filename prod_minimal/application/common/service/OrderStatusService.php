<?php

namespace app\common\service;

use think\Db;
use think\Log;
use app\common\library\IpLocationService;

/**
 * 订单状态管理服务
 * 统一管理订单状态流转，确保状态一致性
 */
class OrderStatusService
{
    // 订单状态定义
    const ORDER_STATUS_PENDING = 0;      // 待处理
    const ORDER_STATUS_PROCESSING = 1;   // 处理中
    const ORDER_STATUS_COMPLETED = 2;    // 已完成
    const ORDER_STATUS_CANCELLED = 3;    // 已取消
    const ORDER_STATUS_REFUNDED = 4;     // 已退款

    // 支付状态定义
    const PAY_STATUS_PENDING = 'pending';     // 待支付
    const PAY_STATUS_PAID = 'paid';          // 已支付
    const PAY_STATUS_CANCELLED = 'cancelled'; // 已取消
    const PAY_STATUS_REFUNDED = 'refunded';  // 已退款

    // 核销状态定义
    const VERIFICATION_STATUS_PENDING = 0;    // 未核销
    const VERIFICATION_STATUS_VERIFIED = 1;   // 已核销

    /**
     * 获取订单状态文本映射
     */
    public static function getOrderStatusText($status)
    {
        $statusMap = [
            self::ORDER_STATUS_PENDING => '待处理',
            self::ORDER_STATUS_PROCESSING => '处理中',
            self::ORDER_STATUS_COMPLETED => '已完成',
            self::ORDER_STATUS_CANCELLED => '已取消',
            self::ORDER_STATUS_REFUNDED => '已退款'
        ];
        return $statusMap[$status] ?? '未知状态';
    }

    /**
     * 获取支付状态文本映射
     */
    public static function getPayStatusText($status)
    {
        $statusMap = [
            self::PAY_STATUS_PENDING => '待支付',
            self::PAY_STATUS_PAID => '已支付',
            self::PAY_STATUS_CANCELLED => '已取消',
            self::PAY_STATUS_REFUNDED => '已退款'
        ];
        return $statusMap[$status] ?? '未知状态';
    }

    /**
     * 计算订单的实际显示状态
     * 解决状态不一致问题
     */
    public static function getActualOrderStatus($order)
    {
        $orderStatus = (int)$order['order_status'];
        $payStatus = $order['pay_status'];
        $prizeId = (int)($order['prize_id'] ?? 0);
        $verificationStatus = (int)($order['verification_status'] ?? 0);

        // 如果有中奖信息但订单状态是已取消，需要修正
        if ($prizeId > 0 && $orderStatus == self::ORDER_STATUS_CANCELLED) {
            // 根据核销状态返回正确状态
            return $verificationStatus == self::VERIFICATION_STATUS_VERIFIED 
                ? self::ORDER_STATUS_COMPLETED 
                : self::ORDER_STATUS_PROCESSING;
        }

        // 如果支付状态是已退款，订单状态应该是已退款
        if ($payStatus == self::PAY_STATUS_REFUNDED) {
            return self::ORDER_STATUS_REFUNDED;
        }

        // 如果支付状态是已取消，订单状态应该是已取消
        if ($payStatus == self::PAY_STATUS_CANCELLED) {
            return self::ORDER_STATUS_CANCELLED;
        }

        // 修正：未核销的订单不应显示为“已完成”，应为“处理中”
        if ($orderStatus == self::ORDER_STATUS_COMPLETED && $verificationStatus != self::VERIFICATION_STATUS_VERIFIED) {
            return self::ORDER_STATUS_PROCESSING;
        }

        return $orderStatus;
    }

    /**
     * 更新订单状态
     * 统一的状态更新接口，包含状态验证和日志记录
     */
    public static function updateOrderStatus($orderId, $newOrderStatus, $newPayStatus = null, $reason = '', $extraData = [])
    {
        Db::startTrans();
        try {
            // 查询当前订单信息
            $order = Db::name('order')->where('id', $orderId)->find();
            if (!$order) {
                throw new \Exception("订单不存在: {$orderId}");
            }

            $oldOrderStatus = $order['order_status'];
            $oldPayStatus = $order['pay_status'];

            // 验证状态转换是否合法
            if (!self::isValidStatusTransition($oldOrderStatus, $oldPayStatus, $newOrderStatus, $newPayStatus)) {
                throw new \Exception("非法的状态转换: {$oldOrderStatus}->{$newOrderStatus}, {$oldPayStatus}->" . ($newPayStatus ?? $oldPayStatus));
            }

            // 准备更新数据
            $updateData = [
                'order_status' => $newOrderStatus,
                'updatetime' => time()
            ];

            if ($newPayStatus !== null) {
                $updateData['pay_status'] = $newPayStatus;
            }

            // 合并额外数据（仅合并真实存在的表字段，避免因环境差异导致更新失败）
            if (!empty($extraData)) {
                try {
                    // 获取当前表字段集合（已自动带前缀，例如fa_order）
                    $fields = Db::name('order')->getTableFields();
                } catch (\Throwable $e) {
                    $fields = [];
                }

                if (!empty($fields)) {
                    // 仅保留在表结构中存在的键
                    $extraData = array_intersect_key($extraData, array_flip($fields));
                } else {
                    // 获取字段失败时，谨慎起见不合并额外字段，避免出现“fields not exists”
                    $extraData = [];
                }

                if (!empty($extraData)) {
                    $updateData = array_merge($updateData, $extraData);
                }
            }

            // 更新订单状态
            Db::name('order')->where('id', $orderId)->update($updateData);

            // 记录状态变更日志
            self::logStatusChange($orderId, $oldOrderStatus, $newOrderStatus, $oldPayStatus, $newPayStatus, $reason);

            Db::commit();
            
            Log::info("订单状态更新成功: 订单ID={$orderId}, 状态变更={$oldOrderStatus}->{$newOrderStatus}, 支付状态变更={$oldPayStatus}->" . ($newPayStatus ?? $oldPayStatus));
            
            // 在支付成功后兜底分配奖品（100%中奖模式）
            try {
                if (($newPayStatus ?? $oldPayStatus) === self::PAY_STATUS_PAID) {
                    self::assignFallbackPrizeIfNeeded($orderId);
                }
            } catch (\Throwable $e) {
                Log::error('支付成功后奖品兜底分配失败: ' . $e->getMessage());
            }
            
            return ['success' => true, 'message' => '状态更新成功'];

        } catch (\Exception $e) {
            Db::rollback();
            Log::error("订单状态更新失败: " . $e->getMessage());
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * 支付成功后为缺少奖品的订单进行兜底分配（100%中奖模式）
     */
    private static function assignFallbackPrizeIfNeeded($orderPrimaryId)
    {
        // 是否启用“必中奖”模式（默认关闭）。当关闭时，不进行支付后的兜底奖品分配。
        // 支持 .env 或环境变量：LOTTERY_ALWAYS_WIN=true|false；也兼容 ThinkPHP 前缀 PHP_LOTTERY_ALWAYS_WIN
        $alwaysWinRaw = '';
        try {
            $alwaysWinRaw = getenv('LOTTERY_ALWAYS_WIN');
        } catch (\Throwable $e) {
            // 忽略
        }
        if ($alwaysWinRaw === false || $alwaysWinRaw === '' || $alwaysWinRaw === null) {
            $alwaysWinRaw = getenv('PHP_LOTTERY_ALWAYS_WIN');
        }
        if ($alwaysWinRaw === false || $alwaysWinRaw === '' || $alwaysWinRaw === null) {
            // 兼容 ThinkPHP Env::get（.env 分区：lottery.always_win=true）
            if (class_exists('\\think\\Env')) {
                try {
                    $val = \think\Env::get('lottery.always_win', false);
                    $alwaysWinRaw = is_bool($val) ? ($val ? 'true' : 'false') : (string)$val;
                } catch (\Throwable $e) {
                    // 忽略
                }
            }
        }
        $alwaysWinRaw = strtolower((string)($alwaysWinRaw !== false && $alwaysWinRaw !== null ? $alwaysWinRaw : 'false'));
        $alwaysWin = in_array($alwaysWinRaw, ['1', 'true', 'yes', 'on']);
        if (!$alwaysWin) {
            // 未开启必中奖模式，直接跳过兜底分配
            return;
        }

        // 重新读取订单，避免使用事务中的旧数据
        $order = Db::name('order')->where('id', $orderPrimaryId)->find();
        if (!$order) { return; }

        // 仅在已支付、未核销、未分配奖品时执行
        if (($order['pay_status'] ?? '') !== self::PAY_STATUS_PAID) { return; }
        $prizeId = intval($order['prize_id'] ?? 0);
        if ($prizeId > 0) { return; }

        $configId = intval($order['config_id'] ?? 0);
        if ($configId <= 0) { return; }

        // 读取分润配置中的奖品列表
        $config = Db::name('profit_config')->where('id', $configId)->find();
        if (!$config || empty($config['config_data'])) { return; }

        $configData = json_decode($config['config_data'], true);
        if (!is_array($configData) || !isset($configData['prizes'])) { return; }

        $candidates = [];
        foreach (['merchant', 'supplier'] as $type) {
            if (isset($configData['prizes'][$type]['data']) && is_array($configData['prizes'][$type]['data'])) {
                foreach ($configData['prizes'][$type]['data'] as $p) {
                    $pid = intval($p['id'] ?? 0);
                    if ($pid > 0) {
                        $candidates[] = [
                            'id' => $pid,
                            'weight' => floatval($p['weight'] ?? 0),
                        ];
                    }
                }
            }
        }
        if (empty($candidates)) { return; }

        // 根据权重排序（降序），无权重的排在后面
        usort($candidates, function($a, $b) {
            return ($b['weight'] <=> $a['weight']);
        });

        // 选择首个库存充足且启用的奖品
        $chosen = null;
        foreach ($candidates as $cand) {
            $prize = Db::name('prize')
                ->where('id', $cand['id'])
                ->field('id, prize_name, stock_quantity, status')
                ->find();
            if ($prize && intval($prize['status']) == 1 && intval($prize['stock_quantity']) >= 0) { // 不在此处扣库存，避免与设备端重复
                $chosen = $prize;
                break;
            }
        }
        if (!$chosen) { return; }

        // 写入订单的奖品信息（不扣库存，由设备端扣减）
        Db::name('order')->where('id', $orderPrimaryId)->update([
            'prize_id' => intval($chosen['id']),
            'prize_name' => $chosen['prize_name'] ?? '',
            'updatetime' => time(),
        ]);

        Log::info("订单{$order['order_id']} 奖品兜底分配: prize_id={$chosen['id']}, prize_name=" . ($chosen['prize_name'] ?? ''));
    }

    /**
     * 抽奖未中奖后的状态更新（显式清空奖品信息）
     */
    public static function handleLotteryNoWin($orderId)
    {
        $extraData = [
            'prize_id' => 0,
            'prize_name' => ''
        ];

        return self::updateOrderStatus(
            $orderId,
            self::ORDER_STATUS_PROCESSING,
            null,
            '抽奖未中奖',
            $extraData
        );
    }

    /**
     * 验证状态转换是否合法
     */
    private static function isValidStatusTransition($oldOrderStatus, $oldPayStatus, $newOrderStatus, $newPayStatus)
    {
        // 基本规则：已完成的订单不能回退到处理中
        if ($oldOrderStatus == self::ORDER_STATUS_COMPLETED && $newOrderStatus == self::ORDER_STATUS_PROCESSING) {
            return false;
        }

        // 已退款的订单不能变更为其他状态
        if ($oldOrderStatus == self::ORDER_STATUS_REFUNDED && $newOrderStatus != self::ORDER_STATUS_REFUNDED) {
            return false;
        }

        // 支付状态验证
        if ($newPayStatus !== null) {
            // 已退款的支付状态不能变更
            if ($oldPayStatus == self::PAY_STATUS_REFUNDED && $newPayStatus != self::PAY_STATUS_REFUNDED) {
                return false;
            }
        }

        return true;
    }

    /**
     * 记录状态变更日志
     */
    private static function logStatusChange($orderId, $oldOrderStatus, $newOrderStatus, $oldPayStatus, $newPayStatus, $reason)
    {
        try {
            $logData = [
                'order_id' => $orderId,
                'old_order_status' => $oldOrderStatus,
                'new_order_status' => $newOrderStatus,
                'old_pay_status' => $oldPayStatus,
                'new_pay_status' => $newPayStatus ?? $oldPayStatus,
                'reason' => $reason,
                'operator_id' => 0, // 系统操作
                'operator_name' => 'system',
                'operator_type' => 'system',
                'ip_address' => request()->ip() ?? '',
                'user_agent' => request()->header('user-agent') ?? '',
                'createtime' => time()
            ];

            // 检查日志表是否存在（本地环境可能未创建该表）
            $connection = Db::connect();
            $prefix = $connection->getConfig('prefix') ?: '';
            $fullTableName = $prefix . 'order_status_log';
            $exists = false;
            try {
                $res = Db::query("SHOW TABLES LIKE '" . $fullTableName . "'");
                $exists = !empty($res);
            } catch (\Exception $e) {
                $exists = false;
            }

            if (!$exists) {
                // 表不存在时跳过记录，避免因日志失败导致事务回滚
                Log::info("order_status_log表不存在，跳过状态变更日志: 订单ID={$orderId}");
                return;
            }

            // 动态过滤不存在的列，避免因表结构不一致导致插入失败
            try {
                $columns = Db::query("SHOW COLUMNS FROM `" . $fullTableName . "`");
                $columnNames = array_map(function($c){ return $c['Field'] ?? ''; }, $columns);
                $filtered = [];
                foreach ($logData as $k => $v) {
                    if (in_array($k, $columnNames)) { $filtered[$k] = $v; }
                }
                Db::name('order_status_log')->insert($filtered);
            } catch (\Exception $e) {
                // 若获取列失败，降级直接尝试插入原数据
                Db::name('order_status_log')->insert($logData);
            }
        } catch (\Throwable $e) {
            // 日志记录失败不影响主流程
            Log::error('记录订单状态变更日志失败: ' . $e->getMessage());
        }
    }

    /**
     * 批量更新订单状态
     * 用于批量处理订单状态变更
     */
    public static function batchUpdateOrderStatus($orderIds, $newOrderStatus, $newPayStatus = null, $reason = '')
    {
        if (empty($orderIds) || !is_array($orderIds)) {
            return ['success' => false, 'message' => '订单ID列表不能为空'];
        }

        $successCount = 0;
        $failedOrders = [];

        foreach ($orderIds as $orderId) {
            $result = self::updateOrderStatus($orderId, $newOrderStatus, $newPayStatus, $reason);
            if ($result['success']) {
                $successCount++;
            } else {
                $failedOrders[] = ['order_id' => $orderId, 'error' => $result['message']];
            }
        }

        return [
            'success' => true,
            'message' => "批量更新完成，成功：{$successCount}，失败：" . count($failedOrders),
            'success_count' => $successCount,
            'failed_orders' => $failedOrders
        ];
    }

    /**
     * 获取订单状态统计
     */
    public static function getOrderStatusStatistics($startTime = null, $endTime = null)
    {
        $where = [];
        if ($startTime) {
            $where[] = ['createtime', '>=', $startTime];
        }
        if ($endTime) {
            $where[] = ['createtime', '<=', $endTime];
        }

        $statistics = Db::name('order')
            ->where($where)
            ->field('order_status, pay_status, count(*) as count')
            ->group('order_status, pay_status')
            ->select();

        $result = [
            'total' => 0,
            'by_order_status' => [],
            'by_pay_status' => [],
            'details' => []
        ];

        foreach ($statistics as $stat) {
            $result['total'] += $stat['count'];
            
            // 按订单状态统计
            $orderStatusText = self::getOrderStatusText($stat['order_status']);
            if (!isset($result['by_order_status'][$orderStatusText])) {
                $result['by_order_status'][$orderStatusText] = 0;
            }
            $result['by_order_status'][$orderStatusText] += $stat['count'];

            // 按支付状态统计
            $payStatusText = self::getPayStatusText($stat['pay_status']);
            if (!isset($result['by_pay_status'][$payStatusText])) {
                $result['by_pay_status'][$payStatusText] = 0;
            }
            $result['by_pay_status'][$payStatusText] += $stat['count'];

            // 详细统计
            $result['details'][] = [
                'order_status' => $stat['order_status'],
                'order_status_text' => $orderStatusText,
                'pay_status' => $stat['pay_status'],
                'pay_status_text' => $payStatusText,
                'count' => $stat['count']
            ];
        }

        return $result;
    }

    /**
     * 检查并修复状态不一致的订单
     */
    public static function fixInconsistentOrders($limit = 100)
    {
        // 查找状态不一致的订单
        $inconsistentOrders = Db::name('order')
            ->where(function($query) {
                // 有奖品但状态是已取消的订单
                $query->whereOr([
                    ['prize_id', '>', 0],
                    ['order_status', '=', self::ORDER_STATUS_CANCELLED]
                ]);
                // 支付状态是已退款但订单状态不是已退款
                $query->whereOr([
                    ['pay_status', '=', self::PAY_STATUS_REFUNDED],
                    ['order_status', '<>', self::ORDER_STATUS_REFUNDED]
                ]);
                // 支付状态是已取消但订单状态不是已取消
                $query->whereOr([
                    ['pay_status', '=', self::PAY_STATUS_CANCELLED],
                    ['order_status', '<>', self::ORDER_STATUS_CANCELLED]
                ]);
            })
            ->limit($limit)
            ->select();

        $fixedCount = 0;
        $errors = [];

        foreach ($inconsistentOrders as $order) {
            try {
                $correctStatus = self::getActualOrderStatus($order);
                if ($correctStatus != $order['order_status']) {
                    $result = self::updateOrderStatus(
                        $order['id'], 
                        $correctStatus, 
                        null, 
                        '系统自动修复状态不一致'
                    );
                    
                    if ($result['success']) {
                        $fixedCount++;
                    } else {
                        $errors[] = "订单{$order['id']}修复失败: " . $result['message'];
                    }
                }
            } catch (\Exception $e) {
                $errors[] = "订单{$order['id']}修复异常: " . $e->getMessage();
            }
        }

        return [
            'success' => true,
            'message' => "状态修复完成，修复数量：{$fixedCount}",
            'fixed_count' => $fixedCount,
            'errors' => $errors
        ];
    }

    /**
     * 获取订单状态变更历史
     */
    public static function getOrderStatusHistory($orderId)
    {
        $history = Db::name('order_status_log')
            ->where('order_id', $orderId)
            ->order('createtime desc')
            ->select();

        foreach ($history as &$record) {
            $record['old_order_status_text'] = self::getOrderStatusText($record['old_order_status']);
            $record['new_order_status_text'] = self::getOrderStatusText($record['new_order_status']);
            $record['old_pay_status_text'] = self::getPayStatusText($record['old_pay_status']);
            $record['new_pay_status_text'] = self::getPayStatusText($record['new_pay_status']);
            $record['createtime_text'] = date('Y-m-d H:i:s', $record['createtime']);
            // 解析并附加 IP 归属地
            $record['ip_location'] = !empty($record['ip_address']) ? IpLocationService::resolve($record['ip_address']) : '';
        }

        return $history;
    }

    /**
     * 支付成功后的状态更新
     */
    public static function handlePaymentSuccess($orderId, $transactionId = '')
    {
        // 读取当前订单，避免已完成订单被错误回退到“处理中”
        $order = Db::name('order')->where('id', $orderId)->find();
        if (!$order) {
            return ['success' => false, 'message' => '订单不存在'];
        }

        $newOrderStatus = ($order['order_status'] == self::ORDER_STATUS_COMPLETED)
            ? self::ORDER_STATUS_COMPLETED
            : self::ORDER_STATUS_PROCESSING;

        $extraData = [];
        if ($transactionId) {
            $extraData['wx_transaction_id'] = $transactionId;
            $extraData['paid_time'] = time();
        }

        return self::updateOrderStatus(
            $orderId,
            $newOrderStatus,
            self::PAY_STATUS_PAID,
            '支付成功',
            $extraData
        );
    }

    /**
     * 抽奖完成后的状态更新
     */
    public static function handleLotteryComplete($orderId, $prizeId = 0, $prizeName = '')
    {
        $extraData = [];
        if ($prizeId > 0) {
            $extraData['prize_id'] = $prizeId;
            $extraData['prize_name'] = $prizeName;
        }

        // 抽奖结果生成后，应进入“处理中”，等待核销或退款
        return self::updateOrderStatus(
            $orderId, 
            self::ORDER_STATUS_PROCESSING, 
            null, 
            $prizeId > 0 ? '抽奖中奖' : '抽奖未中奖',
            $extraData
        );
    }

    /**
     * 核销完成后的状态更新
     */
    public static function handleVerificationComplete($orderId)
    {
        $extraData = [
            'verification_status' => self::VERIFICATION_STATUS_VERIFIED,
            'verification_time' => time()
        ];

        return self::updateOrderStatus(
            $orderId, 
            self::ORDER_STATUS_COMPLETED, 
            null, 
            '奖品核销',
            $extraData
        );
    }

    /**
     * 退款处理
     */
    public static function handleRefund($orderId, $refundId = '')
    {
        $extraData = [];
        if ($refundId) {
            $extraData['refund_id'] = $refundId;
            $extraData['refund_time'] = time();
        }

        return self::updateOrderStatus(
            $orderId, 
            self::ORDER_STATUS_REFUNDED, 
            self::PAY_STATUS_REFUNDED, 
            '订单退款',
            $extraData
        );
    }

    /**
     * 取消订单
     */
    public static function handleCancel($orderId, $reason = '')
    {
        return self::updateOrderStatus(
            $orderId, 
            self::ORDER_STATUS_CANCELLED, 
            self::PAY_STATUS_CANCELLED, 
            $reason ?: '订单取消'
        );
    }
}