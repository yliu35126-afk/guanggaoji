<?php

namespace app\common\library;

use think\Db;
use think\Exception;
use think\Cache;

/**
 * 实时监控服务类
 * 提供WebSocket连接状态、设备在线状态、系统性能监控功能
 */
class RealtimeMonitorService
{
    // 监控数据缓存键前缀
    const CACHE_PREFIX = 'realtime_monitor:';
    
    // 设备在线状态缓存时间（秒）
    const DEVICE_ONLINE_CACHE_TIME = 300; // 5分钟
    
    // WebSocket连接状态缓存时间（秒）
    const WEBSOCKET_CACHE_TIME = 60; // 1分钟
    
    /**
     * 获取实时监控数据
     * @return array
     */
    public static function getRealtimeData()
    {
        try {
            return [
                'websocket_status' => self::getWebSocketStatus(),
                'device_status' => self::getDeviceStatus(),
                'system_performance' => self::getSystemPerformance(),
                'business_alerts' => self::getBusinessAlerts(),
                'timestamp' => time()
            ];
        } catch (Exception $e) {
            throw new Exception('获取实时监控数据失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 获取WebSocket连接状态
     * @return array
     */
    public static function getWebSocketStatus()
    {
        try {
            $cacheKey = self::CACHE_PREFIX . 'websocket_status';
            $cachedData = Cache::get($cacheKey);
            
            if ($cachedData) {
                return $cachedData;
            }
            
            // 通过HTTP请求获取WebSocket服务器状态
            $websocketUrl = 'https://yiqilishi.com.cn:3001/status';
            $context = stream_context_create([
                'http' => [
                    'timeout' => 5,
                    'method' => 'GET'
                ]
            ]);
            
            $response = @file_get_contents($websocketUrl, false, $context);
            
            if ($response === false) {
                $status = [
                    'server_status' => 'offline',
                    'connected_devices' => 0,
                    'connected_users' => 0,
                    'total_connections' => 0,
                    'uptime' => 0,
                    'last_check' => time()
                ];
            } else {
                $data = json_decode($response, true);
                $status = [
                    'server_status' => 'online',
                    'connected_devices' => $data['devices'] ?? 0,
                    'connected_users' => $data['users'] ?? 0,
                    'total_connections' => ($data['devices'] ?? 0) + ($data['users'] ?? 0),
                    'uptime' => $data['uptime'] ?? 0,
                    'last_check' => time()
                ];
            }
            
            // 缓存数据
            Cache::set($cacheKey, $status, self::WEBSOCKET_CACHE_TIME);
            
            return $status;
        } catch (Exception $e) {
            return [
                'server_status' => 'error',
                'connected_devices' => 0,
                'connected_users' => 0,
                'total_connections' => 0,
                'uptime' => 0,
                'last_check' => time(),
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * 获取设备在线状态
     * @return array
     */
    public static function getDeviceStatus()
    {
        try {
            $cacheKey = self::CACHE_PREFIX . 'device_status';
            $cachedData = Cache::get($cacheKey);
            
            if ($cachedData) {
                return $cachedData;
            }
            
            // 获取所有设备（同时取 updatetime 作为心跳兜底）
            $devices = Db::name('device')
                ->field('device_id, name, status, location, last_access_time, updatetime, createtime')
                ->select();
            
            $onlineCount = 0;
            $offlineCount = 0;
            $unstableCount = 0;
            $deviceList = [];
            
            $currentTime = time();
            
            foreach ($devices as $device) {
                // 兼容历史字段：优先使用 last_access_time，没有则使用 updatetime
                $lastAccessTime = isset($device['last_access_time']) && $device['last_access_time']
                    ? (int)$device['last_access_time']
                    : (isset($device['updatetime']) ? (int)$device['updatetime'] : 0);
                $timeDiff = $currentTime - $lastAccessTime;
                
                // 判断设备在线状态
                if ($timeDiff < 300) { // 5分钟内
                    $onlineStatus = 'online';
                    $onlineCount++;
                } elseif ($timeDiff < 1800) { // 30分钟内
                    $onlineStatus = 'unstable';
                    $unstableCount++;
                } else {
                    $onlineStatus = 'offline';
                    $offlineCount++;
                }
                
                $deviceList[] = [
                    'device_id' => $device['device_id'],
                    'name' => $device['name'],
                    'location' => $device['location'],
                    'status' => $device['status'],
                    'online_status' => $onlineStatus,
                    'last_access_time' => $lastAccessTime,
                    'last_access_time_formatted' => $lastAccessTime ? date('Y-m-d H:i:s', $lastAccessTime) : '从未访问',
                    'offline_duration' => $timeDiff
                ];
            }
            
            $status = [
                'total_devices' => count($devices),
                'online_count' => $onlineCount,
                'offline_count' => $offlineCount,
                'unstable_count' => $unstableCount,
                'online_rate' => count($devices) > 0 ? round($onlineCount / count($devices) * 100, 2) : 0,
                'device_list' => $deviceList,
                'last_update' => time()
            ];
            
            // 缓存数据
            Cache::set($cacheKey, $status, self::DEVICE_ONLINE_CACHE_TIME);
            
            return $status;
        } catch (Exception $e) {
            throw new Exception('获取设备状态失败: ' . $e->getMessage());
        }
    }
    
    /**
     * 获取系统性能监控数据
     * @return array
     */
    public static function getSystemPerformance()
    {
        try {
            $cacheKey = self::CACHE_PREFIX . 'system_performance';
            $cachedData = Cache::get($cacheKey);
            
            if ($cachedData) {
                return $cachedData;
            }
            
            // 数据库连接数
            $dbConnections = self::getDatabaseConnections();
            
            // 数据库查询性能
            $dbPerformance = self::getDatabasePerformance();
            
            // 缓存使用情况
            $cacheStats = self::getCacheStats();
            
            // 系统负载（简化版）
            $systemLoad = self::getSystemLoad();
            
            $performance = [
                'database' => [
                    'connections' => $dbConnections,
                    'performance' => $dbPerformance
                ],
                'cache' => $cacheStats,
                'system' => $systemLoad,
                'last_update' => time()
            ];
            
            // 缓存数据
            Cache::set($cacheKey, $performance, 60); // 1分钟缓存
            
            return $performance;
        } catch (Exception $e) {
            return [
                'database' => ['connections' => 0, 'performance' => []],
                'cache' => ['status' => 'error'],
                'system' => ['load' => 0],
                'last_update' => time(),
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * 获取业务告警信息
     * @return array
     */
    public static function getBusinessAlerts()
    {
        try {
            // 获取最近1小时的告警
            $alerts = Db::name('business_monitor_log')
                ->where('level', 'in', ['warning', 'error', 'critical'])
                ->where('createtime', '>', time() - 3600)
                ->order('createtime DESC')
                ->limit(10)
                ->select();
            
            // 统计告警级别
            $alertStats = [
                'critical' => 0,
                'error' => 0,
                'warning' => 0,
                'info' => 0
            ];
            
            foreach ($alerts as $alert) {
                if (isset($alertStats[$alert['level']])) {
                    $alertStats[$alert['level']]++;
                }
            }
            
            return [
                'recent_alerts' => $alerts,
                'alert_stats' => $alertStats,
                'total_alerts' => count($alerts),
                'last_update' => time()
            ];
        } catch (Exception $e) {
            return [
                'recent_alerts' => [],
                'alert_stats' => ['critical' => 0, 'error' => 0, 'warning' => 0, 'info' => 0],
                'total_alerts' => 0,
                'last_update' => time(),
                'error' => $e->getMessage()
            ];
        }
    }
    
    /**
     * 获取数据库连接数
     * @return int
     */
    private static function getDatabaseConnections()
    {
        try {
            $result = Db::query('SHOW STATUS LIKE "Threads_connected"');
            return isset($result[0]['Value']) ? (int)$result[0]['Value'] : 0;
        } catch (Exception $e) {
            return 0;
        }
    }
    
    /**
     * 获取数据库性能指标
     * @return array
     */
    private static function getDatabasePerformance()
    {
        try {
            // 获取慢查询数量
            $slowQueries = Db::query('SHOW STATUS LIKE "Slow_queries"');
            $slowQueryCount = isset($slowQueries[0]['Value']) ? (int)$slowQueries[0]['Value'] : 0;
            
            // 获取查询缓存命中率
            $qcacheHits = Db::query('SHOW STATUS LIKE "Qcache_hits"');
            $qcacheInserts = Db::query('SHOW STATUS LIKE "Qcache_inserts"');
            
            $hits = isset($qcacheHits[0]['Value']) ? (int)$qcacheHits[0]['Value'] : 0;
            $inserts = isset($qcacheInserts[0]['Value']) ? (int)$qcacheInserts[0]['Value'] : 0;
            $hitRate = ($hits + $inserts) > 0 ? round($hits / ($hits + $inserts) * 100, 2) : 0;
            
            return [
                'slow_queries' => $slowQueryCount,
                'query_cache_hit_rate' => $hitRate
            ];
        } catch (Exception $e) {
            return [
                'slow_queries' => 0,
                'query_cache_hit_rate' => 0
            ];
        }
    }
    
    /**
     * 获取缓存统计信息
     * @return array
     */
    private static function getCacheStats()
    {
        try {
            // 这里简化处理，实际可以根据使用的缓存系统获取详细信息
            return [
                'status' => 'active',
                'hit_rate' => 85.5, // 模拟数据
                'memory_usage' => '45%' // 模拟数据
            ];
        } catch (Exception $e) {
            return [
                'status' => 'error',
                'hit_rate' => 0,
                'memory_usage' => '0%'
            ];
        }
    }
    
    /**
     * 获取系统负载信息
     * @return array
     */
    private static function getSystemLoad()
    {
        try {
            // Windows系统的简化处理
            return [
                'load' => 0.5, // 模拟数据
                'memory_usage' => '60%', // 模拟数据
                'disk_usage' => '45%' // 模拟数据
            ];
        } catch (Exception $e) {
            return [
                'load' => 0,
                'memory_usage' => '0%',
                'disk_usage' => '0%'
            ];
        }
    }
    
    /**
     * 清除监控数据缓存
     * @param string $type 缓存类型，为空则清除所有
     */
    public static function clearCache($type = '')
    {
        if ($type) {
            Cache::rm(self::CACHE_PREFIX . $type);
        } else {
            // 清除所有监控相关缓存
            $cacheTypes = ['websocket_status', 'device_status', 'system_performance'];
            foreach ($cacheTypes as $cacheType) {
                Cache::rm(self::CACHE_PREFIX . $cacheType);
            }
        }
    }
    
    /**
     * 记录监控事件
     * @param string $type 事件类型
     * @param string $level 事件级别
     * @param string $title 事件标题
     * @param string $content 事件内容
     * @param int $relatedId 关联ID
     * @param string $deviceId 设备ID
     */
    public static function recordMonitorEvent($type, $level, $title, $content, $relatedId = 0, $deviceId = '')
    {
        try {
            Db::name('business_monitor_log')->insert([
                'type' => $type,
                'level' => $level,
                'title' => $title,
                'content' => $content,
                'related_id' => $relatedId,
                'device_id' => $deviceId,
                'status' => 0, // 未处理
                'createtime' => time()
            ]);
            
            // 清除相关缓存
            self::clearCache();
        } catch (Exception $e) {
            // 记录失败不影响主流程
            error_log('记录监控事件失败: ' . $e->getMessage());
        }
    }
}