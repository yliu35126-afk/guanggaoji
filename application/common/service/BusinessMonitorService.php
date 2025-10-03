<?php

namespace app\common\service;

use think\Db;
use think\Log;

/**
 * 业务监控服务
 * 监控订单状态异常、库存不足、支付失败等关键业务指标
 */
class BusinessMonitorService
{
    // 监控类型常量
    const MONITOR_ORDER_STATUS_ABNORMAL = 'order_status_abnormal';
    const MONITOR_STOCK_INSUFFICIENT = 'stock_insufficient';
    const MONITOR_PAYMENT_FAILED = 'payment_failed';
    const MONITOR_DEVICE_OFFLINE = 'device_offline';
    const MONITOR_LOTTERY_TIMEOUT = 'lottery_timeout';
    const MONITOR_VERIFICATION_OVERDUE = 'verification_overdue';
    
    // 告警级别
    const LEVEL_INFO = 'info';
    const LEVEL_WARNING = 'warning';
    const LEVEL_ERROR = 'error';
    const LEVEL_CRITICAL = 'critical';
    
    /**
     * 记录监控事件
     */
    public static function recordEvent($type, $level, $title, $content, $relatedId = 0, $deviceId = '')
    {
        try {
            // 设备ID统一：business_monitor_log.device_id 为整型，需将设备码映射为设备内部ID
            $numericDeviceId = 0;
            if (!empty($deviceId)) {
                if (is_numeric($deviceId)) {
                    $numericDeviceId = intval($deviceId);
                } else {
                    try {
                        $dev = Db::name('device')
                            ->whereOr(['device_id' => $deviceId, 'device_code' => $deviceId])
                            ->field('id')
                            ->find();
                        if ($dev) {
                            $numericDeviceId = intval($dev['id']);
                        }
                    } catch (\Throwable $e2) {
                        // 映射失败不阻断主流程
                    }
                }
            }
            
            $data = [
                'type' => $type,
                'level' => $level,
                'title' => $title,
                'content' => $content,
                'related_id' => $relatedId,
                'device_id' => $numericDeviceId,
                'createtime' => time(),
                'status' => 0 // 0-未处理, 1-已处理, 2-已忽略
            ];
            
            Db::name('business_monitor_log')->insert($data);
            
            // 记录到系统日志
            Log::record("业务监控[{$level}]: {$title} - {$content}", $level);
            
            // 如果是严重级别，可以考虑发送通知
            if ($level === self::LEVEL_CRITICAL || $level === self::LEVEL_ERROR) {
                self::sendAlert($type, $level, $title, $content);
            }
            
            return true;
        } catch (\Exception $e) {
            Log::error('记录监控事件失败: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 检查订单状态异常
     */
    public static function checkOrderStatusAbnormal()
    {
        try {
            // 检查支付成功但长时间未处理的订单（超过30分钟）
            $abnormalOrders = Db::name('order')
                ->where('pay_status', 'paid')
                ->where('order_status', 0)
                ->where('createtime', '<', time() - 1800) // 30分钟前
                ->field('id,order_id,device_id,createtime')
                ->select();
            
            foreach ($abnormalOrders as $order) {
                $minutes = floor((time() - $order['createtime']) / 60);
                self::recordEvent(
                    self::MONITOR_ORDER_STATUS_ABNORMAL,
                    self::LEVEL_WARNING,
                    '订单处理超时',
                    "订单 {$order['order_id']} 支付成功后 {$minutes} 分钟未处理",
                    $order['id'],
                    $order['device_id']
                );
            }
            
            // 检查有中奖信息但状态异常的订单
            $inconsistentOrders = Db::name('order')
                ->where('prize_id', '>', 0)
                ->where('order_status', 3) // 已取消
                ->where('verification_status', 0) // 未核销
                ->field('id,order_id,device_id,prize_id')
                ->select();
            
            foreach ($inconsistentOrders as $order) {
                self::recordEvent(
                    self::MONITOR_ORDER_STATUS_ABNORMAL,
                    self::LEVEL_ERROR,
                    '订单状态不一致',
                    "订单 {$order['order_id']} 已中奖但状态为已取消",
                    $order['id'],
                    $order['device_id']
                );
            }
            
            return count($abnormalOrders) + count($inconsistentOrders);
        } catch (\Exception $e) {
            Log::error('检查订单状态异常失败: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * 检查库存不足
     */
    public static function checkStockInsufficient()
    {
        try {
            // 检查库存不足的奖品（库存小于等于5）
            $lowStockPrizes = Db::name('prize')
                ->where('stock_quantity', '<=', 5)
                ->where('stock_quantity', '>', 0)
                ->where('status', 1) // 启用状态
                ->field('id,name,stock_quantity')
                ->select();
            
            foreach ($lowStockPrizes as $prize) {
                $level = $prize['stock_quantity'] <= 2 ? self::LEVEL_ERROR : self::LEVEL_WARNING;
                self::recordEvent(
                    self::MONITOR_STOCK_INSUFFICIENT,
                    $level,
                    '奖品库存不足',
                    "奖品 {$prize['name']} 库存仅剩 {$prize['stock_quantity']} 个",
                    $prize['id']
                );
            }
            
            // 检查库存为0的奖品
            $outOfStockPrizes = Db::name('prize')
                ->where('stock_quantity', 0)
                ->where('status', 1) // 启用状态
                ->field('id,name')
                ->select();
            
            foreach ($outOfStockPrizes as $prize) {
                self::recordEvent(
                    self::MONITOR_STOCK_INSUFFICIENT,
                    self::LEVEL_CRITICAL,
                    '奖品库存耗尽',
                    "奖品 {$prize['name']} 库存已耗尽，建议及时补充或下架",
                    $prize['id']
                );
            }
            
            return count($lowStockPrizes) + count($outOfStockPrizes);
        } catch (\Exception $e) {
            Log::error('检查库存不足失败: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * 检查支付失败
     */
    public static function checkPaymentFailed()
    {
        try {
            // 检查最近1小时内支付失败的订单数量
            $failedPayments = Db::name('order')
                ->where('pay_status', 'cancelled')
                ->where('createtime', '>', time() - 3600) // 1小时内
                ->count();
            
            if ($failedPayments > 10) { // 1小时内超过10个支付失败
                self::recordEvent(
                    self::MONITOR_PAYMENT_FAILED,
                    self::LEVEL_WARNING,
                    '支付失败率过高',
                    "最近1小时内有 {$failedPayments} 个订单支付失败，请检查支付系统"
                );
            }
            
            // 检查长时间待支付的订单（超过1小时）
            $pendingPayments = Db::name('order')
                ->where('pay_status', 'pending')
                ->where('createtime', '<', time() - 3600) // 1小时前
                ->count();
            
            if ($pendingPayments > 20) { // 超过20个长时间待支付
                self::recordEvent(
                    self::MONITOR_PAYMENT_FAILED,
                    self::LEVEL_INFO,
                    '待支付订单积压',
                    "有 {$pendingPayments} 个订单超过1小时未支付"
                );
            }
            
            return $failedPayments;
        } catch (\Exception $e) {
            Log::error('检查支付失败失败: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * 检查设备离线
     */
    public static function checkDeviceOffline()
    {
        try {
            // 检查离线设备
            $offlineDevices = Db::name('device')
                ->where('is_online', 0)
                ->where('status', 1) // 启用状态
                ->field('id,device_id,name,last_online_time')
                ->select();
            
            foreach ($offlineDevices as $device) {
                $hours = floor((time() - $device['last_online_time']) / 3600);
                $level = $hours > 24 ? self::LEVEL_ERROR : self::LEVEL_WARNING;
                
                self::recordEvent(
                    self::MONITOR_DEVICE_OFFLINE,
                    $level,
                    '设备离线',
                    "设备 {$device['name']}({$device['device_id']}) 已离线 {$hours} 小时",
                    $device['id'],
                    $device['device_id']
                );
            }
            
            return count($offlineDevices);
        } catch (\Exception $e) {
            Log::error('检查设备离线失败: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * 检查抽奖超时
     */
    public static function checkLotteryTimeout()
    {
        try {
            // 检查抽奖超时的订单（支付成功后超过10分钟未完成抽奖）
            $timeoutOrders = Db::name('order')
                ->where('pay_status', 'paid')
                ->where('order_status', 1) // 已处理但未完成
                ->where('prize_id', 0) // 未中奖
                ->where('updatetime', '<', time() - 600) // 10分钟前
                ->field('id,order_id,device_id,updatetime')
                ->select();
            
            foreach ($timeoutOrders as $order) {
                $minutes = floor((time() - $order['updatetime']) / 60);
                self::recordEvent(
                    self::MONITOR_LOTTERY_TIMEOUT,
                    self::LEVEL_WARNING,
                    '抽奖超时',
                    "订单 {$order['order_id']} 抽奖超时 {$minutes} 分钟",
                    $order['id'],
                    $order['device_id']
                );
            }
            
            return count($timeoutOrders);
        } catch (\Exception $e) {
            Log::error('检查抽奖超时失败: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * 检查核销过期
     */
    public static function checkVerificationOverdue()
    {
        try {
            // 检查中奖后超过7天未核销的订单
            $overdueOrders = Db::name('order')
                ->where('prize_id', '>', 0)
                ->where('verification_status', 0) // 未核销
                ->where('updatetime', '<', time() - 7 * 24 * 3600) // 7天前
                ->field('id,order_id,prize_id,updatetime')
                ->select();
            
            foreach ($overdueOrders as $order) {
                $days = floor((time() - $order['updatetime']) / (24 * 3600));
                self::recordEvent(
                    self::MONITOR_VERIFICATION_OVERDUE,
                    self::LEVEL_INFO,
                    '核销过期',
                    "订单 {$order['order_id']} 中奖后 {$days} 天未核销",
                    $order['id']
                );
            }
            
            return count($overdueOrders);
        } catch (\Exception $e) {
            Log::error('检查核销过期失败: ' . $e->getMessage());
            return 0;
        }
    }
    
    /**
     * 执行全面监控检查
     */
    public static function runFullMonitoring()
    {
        $results = [
            'order_abnormal' => self::checkOrderStatusAbnormal(),
            'stock_insufficient' => self::checkStockInsufficient(),
            'payment_failed' => self::checkPaymentFailed(),
            'device_offline' => self::checkDeviceOffline(),
            'lottery_timeout' => self::checkLotteryTimeout(),
            'verification_overdue' => self::checkVerificationOverdue(),
        ];
        
        $totalIssues = array_sum($results);
        
        Log::info('业务监控检查完成', $results);
        
        return [
            'success' => true,
            'total_issues' => $totalIssues,
            'details' => $results,
            'check_time' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * 获取监控统计
     */
    public static function getMonitoringStats($startTime = null, $endTime = null)
    {
        try {
            $startTime = $startTime ?: (time() - 24 * 3600); // 默认24小时
            $endTime = $endTime ?: time();
            
            $stats = Db::name('business_monitor_log')
                ->where('createtime', 'between', [$startTime, $endTime])
                ->field('type, level, count(*) as count')
                ->group('type, level')
                ->select();
            
            $summary = [];
            foreach ($stats as $stat) {
                if (!isset($summary[$stat['type']])) {
                    $summary[$stat['type']] = [];
                }
                $summary[$stat['type']][$stat['level']] = $stat['count'];
            }
            
            return $summary;
        } catch (\Exception $e) {
            Log::error('获取监控统计失败: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 发送告警通知（可扩展为邮件、短信、钉钉等）
     */
    private static function sendAlert($type, $level, $title, $content)
    {
        // 这里可以实现具体的告警通知逻辑
        // 比如发送邮件、短信、钉钉消息等
        Log::record("告警通知[{$level}]: {$title} - {$content}", 'alert');
    }
    
    /**
     * 标记监控事件为已处理
     */
    public static function markAsHandled($id, $remark = '')
    {
        try {
            return Db::name('business_monitor_log')
                ->where('id', $id)
                ->update([
                    'status' => 1,
                    'handle_remark' => $remark,
                    'handle_time' => time()
                ]);
        } catch (\Exception $e) {
            Log::error('标记监控事件失败: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 获取未处理的监控事件
     */
    public static function getUnhandledEvents($limit = 50)
    {
        try {
            return Db::name('business_monitor_log')
                ->where('status', 0)
                ->order('createtime desc')
                ->limit($limit)
                ->select();
        } catch (\Exception $e) {
            Log::error('获取未处理监控事件失败: ' . $e->getMessage());
            return [];
        }
    }
}