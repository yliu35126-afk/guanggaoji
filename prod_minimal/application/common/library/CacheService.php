<?php

namespace app\common\library;

use think\Cache;
use think\Db;
use think\Log;

use app\common\library\QueryCacheService;

/**
 * 缂撳瓨鏈嶅姟绫? * 鎻愪緵缁熶竴鐨勭紦瀛樼鐞嗗姛鑳? */
class CacheService
{
    // 缂撳瓨閿墠缂€
    const CACHE_PREFIX = 'lottery_system:';
    
    // 缂撳瓨鏃堕棿甯搁噺锛堢锛?    const CACHE_TIME_SHORT = 300;      // 5鍒嗛挓
    const CACHE_TIME_MEDIUM = 1800;    // 30鍒嗛挓
    const CACHE_TIME_LONG = 3600;      // 1灏忔椂
    const CACHE_TIME_DAILY = 86400;    // 24灏忔椂
    
    // 缂撳瓨閿父閲?    const KEY_DEVICE_LIST = 'device_list';
    const KEY_DEVICE_STATUS = 'device_status:';
    const KEY_PRIZE_CONFIG = 'prize_config';
    const KEY_ORDER_STATS = 'order_stats:';
    const KEY_PROFIT_STATS = 'profit_stats:';
    const KEY_MONITOR_STATS = 'monitor_stats:';
    const KEY_USER_INFO = 'user_info:';
    
    /**
     * 鑾峰彇缂撳瓨閿?     */
    private static function getCacheKey($key)
    {
        return self::CACHE_PREFIX . $key;
    }
    
