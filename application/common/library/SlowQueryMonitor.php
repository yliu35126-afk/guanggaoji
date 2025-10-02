<?php

namespace app\common\library;

use think\Db;
use think\Log;
use think\Cache;
use think\Exception;

/**
 * 慢查询监控类
 * 用于监控和记录数据库慢查询，帮助优化性能
 */
class SlowQueryMonitor
{
    /**
     * 慢查询阈值（秒）
     */
    const SLOW_THRESHOLD = 1.0;
    
    /**
     * 缓存键前缀
     */
    const CACHE_PREFIX = 'slow_query:';
    
    /**
     * 日志文件名
     */
    const LOG_FILE = 'slow_query';
    
    /**
     * 监控开关
     */
    private static $enabled = true;
    
    /**
     * 查询开始时间记录
     */
    private static $queryStartTimes = [];
    
    /**
     * 启用慢查询监控
     */
    public static function enable()
    {
        self::$enabled = true;
    }
    
    /**
     * 禁用慢查询监控
     */
    public static function disable()
    {
        self::$enabled = false;
    }
    
    /**
     * 记录查询开始时间
     * @param string $queryId 查询ID
     * @param string $sql SQL语句
     */
    public static function startQuery($queryId, $sql)
    {
        if (!self::$enabled) {
            return;
        }
        
        self::$queryStartTimes[$queryId] = [
            'start_time' => microtime(true),
            'sql' => $sql,
            'memory_start' => memory_get_usage(),
        ];
    }
    
    /**
     * 记录查询结束时间并检查是否为慢查询
     * @param string $queryId 查询ID
     * @param int $affectedRows 影响行数
     */
    public static function endQuery($queryId, $affectedRows = 0)
    {
        if (!self::$enabled || !isset(self::$queryStartTimes[$queryId])) {
            return;
        }
        
        $startInfo = self::$queryStartTimes[$queryId];
        $endTime = microtime(true);
        $executionTime = $endTime - $startInfo['start_time'];
        $memoryUsed = memory_get_usage() - $startInfo['memory_start'];
        
        // 检查是否为慢查询
        $threshold = config('database.slow_threshold') ?: self::SLOW_THRESHOLD;
        if ($executionTime >= $threshold) {
            self::logSlowQuery([
                'sql' => $startInfo['sql'],
                'execution_time' => $executionTime,
                'memory_used' => $memoryUsed,
                'affected_rows' => $affectedRows,
                'timestamp' => date('Y-m-d H:i:s'),
                'trace' => debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 5),
            ]);
        }
        
