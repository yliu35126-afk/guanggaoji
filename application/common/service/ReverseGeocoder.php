<?php

namespace app\common\service;

use think\Log;

/**
 * ReverseGeocoder
 * 将经纬度反向解析为省市区等中文行政区划名称。
 * 优先使用可配置的国内服务（高德/腾讯），无配置时回退到 Nominatim。
 */
class ReverseGeocoder
{
    /**
     * @param float $lat
     * @param float $lon
     * @return array {country, province, city, district, location}
     */
    public static function reverse(float $lat, float $lon): array
    {
        // 优先尝试高德
        $amapKey = getenv('AMAP_KEY') ?: '';
        if ($amapKey) {
            $res = self::reverseByAmap($lat, $lon, $amapKey);
            if (!empty($res)) { return $res; }
        }

        // 再尝试腾讯
        $tencentKey = getenv('TENCENT_LBS_KEY') ?: '';
        if ($tencentKey) {
            $res = self::reverseByTencent($lat, $lon, $tencentKey);
            if (!empty($res)) { return $res; }
        }

        // 兜底使用 Nominatim（开源、无需密钥）
        return self::reverseByNominatim($lat, $lon);
    }

    private static function reverseByAmap(float $lat, float $lon, string $key): array
    {
        try {
            $url = 'https://restapi.amap.com/v3/geocode/regeo?key=' . urlencode($key) . '&location=' . urlencode($lon . ',' . $lat) . '&extensions=base&radius=1000&batch=false&roadlevel=0';
            $resp = self::httpGet($url);
            if (!$resp) return [];
            $data = json_decode($resp, true);
            if (!is_array($data) || !isset($data['regeocode']['addressComponent'])) return [];
            $addr = $data['regeocode']['addressComponent'];
            return [
                'country' => isset($addr['country']) ? (string)$addr['country'] : '',
                'province' => isset($addr['province']) ? (string)$addr['province'] : '',
                'city' => isset($addr['city']) ? (is_array($addr['city']) ? ($addr['city']['name'] ?? '') : (string)$addr['city']) : '',
                'district' => isset($addr['district']) ? (string)$addr['district'] : '',
                'location' => ($data['regeocode']['formatted_address'] ?? '')
            ];
        } catch (\Throwable $e) {
            Log::warning('ReverseGeocoder AMap 异常: ' . $e->getMessage());
            return [];
        }
    }

    private static function reverseByTencent(float $lat, float $lon, string $key): array
    {
        try {
            $url = 'https://apis.map.qq.com/ws/geocoder/v1/?location=' . urlencode($lat . ',' . $lon) . '&key=' . urlencode($key) . '&get_poi=0';
            $resp = self::httpGet($url);
            if (!$resp) return [];
            $data = json_decode($resp, true);
            if (!is_array($data) || !isset($data['result']['address_component'])) return [];
            $addr = $data['result']['address_component'];
            return [
                'country' => isset($addr['nation']) ? (string)$addr['nation'] : '',
                'province' => isset($addr['province']) ? (string)$addr['province'] : '',
                'city' => isset($addr['city']) ? (string)$addr['city'] : '',
                'district' => isset($addr['district']) ? (string)$addr['district'] : '',
                'location' => ($data['result']['address'] ?? '')
            ];
        } catch (\Throwable $e) {
            Log::warning('ReverseGeocoder Tencent 异常: ' . $e->getMessage());
            return [];
        }
    }

    private static function reverseByNominatim(float $lat, float $lon): array
    {
        try {
            $url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&lat=' . urlencode($lat) . '&lon=' . urlencode($lon) . '&zoom=12&addressdetails=1';
            $resp = self::httpGet($url, [
                'User-Agent: DeviceSystem/1.0 ReverseGeocoder'
            ]);
            if (!$resp) return [];
            $data = json_decode($resp, true);
            if (!is_array($data) || !isset($data['address'])) return [];
            $addr = $data['address'];
            // Nominatim 字段命名可能因地而异，尝试多个候选字段
            $country = (string)($addr['country'] ?? '');
            $province = (string)($addr['state'] ?? ($addr['region'] ?? ''));
            $city = (string)($addr['city'] ?? ($addr['town'] ?? ($addr['municipality'] ?? ($addr['county'] ?? ''))));
            $district = (string)($addr['district'] ?? ($addr['county'] ?? ($addr['suburb'] ?? '')));
            return [
                'country' => $country,
                'province' => $province,
                'city' => $city,
                'district' => $district,
                'location' => (string)($data['display_name'] ?? '')
            ];
        } catch (\Throwable $e) {
            Log::warning('ReverseGeocoder Nominatim 异常: ' . $e->getMessage());
            return [];
        }
    }

    private static function httpGet(string $url, array $headers = []): ?string
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        if (!empty($headers)) {
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
        }
        curl_setopt($ch, CURLOPT_TIMEOUT, 6);
        $resp = curl_exec($ch);
        $errno = curl_errno($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($errno !== 0 || !$resp || $status < 200 || $status >= 300) { return null; }
        return $resp;
    }
}