    /**
     * 璁剧疆缂撳瓨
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
     * 鑾峰彇缂撳瓨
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
     * 鍒犻櫎缂撳瓨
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
     * 娓呯┖鎸囧畾鍓嶇紑鐨勭紦瀛?     */
    public static function clear($prefix = '')
    {
        try {
            if (empty($prefix)) {
                return Cache::clear();
            }
            
            // 鑾峰彇鎵€鏈夊尮閰嶇殑閿苟鍒犻櫎
            $pattern = self::getCacheKey($prefix . '*');
            return Cache::clear($pattern);
        } catch (\Exception $e) {
            Log::error('Cache clear error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 鑾峰彇璁惧鍒楄〃锛堝甫缂撳瓨锛?     */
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
            $devices = Db::name('device')->select();
            self::set($cacheKey, $devices, self::CACHE_TIME_SHORT);
            return $devices;
        } catch (\Exception $e) {
            Log::error('Get device list error: ' . $e->getMessage());
            return [];
        }
    }

    /**
     * 获取奖品配置（支持按 profit_config_id 过滤）。
     * 当传入 profit_config_id 时不缓存过滤结果；未传入时缓存全量启用奖品。
     * @param int|null $profitConfigId 分润配置ID，可选
     * @param bool $forceRefresh 未过滤场景是否强制刷新缓存
     * @return array
     */
    public static function getPrizeConfig($profitConfigId = null, $forceRefresh = false)
    {
        $useCache = ($profitConfigId === null);
        $cacheKey = self::KEY_PRIZE_CONFIG;

        if ($useCache && !$forceRefresh) {
            $cached = self::get($cacheKey);
            if ($cached !== null) {
                return $cached;
            }
        }

        try {
            $query = Db::name('prize')->where('status', 'in', ['normal', 1]);
            if ($profitConfigId !== null) {
                $query = $query->where('profit_config_id', intval($profitConfigId));
            }
            $prizes = $query->select();

            if ($useCache) {
                self::set($cacheKey, $prizes, self::CACHE_TIME_SHORT);
            }
            return $prizes;
        } catch (\Exception $e) {
            Log::error('Get prize config error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 鑾峰彇璁㈠崟缁熻鏁版嵁锛堜娇鐢ㄧ紦瀛樹紭鍖栵級
     * @param array $where 鏌ヨ鏉′欢
     * @return array
     */
    public static function getOrderStats($where = [])
    {
        return QueryCacheService::getOrderStats($where);
    }
    
    /**
     * 鑾峰彇璁㈠崟缁熻锛堝甫缂撳瓨锛? 鍘熸湁鏂规硶淇濇寔鍏煎鎬?     */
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
            $stats['prize_rate'] = $stats['total_orders'] > 0 ? round($stats['prize_orders'] / $stats['total_orders'] * 100, 2) : 0;
            
            self::set($cacheKey, $stats, self::CACHE_TIME_SHORT);
            return $stats;
        } catch (\Exception $e) {
            Log::error('Get order stats error: ' . $e->getMessage());
            return [];
        }
    }
    
    /**
     * 鑾峰彇鍒嗘鼎缁熻鏁版嵁锛堜娇鐢ㄧ紦瀛樹紭鍖栵級
     * @param array $where 鏌ヨ鏉′欢
     * @return array
     */
    public static function getProfitStats($where = [])
    {
        return QueryCacheService::getProfitStats($where);
    }
    
    /**
     * 鑾峰彇鍒嗘鼎缁熻锛堝甫缂撳瓨锛? 鍘熸湁鏂规硶淇濇寔鍏煎鎬?     */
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
     * 鑾峰彇璁惧缁熻鏁版嵁锛堜娇鐢ㄧ紦瀛樹紭鍖栵級
     * @param array $where 鏌ヨ鏉′欢
     * @return array
     */
    public static function getDeviceStats($where = [])
    {
        return QueryCacheService::getDeviceStats($where);
    }
    
    /**
     * 鑾峰彇濂栧搧缁熻鏁版嵁锛堜娇鐢ㄧ紦瀛樹紭鍖栵級
     * @param array $where 鏌ヨ鏉′欢
     * @return array
     */
    public static function getPrizeStats($where = [])
    {
        return QueryCacheService::getPrizeStats($where);
    }
    
    /**
     * 鑾峰彇鐩戞帶鏃ュ織缁熻锛堜娇鐢ㄧ紦瀛樹紭鍖栵級
     * @param array $where 鏌ヨ鏉′欢
     * @return array
     */
    public static function getMonitorLogStats($where = [])
    {
        return QueryCacheService::getMonitorLogStats($where);
    }
    
    /**
     * 娓呴櫎鏌ヨ缂撳瓨
     * @param string $pattern 缂撳瓨妯″紡
     * @return bool
     */
    public static function clearQueryCache($pattern = '')
    {
        return QueryCacheService::clearCache($pattern);
    }
    
    /**
     * 鑾峰彇鐩戞帶缁熻锛堝甫缂撳瓨锛? 鍘熸湁鏂规硶淇濇寔鍏煎鎬?     */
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
     * 鑾峰彇鐢ㄦ埛淇℃伅锛堝甫缂撳瓨锛?     */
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
     * 鍒锋柊璁惧鐩稿叧缂撳瓨
     */
    public static function refreshDeviceCache($deviceId = null)
    {
        try {
            // 娓呴櫎璁惧鍒楄〃缂撳瓨
            self::delete(self::KEY_DEVICE_LIST);
            
            if ($deviceId) {
                // 娓呴櫎鐗瑰畾璁惧鐘舵€佺紦瀛?                self::delete(self::KEY_DEVICE_STATUS . $deviceId);
            } else {
                // 娓呴櫎鎵€鏈夎澶囩姸鎬佺紦瀛?                self::clear(self::KEY_DEVICE_STATUS);
            }
            
            return true;
        } catch (\Exception $e) {
            Log::error('Refresh device cache error: ' . $e->getMessage());
            return false;
        }
    }
    
    /**
     * 鍒锋柊濂栧搧閰嶇疆缂撳瓨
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
     * 鍒锋柊缁熻缂撳瓨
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
     * 鍒锋柊鐢ㄦ埛缂撳瓨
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
     * 鑾峰彇缂撳瓨缁熻淇℃伅
     */
    public static function getCacheStats()
    {
        try {
            // 杩欓噷鍙互鏍规嵁瀹為檯浣跨敤鐨勭紦瀛橀┍鍔ㄦ潵鑾峰彇缁熻淇℃伅
            // 以下为示例返回结构，具体实现可根据实际缓存驱动完善
            return [
                'cache_driver' => config('cache.default'),
                'cache_prefix' => self::CACHE_PREFIX,
                'total_keys' => 0,
                'memory_usage' => 0,
                'hit_rate' => 0,
            ];
        } catch (\Exception $e) {
            Log::error('Get cache stats error: ' . $e->getMessage());
            return [];
        }
    }
}

