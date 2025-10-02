<?php

namespace app\common\library;

use think\Cache;
use think\Db;
use think\Log;

use app\common\library\QueryCacheService;

/**
 * 缓存服务类
 * 提供统一的缓存管理功能
 */
class CacheService
{
    // 缓存键前缀
    const CACHE_PREFIX = 'lottery_system:';
    
    // 缓存时间常量（秒）
    const CACHE_TIME_SHORT = 300;      // 5分钟
    const CACHE_TIME_MEDIUM = 1800;    // 30分钟
    const CACHE_TIME_LONG = 3600;      // 1小时
    const CACHE_TIME_DAILY = 86400;    // 24小时
    
    // 缓存键常量
    const KEY_DEVICE_LIST = 'device_list';
    const KEY_DEVICE_STATUS = 'device_status:';
    const KEY_PRIZE_CONFIG = 'prize_config';
    const KEY_ORDER_STATS = 'order_stats:';
    const KEY_PROFIT_STATS = 'profit_stats:';
    const KEY_MONITOR_STATS = 'monitor_stats:';
    const KEY_USER_INFO = 'user_info:';
    
    /**
     * 获取缓存键
     */
    private static function getCacheKey($key)
    {
        return self::CACHE_PREFIX . $key;
    }
    
    /**
     * 设置缓存
     */
    public static function set($key, $value, $expire = self::CACHE_TIME_MEDIUM)
    {
        try {
            return Cache::set(self::getCacheKey($key), $value, $expire);
        } catch (\Exception $e) {
            Log::error('Cache set error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 获取缓存
     */
    public static function get($key, $default = null)
    {
        try {
            $value = Cache::get(self::getCacheKey($key));
            return $value !== false ? $value : $default;
        } catch (\Exception $e) {
            Log::error('Cache get error: ' . $e->getMessage());
            return $default;
        }
    }
    
    /**
     * 删除缓存
     */
    public static function delete($key)
    {
        try {
            return Cache::rm(self::getCacheKey($key));
        } catch (\Exception $e) {
            Log::error('Cache delete error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 清空指定前缀的缓存
     */
    public static function clear($prefix = '')
    {
        try {
            if (empty($prefix)) {
                return Cache::clear();
            }
            
            // 获取所有匹配的键并删除
            $pattern = self::getCacheKey($prefix . '*');
            return Cache::clear($pattern);
        } catch (\Exception $e) {
            Log::error('Cache clear error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 获取设备列表（带缓存）
     */
    public static function getDeviceList($forceRefresh = false)
    {
        $cacheKey = self::KEY_DEVICE_LIST;
        
        if (!$forceRefresh) {
            $cached = self::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }
        
        try {
            $devices = Db::name('device')
                ->field('id,device_name,device_code,status,last_access_time,createtime')
                ->order('id desc')
                ->select();
            
            self::set($cacheKey, $devices, self::CACHE_TIME_MEDIUM);
            return $devices;
        } catch (\Exception $e) {
            Log::error('Get device list error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 获取设备状态（带缓存）
     */
    public static function getDeviceStatus($deviceId, $forceRefresh = false)
    {
        $cacheKey = self::KEY_DEVICE_STATUS . $deviceId;
        
        if (!$forceRefresh) {
            $cached = self::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }
        
        try {
            $device = Db::name('device')
                ->field('id,device_name,status,last_access_time,updatetime')
                ->where('id', $deviceId)
                ->find();
            
            if ($device) {
                // 兼容历史字段：优先使用 last_access_time，没有则使用 updatetime
                $referenceTime = isset($device['last_access_time']) && $device['last_access_time']
                    ? (int)$device['last_access_time']
                    : (isset($device['updatetime']) ? (int)$device['updatetime'] : 0);

                // 判断设备是否在线（10分钟内有访问记录）
                $device['is_online'] = ($referenceTime > 0) && ((time() - $referenceTime) < 600);

                self::set($cacheKey, $device, self::CACHE_TIME_SHORT);
                return $device;
            }
            
            return null;
        } catch (\Exception $e) {
            Log::error('Get device status error: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * 获取奖品配置（带缓存）
     */
    public static function getPrizeConfig($forceRefresh = false)
    {
        $cacheKey = self::KEY_PRIZE_CONFIG;
        
        if (!$forceRefresh) {
            $cached = self::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }
        
        try {
            $prizes = Db::name('prize')
                ->field('id,name,type,probability,stock,status')
                ->where('status', 1)
                ->order('sort asc,id asc')
                ->select();
            
            self::set($cacheKey, $prizes, self::CACHE_TIME_LONG);
            return $prizes;
        } catch (\Exception $e) {
            Log::error('Get prize config error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 获取订单统计数据（使用缓存优化）
     * @param array $where 查询条件
     * @return array
     */
    public static function getOrderStats($where = [])
    {
        return QueryCacheService::getOrderStats($where);
    }
    
    /**
     * 获取订单统计（带缓存）- 原有方法保持兼容性
     */
    public static function getOrderStatsLegacy($params, $forceRefresh = false)
    {
        $cacheKey = self::KEY_ORDER_STATS . md5(serialize($params));
        
        if (!$forceRefresh) {
            $cached = self::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }
        
        try {
            $where = [];
            if (!empty($params['start_time'])) {
                $where[] = ['createtime', '>=', strtotime($params['start_time'])];
            }
            if (!empty($params['end_time'])) {
                $where[] = ['createtime', '<=', strtotime($params['end_time'])];
            }
            if (!empty($params['device_id'])) {
                $where[] = ['device_id', '=', $params['device_id']];
            }
            
            $stats = [
                'total_orders' => Db::name('order')->where($where)->count(),
                'total_amount' => Db::name('order')->where($where)->sum('amount') ?: 0,
                'prize_orders' => Db::name('order')->where($where)->where('prize_id', '>', 0)->count(),
                'paid_orders' => Db::name('order')->where($where)->where('pay_status', 'paid')->count(),
            ];
            
            // 计算中奖率
            $stats['prize_rate'] = $stats['total_orders'] > 0 ? 
                round($stats['prize_orders'] / $stats['total_orders'] * 100, 2) : 0;
            
            self::set($cacheKey, $stats, self::CACHE_TIME_SHORT);
            return $stats;
        } catch (\Exception $e) {
            Log::error('Get order stats error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 获取分润统计数据（使用缓存优化）
     * @param array $where 查询条件
     * @return array
     */
    public static function getProfitStats($where = [])
    {
        return QueryCacheService::getProfitStats($where);
    }
    
    /**
     * 获取分润统计（带缓存）- 原有方法保持兼容性
     */
    public static function getProfitStatsLegacy($params, $forceRefresh = false)
    {
        $cacheKey = self::KEY_PROFIT_STATS . md5(serialize($params));
        
        if (!$forceRefresh) {
            $cached = self::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }
        
        try {
            $where = [];
            if (!empty($params['start_time'])) {
                $where[] = ['createtime', '>=', strtotime($params['start_time'])];
            }
            if (!empty($params['end_time'])) {
                $where[] = ['createtime', '<=', strtotime($params['end_time'])];
            }
            if (!empty($params['device_id'])) {
                $where[] = ['device_id', '=', $params['device_id']];
            }
            
            $stats = Db::name('profit_record')
                ->field('profit_role, COUNT(*) as count, SUM(profit_amount) as total_amount')
                ->where($where)
                ->group('profit_role')
                ->select();
            
            self::set($cacheKey, $stats, self::CACHE_TIME_SHORT);
            return $stats;
        } catch (\Exception $e) {
            Log::error('Get profit stats error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 获取设备统计数据（使用缓存优化）
     * @param array $where 查询条件
     * @return array
     */
    public static function getDeviceStats($where = [])
    {
        return QueryCacheService::getDeviceStats($where);
    }
    
    /**
     * 获取奖品统计数据（使用缓存优化）
     * @param array $where 查询条件
     * @return array
     */
    public static function getPrizeStats($where = [])
    {
        return QueryCacheService::getPrizeStats($where);
    }
    
    /**
     * 获取监控日志统计（使用缓存优化）
     * @param array $where 查询条件
     * @return array
     */
    public static function getMonitorLogStats($where = [])
    {
        return QueryCacheService::getMonitorLogStats($where);
    }
    
    /**
     * 清除查询缓存
     * @param string $pattern 缓存模式
     * @return bool
     */
    public static function clearQueryCache($pattern = '')
    {
        return QueryCacheService::clearCache($pattern);
    }
    
    /**
     * 获取监控统计（带缓存）- 原有方法保持兼容性
     */
    public static function getMonitorStatsLegacy($params, $forceRefresh = false)
    {
        $cacheKey = self::KEY_MONITOR_STATS . md5(serialize($params));
        
        if (!$forceRefresh) {
            $cached = self::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }
        
        try {
            $where = [];
            if (!empty($params['start_time'])) {
                $where[] = ['createtime', '>=', strtotime($params['start_time'])];
            }
            if (!empty($params['end_time'])) {
                $where[] = ['createtime', '<=', strtotime($params['end_time'])];
            }
            if (!empty($params['type'])) {
                $where[] = ['type', '=', $params['type']];
            }
            if (!empty($params['level'])) {
                $where[] = ['level', '=', $params['level']];
            }
            
            $stats = [
                'total_events' => Db::name('business_monitor_log')->where($where)->count(),
                'by_type' => Db::name('business_monitor_log')
                    ->field('type, COUNT(*) as count')
                    ->where($where)
                    ->group('type')
                    ->select(),
                'by_level' => Db::name('business_monitor_log')
                    ->field('level, COUNT(*) as count')
                    ->where($where)
                    ->group('level')
                    ->select(),
                'unhandled_count' => Db::name('business_monitor_log')
                    ->where($where)
                    ->where('status', 'pending')
                    ->count(),
            ];
            
            self::set($cacheKey, $stats, self::CACHE_TIME_SHORT);
            return $stats;
        } catch (\Exception $e) {
            Log::error('Get monitor stats error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 获取用户信息（带缓存）
     */
    public static function getUserInfo($userId, $forceRefresh = false)
    {
        $cacheKey = self::KEY_USER_INFO . $userId;
        
        if (!$forceRefresh) {
            $cached = self::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }
        
        try {
            $user = Db::name('user')
                ->field('id,nickname,avatar,mobile,createtime')
                ->where('id', $userId)
                ->find();
            
            if ($user) {
                self::set($cacheKey, $user, self::CACHE_TIME_LONG);
                return $user;
            }
            
            return null;
        } catch (\Exception $e) {
            Log::error('Get user info error: ' . $e->getMessage());
            return null;
        }
    }
    
    /**
     * 刷新设备相关缓存
     */
    public static function refreshDeviceCache($deviceId = null)
    {
        try {
            // 清除设备列表缓存
            self::delete(self::KEY_DEVICE_LIST);
            
            if ($deviceId) {
                // 清除特定设备状态缓存
                self::delete(self::KEY_DEVICE_STATUS . $deviceId);
            } else {
                // 清除所有设备状态缓存
                self::clear(self::KEY_DEVICE_STATUS);
            }
            
            return true;
        } catch (\Exception $e) {
            Log::error('Refresh device cache error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 刷新奖品配置缓存
     */
    public static function refreshPrizeCache()
    {
        try {
            self::delete(self::KEY_PRIZE_CONFIG);
            return true;
        } catch (\Exception $e) {
            Log::error('Refresh prize cache error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 刷新统计缓存
     */
    public static function refreshStatsCache()
    {
        try {
            self::clear(self::KEY_ORDER_STATS);
            self::clear(self::KEY_PROFIT_STATS);
            self::clear(self::KEY_MONITOR_STATS);
            return true;
        } catch (\Exception $e) {
            Log::error('Refresh stats cache error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 刷新用户缓存
     */
    public static function refreshUserCache($userId = null)
    {
        try {
            if ($userId) {
                self::delete(self::KEY_USER_INFO . $userId);
            } else {
                self::clear(self::KEY_USER_INFO);
            }
            return true;
        } catch (\Exception $e) {
            Log::error('Refresh user cache error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 获取缓存统计信息
     */
    public static function getCacheStats()
    {
        try {
            // 这里可以根据实际使用的缓存驱动来获取统计信息
            // 以下是示例代码，需要根据实际情况调整
            return [
                'cache_driver' => config('cache.default'),
                'cache_prefix' => self::CACHE_PREFIX,
                'total_keys' => 0, // 需要根据缓存驱动实现
                'memory_usage' => 0, // 需要根据缓存驱动实现
                'hit_rate' => 0, // 需要根据缓存驱动实现
            ];
        } catch (\Exception $e) {
            Log::error('Get cache stats error: ' . $e->getMessage());
            return [];
        }
    }
}