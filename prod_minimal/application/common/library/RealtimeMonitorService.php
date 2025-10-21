<?php

namespace app\common\library;

use think\Db;
use think\Exception;
use think\Cache;
use think\Env;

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
            
            // 优先使用环境变量中的 WS_URL（默认本地），可通过 WS_ALLOW_REMOTE_FALLBACK 控制是否允许远程回退
            $baseUrl = Env::get('WS_URL', 'http://127.0.0.1:3001');
            $websocketUrl = rtrim($baseUrl, '/') . '/status';
            $allowRemoteFallback = Env::get('WS_ALLOW_REMOTE_FALLBACK', false);
            $remoteBase = Env::get('WS_REMOTE_BASE', 'https://yiqilishi.com.cn:3001');
            
            $context = stream_context_create([
                'http' => [
                    'timeout' => 5,
                    'method' => 'GET'
                ]
            ]);
            
            $response = @file_get_contents($websocketUrl, false, $context);
            
            // 本地失败且允许远程回退时，尝试远程（HTTP→HTTPS）
            if ($response === false && $allowRemoteFallback) {
                $remoteHttp = rtrim(str_replace('https://', 'http://', $remoteBase), '/') . '/status';
                $response = @file_get_contents($remoteHttp, false, $context);
                if ($response === false) {
                    $remoteHttps = rtrim(str_replace('http://', 'https://', $remoteBase), '/') . '/status';
                    $response = @file_get_contents($remoteHttps, false, $context);
                }
            }
            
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
                    'status' => $device['status'],
                    'location' => $device['location'],
                    'last_access_time' => $lastAccessTime,
                    'online_status' => $onlineStatus,
                    'createtime' => $device['createtime']
                ];
            }
            
            $result = [
                'online' => $onlineCount,
                'offline' => $offlineCount,
                'unstable' => $unstableCount,
                'total' => count($devices),
                'devices' => $deviceList,
                'last_update' => time()
            ];
            
            Cache::set($cacheKey, $result, self::DEVICE_ONLINE_CACHE_TIME);
            return $result;
        } catch (Exception $e) {
            return [
                'online' => 0,
                'offline' => 0,
                'unstable' => 0,
                'total' => 0,
                'devices' => [],
                'last_update' => time(),
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 系统性能监控（占位实现）
     */
    public static function getSystemPerformance()
    {
        try {
            return [
                'cpu_usage' => 0,
                'memory_usage' => 0,
                'disk_usage' => 0,
                'network_io' => [
                    'in' => 0,
                    'out' => 0
                ],
                'timestamp' => time()
            ];
        } catch (Exception $e) {
            return [
                'cpu_usage' => 0,
                'memory_usage' => 0,
                'disk_usage' => 0,
                'network_io' => [
                    'in' => 0,
                    'out' => 0
                ],
                'timestamp' => time(),
                'error' => $e->getMessage()
            ];
        }
    }

    /**
     * 业务告警（库存不足、抽奖超时等）
     */
    public static function getBusinessAlerts()
    {
        try {
            // 占位：后续可聚合 BusinessMonitorService 的多个检查
            return [
                'alerts' => [],
                'timestamp' => time()
            ];
        } catch (Exception $e) {
            return [
                'alerts' => [],
                'timestamp' => time(),
                'error' => $e->getMessage()
            ];
        }
    }
}