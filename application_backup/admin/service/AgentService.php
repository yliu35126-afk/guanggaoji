<?php

namespace app\admin\service;

use think\Db;

/**
 * AgentService
 * 提供省/市/区三级地区数据查询服务，从标准的fa_area表获取数据
 */
class AgentService
{
    /**
     * 获取省份列表
     * 返回形如 [ ['code'=>'1','name'=>'北京市'], ... ]
     *
     * @return array
     */
    public function getProvinceList(): array
    {
        // 从fa_area表获取省级数据（level=1, pid=0）
        $rows = Db::name('area')
            ->where('level', 1)
            ->where('pid', 0)
            ->field('id AS code, name')
            ->order('id', 'asc')
            ->select();

        return $rows ?: [];
    }

    /**
     * 根据省份ID获取城市列表
     * @param string $provinceId
     * @return array
     */
    public function getCityList(string $provinceId): array
    {
        if ($provinceId === '' || !is_numeric($provinceId)) {
            return [];
        }

        // 从fa_area表获取市级数据（level=2, pid=省份ID）
        $rows = Db::name('area')
            ->where('level', 2)
            ->where('pid', $provinceId)
            ->field('id AS code, name')
            ->order('id', 'asc')
            ->select();

        return $rows ?: [];
    }

    /**
     * 根据城市ID获取区县列表
     * @param string $cityId
     * @return array
     */
    public function getDistrictList(string $cityId): array
    {
        if ($cityId === '' || !is_numeric($cityId)) {
            return [];
        }

        // 从fa_area表获取区县级数据（level=3, pid=城市ID）
        $rows = Db::name('area')
            ->where('level', 3)
            ->where('pid', $cityId)
            ->field('id AS code, name')
            ->order('id', 'asc')
            ->select();

        return $rows ?: [];
    }


