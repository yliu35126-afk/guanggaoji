<?php

namespace app\common\library;

use think\Db;
use think\Exception;

/**
 * 数据报表服务类
 * 提供订单统计、中奖率分析、设备使用情况等报表功能
 */
class ReportService
{
    /**
     * 获取订单统计报表
     * @param array $params 查询参数
     * @return array
     */
    public static function getOrderStats($params = [])
    {
        try {
            // 尝试从缓存获取数据
            $cached = CacheService::getOrderStats($params);
            if ($cached !== null) {
                return $cached;
            }
            
            $startDate = $params['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $endDate = $params['end_date'] ?? date('Y-m-d');
            $deviceId = $params['device_id'] ?? null;
            
            $where = [];
            $where[] = ['createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')]];
            
            if ($deviceId) {
                $where[] = ['device_id', '=', $deviceId];
            }
            
            // 基础统计
            $totalOrders = Db::name('order')->where($where)->count();
            $totalAmount = Db::name('order')->where($where)->sum('order_amount');
            $paidOrders = Db::name('order')->where($where)->where('pay_status', 'paid')->count();
            $paidAmount = Db::name('order')->where($where)->where('pay_status', 'paid')->sum('order_amount');
            
            // 中奖统计
            $prizeOrders = Db::name('order')->where($where)->where('prize_id', '>', 0)->count();
            $prizeAmount = Db::name('order')->where($where)->where('prize_id', '>', 0)->sum('order_amount');
            
            // 按日期分组统计
            $dailyStats = Db::name('order')
                ->field('DATE(FROM_UNIXTIME(createtime)) as date, COUNT(*) as order_count, SUM(order_amount) as total_amount, COUNT(CASE WHEN prize_id > 0 THEN 1 END) as prize_count')
                ->where($where)
                ->group('DATE(FROM_UNIXTIME(createtime))')
                ->order('date ASC')
                ->select();
            
            // 按支付状态统计
            $payStatusStats = Db::name('order')
                ->field('pay_status, COUNT(*) as count, SUM(order_amount) as amount')
                ->where($where)
                ->group('pay_status')
                ->select();
            
            return [
                'summary' => [
                    'total_orders' => $totalOrders,
                    'total_amount' => round($totalAmount, 2),
                    'paid_orders' => $paidOrders,
                    'paid_amount' => round($paidAmount, 2),
                    'prize_orders' => $prizeOrders,
                    'prize_amount' => round($prizeAmount, 2),
                    'prize_rate' => $totalOrders > 0 ? round($prizeOrders / $totalOrders * 100, 2) : 0,
                    'payment_rate' => $totalOrders > 0 ? round($paidOrders / $totalOrders * 100, 2) : 0
                ],
                'daily_stats' => $dailyStats,
                'pay_status_stats' => $payStatusStats
            ];
            
            // 缓存结果数据
            CacheService::set(CacheService::KEY_ORDER_STATS . md5(serialize($params)), $result, CacheService::CACHE_TIME_SHORT);
            
            return $result;
        } catch (Exception $e) {
            throw new Exception('获取订单统计失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 获取中奖率分析报表
     * @param array $params 查询参数
     * @return array
     */
    public static function getPrizeAnalysis($params = [])
    {
        try {
            // 尝试从缓存获取数据
            $cacheKey = 'prize_analysis:' . md5(serialize($params));
            $cached = CacheService::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
            
            $startDate = $params['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $endDate = $params['end_date'] ?? date('Y-m-d');
            $deviceId = $params['device_id'] ?? null;
            
            $where = [];
            $where[] = ['o.createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')]];
            
            if ($deviceId) {
                $where[] = ['o.device_id', '=', $deviceId];
            }
            
            // 按奖品分组统计
            $prizeStats = Db::name('order')
                ->alias('o')
                ->join('prize p', 'o.prize_id = p.id', 'LEFT')
                ->field('p.id as prize_id, p.name as prize_name, p.type as prize_type, COUNT(*) as win_count, SUM(o.order_amount) as win_amount')
                ->where($where)
                ->where('o.prize_id', '>', 0)
                ->group('p.id')
                ->order('win_count DESC')
                ->select();
            
            // 按设备统计中奖率
            $devicePrizeStats = Db::name('order')
                ->alias('o')
                ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                ->field('d.device_id, d.name as device_name, COUNT(*) as total_orders, COUNT(CASE WHEN o.prize_id > 0 THEN 1 END) as prize_orders')
                ->where($where)
                ->group('d.device_id')
                ->select();
            
            // 计算设备中奖率
            foreach ($devicePrizeStats as &$stat) {
                $stat['prize_rate'] = $stat['total_orders'] > 0 ? round($stat['prize_orders'] / $stat['total_orders'] * 100, 2) : 0;
            }
            
            // 按时间段统计中奖率
            $hourlyPrizeStats = Db::name('order')
                ->field('HOUR(FROM_UNIXTIME(createtime)) as hour, COUNT(*) as total_orders, COUNT(CASE WHEN prize_id > 0 THEN 1 END) as prize_orders')
                ->where($where)
                ->group('HOUR(FROM_UNIXTIME(createtime))')
                ->order('hour ASC')
                ->select();
            
            // 计算时段中奖率
            foreach ($hourlyPrizeStats as &$stat) {
                $stat['prize_rate'] = $stat['total_orders'] > 0 ? round($stat['prize_orders'] / $stat['total_orders'] * 100, 2) : 0;
            }
            
            $result = [
                'prize_stats' => $prizeStats,
                'device_prize_stats' => $devicePrizeStats,
                'hourly_prize_stats' => $hourlyPrizeStats
            ];
            
            // 缓存结果数据
            CacheService::set($cacheKey, $result, CacheService::CACHE_TIME_SHORT);
            
            return $result;
        } catch (Exception $e) {
            throw new Exception('获取中奖率分析失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 获取设备使用情况报表
     * @param array $params 查询参数
     * @return array
     */
    public static function getDeviceUsageStats($params = [])
    {
        try {
            // 尝试从缓存获取数据
            $cacheKey = 'device_usage:' . md5(serialize($params));
            $cached = CacheService::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
            
            $startDate = $params['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $endDate = $params['end_date'] ?? date('Y-m-d');
            
            $where = [];
            $where[] = ['createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')]];
            
            // 设备基础统计
            $deviceStats = Db::name('device')
                ->alias('d')
                ->join('order o', 'd.device_id = o.device_id', 'LEFT')
                ->field('d.device_id, d.name, d.status, d.location, COUNT(o.id) as order_count, SUM(o.order_amount) as total_amount, MAX(o.createtime) as last_order_time')
                ->where($where)
                ->group('d.device_id')
                ->select();
            
            // 设备在线时长统计（基于心跳记录）
            $deviceOnlineStats = Db::name('device')
                ->field('device_id, name, status, last_access_time, createtime')
                ->select();
            
            foreach ($deviceOnlineStats as &$device) {
                $device['online_status'] = self::getDeviceOnlineStatus($device['last_access_time']);
                $device['last_access_time_formatted'] = $device['last_access_time'] ? date('Y-m-d H:i:s', $device['last_access_time']) : '从未访问';
            }
            
            // 设备收入排行
            $deviceRevenueRank = Db::name('order')
                ->alias('o')
                ->join('device d', 'o.device_id = d.device_id', 'LEFT')
                ->field('d.device_id, d.name as device_name, d.location, COUNT(*) as order_count, SUM(o.order_amount) as revenue')
                ->where($where)
                ->where('o.pay_status', 'paid')
                ->group('d.device_id')
                ->order('revenue DESC')
                ->limit(10)
                ->select();
            
            // 设备故障统计（基于业务监控日志）
            $deviceErrorStats = Db::name('business_monitor_log')
                ->field('device_id, COUNT(*) as error_count')
                ->where('type', 'device_offline')
                ->where('createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')])
                ->group('device_id')
                ->select();
            
            $result = [
                'device_stats' => $deviceStats,
                'device_online_stats' => $deviceOnlineStats,
                'device_revenue_rank' => $deviceRevenueRank,
                'device_error_stats' => $deviceErrorStats
            ];
            
            // 缓存结果数据
            CacheService::set($cacheKey, $result, CacheService::CACHE_TIME_SHORT);
            
            return $result;
        } catch (Exception $e) {
            throw new Exception('获取设备使用情况失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 获取分润统计报表
     * @param array $params 查询参数
     * @return array
     */
    public static function getProfitStats($params = [])
    {
        try {
            // 尝试从缓存获取数据
            $cached = CacheService::getProfitStats($params);
            if ($cached !== null) {
                return $cached;
            }
            
            $startDate = $params['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $endDate = $params['end_date'] ?? date('Y-m-d');
            $deviceId = $params['device_id'] ?? null;
            
            $where = [];
            $where[] = ['createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')]];
            
            if ($deviceId) {
                $where[] = ['device_id', '=', $deviceId];
            }
            
            // 按角色统计分润
            $profitByRole = Db::name('profit_record')
                ->field('profit_role, COUNT(*) as record_count, SUM(profit_amount) as total_profit')
                ->where($where)
                ->group('profit_role')
                ->select();
            
            // 按设备统计分润
            $profitByDevice = Db::name('profit_record')
                ->alias('pr')
                ->join('device d', 'pr.device_id = d.device_id', 'LEFT')
                ->field('d.device_id, d.name as device_name, COUNT(*) as record_count, SUM(pr.profit_amount) as total_profit')
                ->where($where)
                ->group('d.device_id')
                ->order('total_profit DESC')
                ->select();
            
            // 按日期统计分润
            $dailyProfit = Db::name('profit_record')
                ->field('DATE(FROM_UNIXTIME(createtime)) as date, COUNT(*) as record_count, SUM(profit_amount) as total_profit')
                ->where($where)
                ->group('DATE(FROM_UNIXTIME(createtime))')
                ->order('date ASC')
                ->select();
            
            // 分润总览
            $profitSummary = Db::name('profit_record')
                ->field('COUNT(*) as total_records, SUM(profit_amount) as total_profit, AVG(profit_amount) as avg_profit')
                ->where($where)
                ->find();
            
            return [
                'profit_summary' => $profitSummary,
                'profit_by_role' => $profitByRole,
                'profit_by_device' => $profitByDevice,
                'daily_profit' => $dailyProfit
            ];
            
            // 缓存结果数据（使用CacheService的缓存方法）
            CacheService::set(CacheService::KEY_PROFIT_STATS . md5(serialize($params)), $result, CacheService::CACHE_TIME_SHORT);
            
            return $result;
        } catch (Exception $e) {
            throw new Exception('获取分润统计失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 获取设备在线状态
     * @param int $lastAccessTime 最后访问时间
     * @return string
     */
    private static function getDeviceOnlineStatus($lastAccessTime)
    {
        if (!$lastAccessTime) {
            return '离线';
        }
        
        $timeDiff = time() - $lastAccessTime;
        
        if ($timeDiff < 300) { // 5分钟内
            return '在线';
        } elseif ($timeDiff < 1800) { // 30分钟内
            return '不稳定';
        } else {
            return '离线';
        }
    }
    
    /**
     * 获取业务监控统计
     * @param array $params 查询参数
     * @return array
     */
    public static function getMonitorStats($params = [])
    {
        try {
            $startDate = $params['start_date'] ?? date('Y-m-d', strtotime('-7 days'));
            $endDate = $params['end_date'] ?? date('Y-m-d');
            
            $where = [];
            $where[] = ['createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')]];
            
            // 按类型统计监控事件
            $monitorByType = Db::name('business_monitor_log')
                ->field('type, level, COUNT(*) as count')
                ->where($where)
                ->group('type, level')
                ->select();
            
            // 按日期统计监控事件
            $dailyMonitor = Db::name('business_monitor_log')
                ->field('DATE(FROM_UNIXTIME(createtime)) as date, type, level, COUNT(*) as count')
                ->where($where)
                ->group('DATE(FROM_UNIXTIME(createtime)), type, level')
                ->order('date ASC')
                ->select();
            
            // 最近的监控事件
            $recentEvents = Db::name('business_monitor_log')
                ->where($where)
                ->order('createtime DESC')
                ->limit(20)
                ->select();
            
            return [
                'monitor_by_type' => $monitorByType,
                'daily_monitor' => $dailyMonitor,
                'recent_events' => $recentEvents
            ];
        } catch (Exception $e) {
            throw new Exception('获取监控统计失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 获取指定设备的收入统计
     * @param int $deviceId 设备ID
     * @param array $params 查询参数
     * @return array
     */
    public static function getDeviceRevenueStats($deviceId, $params = [])
    {
        try {
            $startDate = $params['start_date'] ?? date('Y-m-d', strtotime('-30 days'));
            $endDate = $params['end_date'] ?? date('Y-m-d');
            
            $where = [];
            $where['device_id'] = $deviceId;
            $where['createtime'] = ['between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')]];
            
            // 基础统计
            $totalOrders = Db::name('order')->where($where)->count();
            $totalAmount = Db::name('order')->where($where)->sum('order_amount');
            $paidOrders = Db::name('order')->where($where)->where('pay_status', 'paid')->count();
            $paidAmount = Db::name('order')->where($where)->where('pay_status', 'paid')->sum('order_amount');
            
            // 中奖统计
            $prizeOrders = Db::name('order')->where($where)->where('prize_id', '>', 0)->count();
            $prizeAmount = Db::name('order')->where($where)->where('prize_id', '>', 0)->sum('order_amount');
            
            // 按日期分组统计
            $dailyStats = Db::name('order')
                ->field('DATE(FROM_UNIXTIME(createtime)) as date, COUNT(*) as order_count, SUM(order_amount) as total_amount, COUNT(CASE WHEN prize_id > 0 THEN 1 END) as prize_count')
                ->where($where)
                ->group('DATE(FROM_UNIXTIME(createtime))')
                ->order('date ASC')
                ->select();
            
            // 最近20条订单
            $recentOrders = Db::name('order')
                ->alias('o')
                ->join('prize p', 'o.prize_id = p.id', 'LEFT')
                ->field('o.id, o.order_id AS order_no, o.order_amount, o.pay_status, o.createtime, p.prize_name as prize_name')
                ->where('o.device_id', $deviceId)
                ->where('o.createtime', 'between', [strtotime($startDate), strtotime($endDate . ' 23:59:59')])
                ->order('o.createtime DESC')
                ->limit(20)
                ->select();
            
            // 格式化时间
            foreach ($recentOrders as &$order) {
                $order['createtime_formatted'] = date('Y-m-d H:i:s', $order['createtime']);
            }
            
            return [
                'total_orders' => $totalOrders,
                'total_amount' => $totalAmount,
                'paid_orders' => $paidOrders,
                'paid_amount' => $paidAmount,
                'prize_orders' => $prizeOrders,
                'prize_amount' => $prizeAmount,
                'daily_stats' => $dailyStats,
                'recent_orders' => $recentOrders
            ];
        } catch (Exception $e) {
            throw new Exception('获取设备收入统计失败: ' . $e->getMessage());
        }
    }
}