        // 清理记录
        unset(self::$queryStartTimes[$queryId]);
    }
    
    /**
     * 记录慢查询日志
     * @param array $queryInfo 查询信息
     */
    private static function logSlowQuery($queryInfo)
    {
        try {
            // 写入日志文件
            Log::record([
                'type' => 'slow_query',
                'sql' => $queryInfo['sql'],
                'execution_time' => $queryInfo['execution_time'],
                'memory_used' => $queryInfo['memory_used'],
                'affected_rows' => $queryInfo['affected_rows'],
                'timestamp' => $queryInfo['timestamp'],
                'trace' => $queryInfo['trace'],
            ], 'info', self::LOG_FILE);
            
            // 缓存慢查询统计
            self::updateSlowQueryStats($queryInfo);
            
        } catch (Exception $e) {
            // 记录监控异常，但不影响主业务
            Log::record('慢查询监控异常: ' . $e->getMessage(), 'error');
        }
    }
    
    /**
     * 更新慢查询统计信息
     * @param array $queryInfo 查询信息
     */
    private static function updateSlowQueryStats($queryInfo)
    {
        $cacheKey = self::CACHE_PREFIX . 'stats:' . date('Y-m-d');
        $stats = Cache::get($cacheKey, []);
        
        if (!isset($stats['count'])) {
            $stats = [
                'count' => 0,
                'total_time' => 0,
                'max_time' => 0,
                'queries' => [],
            ];
        }
        
        $stats['count']++;
        $stats['total_time'] += $queryInfo['execution_time'];
        $stats['max_time'] = max($stats['max_time'], $queryInfo['execution_time']);
        
        // 保存最慢的10个查询
        $stats['queries'][] = [
            'sql' => substr($queryInfo['sql'], 0, 200) . '...',
            'execution_time' => $queryInfo['execution_time'],
            'timestamp' => $queryInfo['timestamp'],
        ];
        
        // 按执行时间排序，保留最慢的10个
        usort($stats['queries'], function($a, $b) {
            return $b['execution_time'] <=> $a['execution_time'];
        });
        $stats['queries'] = array_slice($stats['queries'], 0, 10);
        
        Cache::set($cacheKey, $stats, 86400); // 缓存24小时
    }
    
    /**
     * 获取慢查询统计信息
     * @param string $date 日期，默认今天
     * @return array
     */
    public static function getSlowQueryStats($date = null)
    {
        $date = $date ?: date('Y-m-d');
        $cacheKey = self::CACHE_PREFIX . 'stats:' . $date;
        
        $stats = Cache::get($cacheKey, [
            'count' => 0,
            'total_time' => 0,
            'max_time' => 0,
            'queries' => [],
        ]);
        
        if ($stats['count'] > 0) {
            $stats['avg_time'] = round($stats['total_time'] / $stats['count'], 4);
        } else {
            $stats['avg_time'] = 0;
        }
        
        return $stats;
    }
    
    /**
     * 获取最近几天的慢查询趋势
     * @param int $days 天数
     * @return array
     */
    public static function getSlowQueryTrend($days = 7)
    {
        $trend = [];
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = date('Y-m-d', strtotime("-{$i} days"));
            $stats = self::getSlowQueryStats($date);
            $trend[] = [
                'date' => $date,
                'count' => $stats['count'],
                'avg_time' => $stats['avg_time'],
                'max_time' => $stats['max_time'],
            ];
        }
        return $trend;
    }
    
    /**
     * 分析SQL语句并提供优化建议
     * @param string $sql SQL语句
     * @return array
     */
    public static function analyzeSql($sql)
    {
        $suggestions = [];
        $sql = strtolower(trim($sql));
        
        // 检查是否缺少索引
        if (strpos($sql, 'where') !== false && strpos($sql, 'index') === false) {
            $suggestions[] = '考虑为WHERE条件中的字段添加索引';
        }
        
        // 检查是否使用了SELECT *
        if (strpos($sql, 'select *') !== false) {
            $suggestions[] = '避免使用SELECT *，只查询需要的字段';
        }
        
        // 检查是否有ORDER BY但没有LIMIT
        if (strpos($sql, 'order by') !== false && strpos($sql, 'limit') === false) {
            $suggestions[] = 'ORDER BY查询建议添加LIMIT限制结果集大小';
        }
        
        // 检查是否有复杂的JOIN
        $joinCount = substr_count($sql, 'join');
        if ($joinCount > 3) {
            $suggestions[] = '复杂的多表JOIN可能影响性能，考虑优化查询逻辑';
        }
        
        // 检查是否有子查询
        if (strpos($sql, '(select') !== false) {
            $suggestions[] = '子查询可能影响性能，考虑使用JOIN替代';
        }
        
        return [
            'sql' => $sql,
            'suggestions' => $suggestions,
            'complexity' => $joinCount > 2 ? 'high' : ($joinCount > 0 ? 'medium' : 'low'),
        ];
    }
    
    /**
     * 清理过期的慢查询统计
     * @param int $days 保留天数
     */
    public static function cleanupOldStats($days = 30)
    {
        try {
            for ($i = $days; $i <= 365; $i++) {
                $date = date('Y-m-d', strtotime("-{$i} days"));
                $cacheKey = self::CACHE_PREFIX . 'stats:' . $date;
                Cache::rm($cacheKey);
            }
        } catch (Exception $e) {
            Log::record('清理慢查询统计异常: ' . $e->getMessage(), 'error');
        }
    }
    
    /**
     * 获取数据库性能指标
     * @return array
     */
    public static function getDatabasePerformance()
    {
        try {
            // 获取MySQL状态信息
            $slowQueries = Db::query('SHOW STATUS LIKE "Slow_queries"');
            $connections = Db::query('SHOW STATUS LIKE "Threads_connected"');
            $qcacheHits = Db::query('SHOW STATUS LIKE "Qcache_hits"');
            $qcacheInserts = Db::query('SHOW STATUS LIKE "Qcache_inserts"');
            
            $slowQueryCount = isset($slowQueries[0]['Value']) ? (int)$slowQueries[0]['Value'] : 0;
            $connectionCount = isset($connections[0]['Value']) ? (int)$connections[0]['Value'] : 0;
            $hits = isset($qcacheHits[0]['Value']) ? (int)$qcacheHits[0]['Value'] : 0;
            $inserts = isset($qcacheInserts[0]['Value']) ? (int)$qcacheInserts[0]['Value'] : 0;
            
            $hitRate = ($hits + $inserts) > 0 ? round($hits / ($hits + $inserts) * 100, 2) : 0;
            
            return [
                'slow_queries' => $slowQueryCount,
                'connections' => $connectionCount,
                'query_cache_hit_rate' => $hitRate,
                'monitor_enabled' => self::$enabled,
                'threshold' => config('database.slow_threshold') ?: self::SLOW_THRESHOLD,
            ];
        } catch (Exception $e) {
            return [
                'slow_queries' => 0,
                'connections' => 0,
                'query_cache_hit_rate' => 0,
                'monitor_enabled' => self::$enabled,
                'threshold' => self::SLOW_THRESHOLD,
                'error' => $e->getMessage(),
            ];
        }
    }
}