    /**
     * 从 fastadmin-citypicker 数据源导入三级行政区到 fa_area
     * - 仅在 fa_area.level=3 为空时执行
     * - 使用事务，确保无乱码（连接已为 utf8）
     * @return array
     */
    public function importAreasFromCityPickerData(): array
    {
        try {
            // 若已存在区县数据，则跳过
            $existsLevel3 = (int) Db::name('area')->where('level', 3)->count();
            if ($existsLevel3 > 0) {
                return ['skipped' => true, 'reason' => 'level3 already exists', 'level3' => $existsLevel3];
            }

            // 数据文件路径
            $root = dirname(dirname(dirname(__DIR__))); // 到项目根目录
            $file = $root . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'libs' . DIRECTORY_SEPARATOR . 'fastadmin-citypicker' . DIRECTORY_SEPARATOR . 'dist' . DIRECTORY_SEPARATOR . 'js' . DIRECTORY_SEPARATOR . 'city-picker.data.js';
            if (!is_file($file)) {
                return ['error' => 'city-picker.data.js not found', 'path' => $file];
            }
            $content = file_get_contents($file);
            if ($content === false || $content === '') {
                return ['error' => 'failed to read city-picker.data.js'];
            }

            // 提取省份列表（86分组中所有 {code:'xxxxxx', address:'名称'}）
            $provMatches = [];
            preg_match_all("/{\\s*code:\\s*'(\\d{6})',\\s*address:\\s*'([^']+)'\\s*}/u", $content, $provMatches, PREG_SET_ORDER);
            if (empty($provMatches)) {
                return ['error' => 'no provinces parsed from data'];
            }

            Db::startTrans();
            try {
                $provCodeToId = [];
                $cityCodeToId = [];
                $provNames = [];
                $inserted = [
                    'province' => 0,
                    'city' => 0,
                    'district' => 0,
                ];

                // 插入省份 level=1，pid=0
                foreach ($provMatches as $m) {
                    $code = $m[1];
                    $name = $m[2];
                    // 避免重复：按 name+level 判断是否已存在
                    $exists = Db::name('area')->where(['name' => $name, 'level' => 1])->find();
                    if ($exists) {
                        $provId = (int) $exists['id'];
                    } else {
                        $provId = Db::name('area')->insertGetId([
                            'pid' => 0,
                            'shortname' => $name,
                            'name' => $name,
                            'mergename' => $name,
                            'level' => 1,
                            'pinyin' => null,
                            'code' => null,
                            'zip' => null,
                            'first' => null,
                            'lng' => null,
                            'lat' => null,
                        ]);
                        $inserted['province']++;
                    }
                    $provCodeToId[$code] = $provId;
                    $provNames[$code] = $name;
                }

                // 解析每个省份的城市映射块 "<provCode>": { "cityCode": "cityName", ... }
                foreach ($provCodeToId as $provCode => $provId) {
                    $blockRegex = '/"' . $provCode . '"\s*:\s*\{([\\s\\S]*?)\}/u';
                    if (preg_match($blockRegex, $content, $blk)) {
                        $pairsRegex = '/"(\\d{6})"\s*:\s*"([^"]+)"/u';
                        preg_match_all($pairsRegex, $blk[1], $cityMatches, PREG_SET_ORDER);
                        foreach ($cityMatches as $cm) {
                            $cityCode = $cm[1];
                            $cityName = $cm[2];
                            // 避免重复：按 name+level+pid 判断
                            $exists = Db::name('area')->where(['name' => $cityName, 'level' => 2, 'pid' => $provId])->find();
                            if ($exists) {
                                $cityId = (int) $exists['id'];
                            } else {
                                $cityId = Db::name('area')->insertGetId([
                                    'pid' => $provId,
                                    'shortname' => $cityName,
                                    'name' => $cityName,
                                    'mergename' => ($provNames[$provCode] ?? '') . ',' . $cityName,
                                    'level' => 2,
                                    'pinyin' => null,
                                    'code' => null,
                                    'zip' => null,
                                    'first' => null,
                                    'lng' => null,
                                    'lat' => null,
                                ]);
                                $inserted['city']++;
                            }
                            $cityCodeToId[$cityCode] = $cityId;
                        }
                    }
                }

                // 解析每个城市的区县映射块 "<cityCode>": { "districtCode": "districtName", ... }
                foreach ($cityCodeToId as $cityCode => $cityId) {
                    $blockRegex = '/"' . $cityCode . '"\s*:\s*\{([\\s\\S]*?)\}/u';
                    if (preg_match($blockRegex, $content, $blk)) {
                        $pairsRegex = '/"(\\d{6})"\s*:\s*"([^"]+)"/u';
                        preg_match_all($pairsRegex, $blk[1], $distMatches, PREG_SET_ORDER);
                        foreach ($distMatches as $dm) {
                            $distName = $dm[2];
                            // 避免重复：按 name+level+pid 判断
                            $exists = Db::name('area')->where(['name' => $distName, 'level' => 3, 'pid' => $cityId])->find();
                            if ($exists) {
                                continue;
                            }
                            Db::name('area')->insert([
                                'pid' => $cityId,
                                'shortname' => $distName,
                                'name' => $distName,
                                'mergename' => $distName,
                                'level' => 3,
                                'pinyin' => null,
                                'code' => null,
                                'zip' => null,
                                'first' => null,
                                'lng' => null,
                                'lat' => null,
                            ]);
                            $inserted['district']++;
                        }
                    }
                }

                Db::commit();
                // 返回最新统计
                $counts = [
                    'total' => (int) Db::name('area')->count(),
                    'level1' => (int) Db::name('area')->where('level', 1)->count(),
                    'level2' => (int) Db::name('area')->where('level', 2)->count(),
                    'level3' => (int) Db::name('area')->where('level', 3)->count(),
                ];
                return ['inserted' => $inserted, 'counts' => $counts];
            } catch (\Exception $ie) {
                Db::rollback();
                return ['error' => $ie->getMessage()];
            }
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }
    /**
     * 获取可选管理员列表（供下拉框使用）
     * 仅返回启用状态管理员，字段：id, username, nickname
     * @return array
     */
    public function getAdminList(): array
    {
        $rows = Db::name('admin')
            ->where('status', 'normal')
            ->field('id,username,nickname')
            ->order('id', 'asc')
            ->select();
        return $rows ?: [];
    }

    /**
     * 获取代理状态选项列表
     * @return array
     */
    public function getStatusList(): array
    {
        $model = model('Agent');
        if (method_exists($model, 'getStatusList')) {
            return $model->getStatusList();
        }
        // 兜底，保持与模型定义一致
        return [
            'normal' => __('Normal'),
            'disabled' => __('Disabled'),
        ];
    }

    /**
     * 获取数据库字符集与排序规则（用于无乱码校验）
     * @return array
     */
    public function getCharsetInfo(): array
    {
        try {
            $cs = Db::query("SHOW VARIABLES LIKE 'character_set_server'");
            $coll = Db::query("SHOW VARIABLES LIKE 'collation_server'");
            $charset = null;
            $collation = null;
            if ($cs && isset($cs[0])) {
                $charset = $cs[0]['Value'] ?? $cs[0]['value'] ?? null;
            }
            if ($coll && isset($coll[0])) {
                $collation = $coll[0]['Value'] ?? $coll[0]['value'] ?? null;
            }
            return [
                'character_set_server' => $charset,
                'collation_server' => $collation,
            ];
        } catch (\Exception $e) {
            return ['error' => $e->getMessage()];
        }
    }

    /**
     * 检查 fa_area 表存在性和分级数据量
     * @return array
     */
    public function getAreaStats(): array
    {
        try {
            $exists = Db::query("SHOW TABLES LIKE 'fa_area'");
            $has = !empty($exists);
            $counts = [
                'total' => 0,
                'level1' => 0,
                'level2' => 0,
                'level3' => 0,
            ];
            if ($has) {
                $counts['total'] = (int) Db::name('area')->count();
                $counts['level1'] = (int) Db::name('area')->where('level', 1)->count();
                $counts['level2'] = (int) Db::name('area')->where('level', 2)->count();
                $counts['level3'] = (int) Db::name('area')->where('level', 3)->count();
            }
            return ['exists' => $has, 'counts' => $counts];
        } catch (\Exception $e) {
            return ['exists' => false, 'error' => $e->getMessage()];
        }
    }
}