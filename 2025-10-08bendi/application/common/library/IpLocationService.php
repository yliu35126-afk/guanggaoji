<?php

namespace app\common\library;

use think\Cache;
use think\Log;

/**
 * IP归属地解析服务
 * 提供基于外部HTTP接口的解析，并带有本地缓存与多源兜底。
 */
class IpLocationService
{
    /**
     * 解析IP归属地
     * 返回结构：[
     *   'location' => '省 市 ISP',
     *   'country'  => '中国',
     *   'province' => '省',
     *   'city'     => '市',
     *   'isp'      => '运营商',
     *   'source'   => 'pconline' | 'ip-api' | 'none',
     * ]
     */
    public static function resolve($ip)
    {
        $empty = [
            'location' => '-',
            'country'  => '',
            'province' => '',
            'city'     => '',
            'isp'      => '',
            'source'   => 'none',
        ];

        if (!is_string($ip) || $ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return $empty;
        }

        $cacheKey = 'ip_location_' . $ip;
        try {
            $cached = Cache::get($cacheKey);
            if (is_array($cached) && isset($cached['location'])) {
                return $cached;
            }
        } catch (\Throwable $e) {
            // 忽略缓存异常
        }

        // 方案一：pconline 接口（国内可用）
        $result = self::queryPconline($ip);
        if (!$result) {
            // 方案二：ip-api.com 接口（国际通用）
            $result = self::queryIpApi($ip);
        }

        if (!$result) {
            $result = $empty;
        }

        // 写缓存（7天）
        try {
            Cache::set($cacheKey, $result, 7 * 24 * 3600);
        } catch (\Throwable $e) {
            // 忽略缓存异常
        }

        return $result;
    }

    private static function queryPconline($ip)
    {
        $url = 'https://whois.pconline.com.cn/ipJson.jsp?json=true&ip=' . urlencode($ip);
        try {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 3,
                    'header'  => "User-Agent: Mozilla/5.0\r\nAccept: application/json\r\n",
                ],
                'https' => [
                    'timeout' => 3,
                    'header'  => "User-Agent: Mozilla/5.0\r\nAccept: application/json\r\n",
                ],
            ]);
            $resp = @file_get_contents($url, false, $ctx);
            if (!$resp) {
                return null;
            }
            $data = @json_decode($resp, true);
            if (!is_array($data)) {
                return null;
            }
            // 返回字段：addr/pro/city/operator
            $province = isset($data['pro']) ? trim($data['pro']) : '';
            $city     = isset($data['city']) ? trim($data['city']) : '';
            $isp      = isset($data['operator']) ? trim($data['operator']) : '';
            $location = isset($data['addr']) ? trim($data['addr']) : '';
            if ($location === '') {
                $parts = array_filter([$province, $city, $isp]);
                $location = $parts ? implode(' ', $parts) : '-';
            }
            return [
                'location' => $location,
                'country'  => '中国',
                'province' => $province,
                'city'     => $city,
                'isp'      => $isp,
                'source'   => 'pconline',
            ];
        } catch (\Throwable $e) {
            Log::notice('pconline IP归属地查询失败: ' . $e->getMessage());
            return null;
        }
    }

    private static function queryIpApi($ip)
    {
        $url = 'http://ip-api.com/json/' . urlencode($ip) . '?lang=zh-CN&fields=status,country,regionName,city,isp';
        try {
            $ctx = stream_context_create([
                'http' => [
                    'timeout' => 3,
                    'header'  => "User-Agent: Mozilla/5.0\r\nAccept: application/json\r\n",
                ],
            ]);
            $resp = @file_get_contents($url, false, $ctx);
            if (!$resp) {
                return null;
            }
            $data = @json_decode($resp, true);
            if (!is_array($data) || ($data['status'] ?? '') !== 'success') {
                return null;
            }
            $country  = trim($data['country'] ?? '');
            $province = trim($data['regionName'] ?? '');
            $city     = trim($data['city'] ?? '');
            $isp      = trim($data['isp'] ?? '');
            $parts    = array_filter([$country, $province, $city, $isp]);
            $location = $parts ? implode(' ', $parts) : '-';
            return [
                'location' => $location,
                'country'  => $country,
                'province' => $province,
                'city'     => $city,
                'isp'      => $isp,
                'source'   => 'ip-api',
            ];
        } catch (\Throwable $e) {
            Log::notice('ip-api IP归属地查询失败: ' . $e->getMessage());
            return null;
        }
    }
}