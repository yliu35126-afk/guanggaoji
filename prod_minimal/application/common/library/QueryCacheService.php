<?php

namespace app\common\library;

use think\Cache;
use think\Db;
use think\Exception;

/**
 * 鏌ヨ缂撳瓨鏈嶅姟绫?
 * 鐢ㄤ簬浼樺寲鏁版嵁搴撴煡璇㈡€ц兘锛屽噺灏戦噸澶嶆煡璇?
 */
class QueryCacheService
{
    /**
     * 缂撳瓨鍓嶇紑
     */
    const CACHE_PREFIX = 'query_cache:';
    
    /**
     * 榛樿缂撳瓨鏃堕棿锛堢锛?
     */
    const DEFAULT_CACHE_TIME = 300; // 5鍒嗛挓
    
    /**
     * 缁熻鏁版嵁缂撳瓨鏃堕棿
     */
    const STATS_CACHE_TIME = 600; // 10鍒嗛挓
    
    /**
     * 鐑偣鏁版嵁缂撳瓨鏃堕棿
     */
    const HOT_DATA_CACHE_TIME = 1800; // 30鍒嗛挓
    
    /**
     * 鑾峰彇缂撳瓨鐨勮鍗曠粺璁℃暟鎹?
     * @param array $where 鏌ヨ鏉′欢
     * @param int $cacheTime 缂撳瓨鏃堕棿
     * @return array
     */
    public static function getOrderStats($where = [], $cacheTime = self::STATS_CACHE_TIME)
    {
        $cacheKey = self::CACHE_PREFIX . 'order_stats:' . md5(serialize($where));
        
        $result = Cache::get($cacheKey);
        if ($result !== false) {
            return $result;
        }
        
        try {
            $result = [
                'total_orders' => Db::name('order')->where($where)->count(),
                'total_amount' => Db::name('order')->where($where)->sum('order_amount') ?: 0,
                'paid_orders' => Db::name('order')->where($where)->where('pay_status', 'paid')->count(),
                'paid_amount' => Db::name('order')->where($where)->where('pay_status', 'paid')->sum('order_amount') ?: 0,
                'prize_orders' => Db::name('order')->where($where)->where('prize_id', '>', 0)->count(),
                'prize_amount' => Db::name('order')->where($where)->where('prize_id', '>', 0)->sum('order_amount') ?: 0,
            ];
            
            Cache::set($cacheKey, $result, $cacheTime);
            return $result;
        } catch (Exception $e) {
            return [
                'total_orders' => 0,
                'total_amount' => 0,
                'paid_orders' => 0,
                'paid_amount' => 0,
                'prize_orders' => 0,
                'prize_amount' => 0,
            ];
        }
    }
    
    /**
     * 鑾峰彇缂撳瓨鐨勫垎娑︾粺璁℃暟鎹?
     * @param array $where 鏌ヨ鏉′欢
     * @param int $cacheTime 缂撳瓨鏃堕棿
     * @return array
     */
    public static function getProfitStats($where = [], $cacheTime = self::STATS_CACHE_TIME)
    {
        $cacheKey = self::CACHE_PREFIX . 'profit_stats:' . md5(serialize($where));
        
        $result = Cache::get($cacheKey);
        if ($result !== false) {
            return $result;
        }
        
        try {
            $result = [
                'total_records' => Db::name('profit_record')->where($where)->count(),
                'total_amount' => Db::name('profit_record')->where($where)->sum('profit_amount') ?: 0,
                'role_stats' => Db::name('profit_record')
                    ->where($where)
                    ->field('profit_role, COUNT(*) as count, SUM(profit_amount) as total_amount')
                    ->group('profit_role')
                    ->select(),
                'device_stats' => Db::name('profit_record')
                    ->where($where)
                    ->field('device_id, COUNT(*) as count, SUM(profit_amount) as total_amount')
                    ->group('device_id')
                    ->order('total_amount DESC')
                    ->limit(10)
                    ->select(),
            ];
            
            Cache::set($cacheKey, $result, $cacheTime);
            return $result;
        } catch (Exception $e) {
            return [
                'total_records' => 0,
                'total_amount' => 0,
                'role_stats' => [],
                'device_stats' => [],
            ];
        }
    }
    
    /**
     * 鑾峰彇缂撳瓨鐨勮澶囩粺璁℃暟鎹?
     * @param array $where 鏌ヨ鏉′欢
     * @param int $cacheTime 缂撳瓨鏃堕棿
     * @return array
     */
    public static function getDeviceStats($where = [], $cacheTime = self::HOT_DATA_CACHE_TIME)
    {
        $cacheKey = self::CACHE_PREFIX . 'device_stats:' . md5(serialize($where));
        
        $result = Cache::get($cacheKey);
        if ($result !== false) {
            return $result;
        }
        
        try {
            $result = [
                'total_devices' => Db::name('device')->where($where)->count(),
                'online_devices' => Db::name('device')->where($where)->where('status', 1)->count(),
                'offline_devices' => Db::name('device')->where($where)->where('status', 0)->count(),
                'top_devices' => Db::name('device')
                    ->alias('d')
                    ->join('order o', 'd.device_id = o.device_id', 'LEFT')
                    ->where($where)
                    ->field('d.device_id, d.name, COUNT(o.id) as order_count, SUM(o.order_amount) as total_amount')
                    ->group('d.device_id')
                    ->order('total_amount DESC')
                    ->limit(10)
                    ->select(),
            ];
            
            Cache::set($cacheKey, $result, $cacheTime);
            return $result;
        } catch (Exception $e) {
            return [
                'total_devices' => 0,
                'online_devices' => 0,
                'offline_devices' => 0,
                'top_devices' => [],
            ];
        }
    }
    
