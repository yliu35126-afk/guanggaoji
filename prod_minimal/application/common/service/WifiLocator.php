<?php

namespace app\common\service;

use think\Log;

/**
 * WifiLocator
 * 使用 WiFi 接入点信息进行地理定位（通过 Mozilla Location Service）。
 *
 * 输入：形如 [{ macAddress:"xx:xx:xx:xx:xx:xx", signalStrength:-45 }, ...]
 * 返回：['lat' => float, 'lon' => float, 'accuracy' => float, 'source' => 'mls'] 或空数组。
 */
class WifiLocator
{
    /**
     * @param array $wifiAccessPoints WiFi 接入点列表（BSSID/信号强度）
     * @return array {lat, lon, accuracy, source} 或空数组
     */
    public static function locate(array $wifiAccessPoints): array
    {
        try {
            $points = [];
            foreach ($wifiAccessPoints as $ap) {
                // 兼容多种字段命名
                $mac = isset($ap['macAddress']) ? $ap['macAddress'] : (isset($ap['mac']) ? $ap['mac'] : (isset($ap['bssid']) ? $ap['bssid'] : ''));
                $sig = isset($ap['signalStrength']) ? $ap['signalStrength'] : (isset($ap['signal']) ? $ap['signal'] : null);
                $mac = trim((string)$mac);
                if ($mac === '') { continue; }
                $item = ['macAddress' => $mac];
                if ($sig !== null) { $item['signalStrength'] = (int)$sig; }
                $points[] = $item;
            }

            if (empty($points)) { return []; }

            $url = 'https://location.services.mozilla.com/v1/geolocate?key=geoclue';
            $payload = json_encode(['wifiAccessPoints' => $points]);

            $ch = curl_init($url);
            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
            curl_setopt($ch, CURLOPT_POST, true);
            curl_setopt($ch, CURLOPT_HTTPHEADER, [
                'Content-Type: application/json',
                'User-Agent: DeviceSystem/1.0 WifiLocator'
            ]);
            curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
            curl_setopt($ch, CURLOPT_TIMEOUT, 6);
            $resp = curl_exec($ch);
            $errno = curl_errno($ch);
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            if ($errno !== 0 || !$resp || $status < 200 || $status >= 300) {
                Log::warning('WifiLocator MLS 请求失败: errno=' . $errno . ', status=' . $status);
                return [];
            }

            $data = json_decode($resp, true);
            if (!is_array($data)) { return []; }
            if (isset($data['location']['lat']) && isset($data['location']['lng'])) {
                return [
                    'lat' => (float)$data['location']['lat'],
                    'lon' => (float)$data['location']['lng'],
                    'accuracy' => isset($data['accuracy']) ? (float)$data['accuracy'] : null,
                    'source' => 'mls'
                ];
            }
            return [];
        } catch (\Throwable $e) {
            Log::warning('WifiLocator 异常: ' . $e->getMessage());
            return [];
        }
    }
}