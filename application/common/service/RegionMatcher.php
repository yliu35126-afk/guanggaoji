<?php

namespace app\common\service;

use think\Db;
use think\Log;

/**
 * RegionMatcher
 * 从中文省/市名称匹配到系统使用的地区代码（fa_area.id）。
 * 主要用于将 IP 归属地首次绑定到设备的省市编码。
 */
class RegionMatcher
{
    /**
     * 根据国家、省、市名称匹配地区代码
     * 返回值示例：['province_code' => 110000_id, 'city_code' => 110100_id]
     * 注意：这里的 code 是 fa_area 表中的主键 id，而非六位行政代码。
     */
    public static function matchProvinceCity(?string $country, ?string $provinceName, ?string $cityName): array
    {
        $result = [
            'province_code' => null,
            'city_code' => null,
            'district_code' => null,
        ];

        try {
            // 仅在中国范围内做匹配
            $country = trim((string)$country);
            if ($country !== '' && $country !== '中国' && stripos($country, 'China') === false) {
                return $result;
            }

            // 省份匹配
            $provId = self::findProvinceId($provinceName);
            if ($provId) {
                $result['province_code'] = $provId;
            }

            // 城市匹配（优先在该省下匹配）
            $cityId = self::findCityId($cityName, $provId);
            if ($cityId) {
                $result['city_code'] = $cityId;
            }

            return $result;
        } catch (\Throwable $e) {
            Log::warning('RegionMatcher 匹配异常: ' . $e->getMessage());
            return $result;
        }
    }

    /**
     * 根据国家、省、市、区县名称匹配至 fa_area 的编码
     */
    public static function matchProvinceCityDistrict(?string $country, ?string $provinceName, ?string $cityName, ?string $districtName): array
    {
        $res = self::matchProvinceCity($country, $provinceName, $cityName);
        try {
            $cityId = $res['city_code'] ?? null;
            if ($cityId) {
                $distId = self::findDistrictId($districtName, $cityId);
                if ($distId) { $res['district_code'] = $distId; }
            }
        } catch (\Throwable $e) { Log::warning('RegionMatcher 匹配区县异常: ' . $e->getMessage()); }
        return $res;
    }

    private static function findProvinceId(?string $name): ?int
    {
        $name = self::normalizeProvinceName($name);
        if ($name === '') {
            return null;
        }

        // 精确匹配
        $row = Db::name('area')->where(['level' => 1, 'name' => $name])->find();
        if ($row) return (int)$row['id'];

        // 模糊匹配：以省名开头
        $row = Db::name('area')->where('level', 1)->where('name', 'like', $name . '%')->order('id asc')->find();
        if ($row) return (int)$row['id'];

        // 去掉常见后缀再匹配
        $fallback = self::stripSuffix($name, ['省', '市', '自治区', '特别行政区']);
        if ($fallback !== $name) {
            $row = Db::name('area')->where(['level' => 1, 'name' => $fallback])->find();
            if ($row) return (int)$row['id'];
            $row = Db::name('area')->where('level', 1)->where('name', 'like', $fallback . '%')->order('id asc')->find();
            if ($row) return (int)$row['id'];
        }

        // 特殊省份兜底映射
        $map = [
            '内蒙古' => '内蒙古自治区',
            '广西' => '广西壮族自治区',
            '宁夏' => '宁夏回族自治区',
            '新疆' => '新疆维吾尔自治区',
            '西藏' => '西藏自治区',
            '香港' => '香港特别行政区',
            '澳门' => '澳门特别行政区',
        ];
        if (isset($map[$name])) {
            $row = Db::name('area')->where(['level' => 1, 'name' => $map[$name]])->find();
            if ($row) return (int)$row['id'];
        }

        return null;
    }

    private static function findCityId(?string $name, ?int $provId): ?int
    {
        $name = self::normalizeCityName($name);
        if ($name === '') {
            return null;
        }

        // 先在指定省下精确匹配
        if ($provId) {
            $row = Db::name('area')->where(['level' => 2, 'pid' => $provId, 'name' => $name])->find();
            if ($row) return (int)$row['id'];

            // 省内模糊匹配
            $row = Db::name('area')->where('level', 2)->where('pid', $provId)->where('name', 'like', $name . '%')->order('id asc')->find();
            if ($row) return (int)$row['id'];
        }

        // 全局范围兜底匹配
        $row = Db::name('area')->where(['level' => 2, 'name' => $name])->find();
        if ($row) return (int)$row['id'];
        $row = Db::name('area')->where('level', 2)->where('name', 'like', $name . '%')->order('id asc')->find();
        if ($row) return (int)$row['id'];

        // 常见后缀去除后再试
        $fallback = self::stripSuffix($name, ['市', '地区', '盟', '自治州']);
        if ($fallback !== $name) {
            if ($provId) {
                $row = Db::name('area')->where(['level' => 2, 'pid' => $provId, 'name' => $fallback])->find();
                if ($row) return (int)$row['id'];
            }
            $row = Db::name('area')->where(['level' => 2, 'name' => $fallback])->find();
            if ($row) return (int)$row['id'];
        }

        return null;
    }

    private static function findDistrictId(?string $name, ?int $cityId): ?int
    {
        $name = self::normalizeDistrictName($name);
        if ($name === '' || !$cityId) {
            return null;
        }

        // 指定城市下精确匹配
        $row = Db::name('area')->where(['level' => 3, 'pid' => $cityId, 'name' => $name])->find();
        if ($row) return (int)$row['id'];

        // 城市下模糊匹配
        $row = Db::name('area')->where('level', 3)->where('pid', $cityId)->where('name', 'like', $name . '%')->order('id asc')->find();
        if ($row) return (int)$row['id'];

        // 常见后缀去除再试
        $fallback = self::stripSuffix($name, ['区','县','市','旗']);
        if ($fallback !== $name) {
            $row = Db::name('area')->where(['level' => 3, 'pid' => $cityId, 'name' => $fallback])->find();
            if ($row) return (int)$row['id'];
            $row = Db::name('area')->where('level', 3)->where('pid', $cityId)->where('name', 'like', $fallback . '%')->order('id asc')->find();
            if ($row) return (int)$row['id'];
        }

        return null;
    }

    private static function normalizeProvinceName(?string $name): string
    {
        $name = trim((string)$name);
        // 去掉多余空格与常见描述
        $name = str_replace(['省', '市辖区'], ['', ''], $name);
        return $name;
    }

    private static function normalizeCityName(?string $name): string
    {
        $name = trim((string)$name);
        // 去掉尾部“市”等
        $name = preg_replace('/(市辖区|市|地区|盟|自治州)$/u', '', $name);
        return $name;
    }

    private static function normalizeDistrictName(?string $name): string
    {
        $name = trim((string)$name);
        $name = preg_replace('/(市辖区|区|县|市|旗)$/u', '', $name);
        return $name;
    }

    private static function stripSuffix(string $name, array $suffixes): string
    {
        foreach ($suffixes as $suf) {
            if (mb_substr($name, -mb_strlen($suf)) === $suf) {
                return mb_substr($name, 0, mb_strlen($name) - mb_strlen($suf));
            }
        }
        return $name;
    }
}