    /**
     * 鑾峰彇缂撳瓨鐨勫鍝佺粺璁℃暟鎹?
     * @param array $where 鏌ヨ鏉′欢
     * @param int $cacheTime 缂撳瓨鏃堕棿
     * @return array
     */
    public static function getPrizeStats($where = [], $cacheTime = self::HOT_DATA_CACHE_TIME)
    {
        $cacheKey = self::CACHE_PREFIX . 'prize_stats:' . md5(serialize($where));
        
        $result = Cache::get($cacheKey);
        if ($result !== false) {
            return $result;
        }
        
        try {
            $result = [
                'total_prizes' => Db::name('prize')->where($where)->count(),
                'enabled_prizes' => Db::name('prize')->where($where)->where('status', 1)->count(),
                'disabled_prizes' => Db::name('prize')->where($where)->where('status', 0)->count(),
                'suppliers_count' => Db::name('prize')->where($where)->distinct(true)->count('supplier_user_id'),
                'popular_prizes' => Db::name('prize')
                    ->alias('p')
                    ->join('order o', 'p.id = o.prize_id', 'LEFT')
                    ->where($where)
                    ->field('p.id, p.name, p.type, COUNT(o.id) as win_count, SUM(o.order_amount) as win_amount')
                    ->group('p.id')
                    ->order('win_count DESC')
                    ->limit(10)
                    ->select(),
            ];
            
            Cache::set($cacheKey, $result, $cacheTime);
            return $result;
        } catch (Exception $e) {
            return [
                'total_prizes' => 0,
                'enabled_prizes' => 0,
                'disabled_prizes' => 0,
                'suppliers_count' => 0,
                'popular_prizes' => [],
            ];
        }
    }
    
    /**
     * 鑾峰彇缂撳瓨鐨勭洃鎺ф棩蹇楃粺璁?
     * @param array $where 鏌ヨ鏉′欢
     * @param int $cacheTime 缂撳瓨鏃堕棿
     * @return array
     */
    public static function getMonitorLogStats($where = [], $cacheTime = self::DEFAULT_CACHE_TIME)
    {
        $cacheKey = self::CACHE_PREFIX . 'monitor_log_stats:' . md5(serialize($where));
        
        $result = Cache::get($cacheKey);
        if ($result !== false) {
            return $result;
        }
        
        try {
            $result = [
                'total_events' => Db::name('business_monitor_log')->where($where)->count(),
                'type_stats' => Db::name('business_monitor_log')
                    ->where($where)
                    ->field('type, COUNT(*) as count')
                    ->group('type')
                    ->select(),
                'level_stats' => Db::name('business_monitor_log')
                    ->where($where)
                    ->field('level, COUNT(*) as count')
                    ->group('level')
                    ->select(),
                'unhandled_count' => Db::name('business_monitor_log')
                    ->where($where)
                    ->where('status', 'pending')
                    ->count(),
            ];
            
            Cache::set($cacheKey, $result, $cacheTime);
            return $result;
        } catch (Exception $e) {
            return [
                'total_events' => 0,
                'type_stats' => [],
                'level_stats' => [],
                'unhandled_count' => 0,
            ];
        }
    }
    
    /**
     * 娓呴櫎鎸囧畾妯″紡鐨勭紦瀛?
     * @param string $pattern 缂撳瓨閿ā寮?
     * @return bool
     */
    public static function clearCache($pattern = '')
    {
        try {
            if (empty($pattern)) {
                // 娓呴櫎鎵€鏈夋煡璇㈢紦瀛?
                return Cache::clear();
            } else {
                // 娓呴櫎鎸囧畾妯″紡鐨勭紦瀛?
                $cacheKey = self::CACHE_PREFIX . $pattern;
                return Cache::rm($cacheKey);
            }
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * 娓呴櫎璁㈠崟鐩稿叧缂撳瓨
     * @return bool
     */
    public static function clearOrderCache()
    {
        try {
            $patterns = ['order_stats', 'device_stats', 'prize_stats'];
            foreach ($patterns as $pattern) {
                Cache::rm(self::CACHE_PREFIX . $pattern . '*');
            }
            return true;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * 娓呴櫎鍒嗘鼎鐩稿叧缂撳瓨
     * @return bool
     */
    public static function clearProfitCache()
    {
        try {
            Cache::rm(self::CACHE_PREFIX . 'profit_stats*');
            return true;
        } catch (Exception $e) {
            return false;
        }
    }
    
    /**
     * 鑾峰彇缂撳瓨缁熻淇℃伅
     * @return array
     */
    public static function getCacheStats()
    {
        try {
            // 杩欓噷鍙互鏍规嵁鍏蜂綋鐨勭紦瀛橀┍鍔ㄥ疄鐜拌幏鍙栫粺璁′俊鎭?
            return [
                'cache_enabled' => true,
                'cache_driver' => config('cache.type'),
                'cache_prefix' => self::CACHE_PREFIX,
                'default_cache_time' => self::DEFAULT_CACHE_TIME,
                'stats_cache_time' => self::STATS_CACHE_TIME,
                'hot_data_cache_time' => self::HOT_DATA_CACHE_TIME,
            ];
        } catch (Exception $e) {
            return [
                'cache_enabled' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
}
