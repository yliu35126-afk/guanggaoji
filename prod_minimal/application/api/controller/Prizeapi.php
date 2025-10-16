<?php

namespace app\api\controller;

use app\common\controller\Api;

/**
 * 奖品接口
 */
class Prizeapi extends Api
{

    // 无需登录的接口
    protected $noNeedLogin = ['test', 'list', 'detail', 'random', 'stats', 'list_fenrun', 'reset_stock'];
    // 无需鉴权的接口
    protected $noNeedRight = ['test', 'list', 'detail', 'random', 'stats', 'list_fenrun', 'reset_stock'];

    /**
     * 测试接口连通性
     */
    public function test()
    {
        $this->success('奖品API接口连通正常', ['time' => time()]);
    }

    /**
     * 获取奖品列表
     */
    public function list()
    {
        // 获取参数
        $page = $this->request->param('page', 1, 'intval');
        $limit = $this->request->param('limit', 10, 'intval');
        $status = $this->request->param('status', null);
        $device_id = $this->request->param('device_id', ''); // 必需的设备ID参数
        $config_id = $this->request->param('config_id', 0, 'intval'); // 分润配置ID参数

        try {
            // 强制要求设备ID参数
            if (empty($device_id)) {
                return json(['code' => 0, 'msg' => '缺少必需参数：device_id', 'data' => null]);
            }

            // 要求提供config_id参数；若缺省则尝试根据设备当前展示配置兜底
            if (empty($config_id)) {
                \think\Log::warning('Prizeapi::list 缺少config_id参数，尝试根据设备currentConfig兜底');
                $cc = (new \app\api\controller\Device())->currentConfig();
                $ccData = null;
                if ($cc instanceof \think\response\Json) {
                    $ccPayload = $cc->getData();
                    if (is_array($ccPayload) && isset($ccPayload['data'])) { $ccData = $ccPayload['data']; }
                }
                if (is_array($ccData) && !empty($ccData['config_id'])) {
                    $config_id = intval($ccData['config_id']);
                } else {
                    return json(['code' => 0, 'msg' => '缺少参数：config_id', 'data' => null]);
                }
            }

            // 检查设备信息
            $device = \think\Db::name('device')->where('device_id', $device_id)->find();
            
            if (!$device) {
                return json(['code' => 0, 'msg' => '设备不存在', 'data' => null]);
            }

            // 调试设备允许不绑定分润配置（开发联调用）
            $isDebugDevice = !empty($device['is_debug']) && (int)$device['is_debug'] === 1;

            // 设备未绑定分润配置时，使用默认演示模板 config_id=26 兜底（小程序需要16格展示）
            if (empty($device['profit_config_ids'])) {
                $defaultConfigId = 26;
                \think\Log::info("[PrizeAPI] device {$device_id} 未绑定分润配置，使用默认展示模板 config_id={$defaultConfigId}");
                $config_id = $defaultConfigId;
            }

            // 解析分润配置ID数组
            $profitConfigIds = [];
            if (!empty($device['profit_config_ids'])) {
                $profitConfigIds = json_decode($device['profit_config_ids'], true);
            }
            $hasBinding = is_array($profitConfigIds) && !empty($profitConfigIds);

            // 获取指定分润配置中的奖品数据
            $profitConfig = \think\Db::name('profit_config')->where('id', $config_id)->find();
            
            if (!$profitConfig || empty($profitConfig['config_data'])) {
                return json(['code' => 0, 'msg' => '指定分润配置数据异常，无法获取奖品', 'data' => null]);
            }

            // 绑定校验与默认规则
            if ($hasBinding) {
                $profitConfigIdsInt = array_map('intval', (array)$profitConfigIds);
                if (!in_array(intval($config_id), $profitConfigIdsInt) && !$isDebugDevice) {
                    return json(['code' => 0, 'msg' => '该分润配置不属于此设备', 'data' => null]);
                }
            } else if (!$isDebugDevice) {
                // 未绑定：仅允许默认配置
                $isDefault = false;
                if (!empty($profitConfig['config_data'])) {
                    try { $cfg = json_decode($profitConfig['config_data'], true) ?: []; } catch (\Throwable $e) { $cfg = []; }
                    $isDefault = isset($cfg['isDefault']) && $cfg['isDefault'];
                }
                if (!$isDefault) {
                    return json(['code' => 0, 'msg' => '设备未绑定分润配置，仅允许默认配置访问', 'data' => null]);
                }
            }

            // 解析配置中的奖品数据
            $configData = json_decode($profitConfig['config_data'], true);
            $merchantPrizes = [];
            $supplierPrizes = [];
            
            if (isset($configData['prizes'])) {
                // 获取商家奖品
                if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                    $merchantPrizes = $configData['prizes']['merchant']['data'];
                }
                
                // 获取供应商奖品
                if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                    $supplierPrizes = $configData['prizes']['supplier']['data'];
                }
            }

            // 使用统一的合并和排序工具类（包含去重逻辑）
            $allPrizes = \app\common\library\PrizeSortHelper::mergeAndSortPrizes($supplierPrizes, $merchantPrizes);

            if (empty($allPrizes)) {
                return json(['code' => 0, 'msg' => '指定分润配置中没有配置奖品', 'data' => null]);
            }

            // 根据status过滤（如果指定了）
            if ($status !== null) {
                $allPrizes = array_filter($allPrizes, function($prize) use ($status) {
                    // 优先以数据库真实状态为准
                    if (isset($prize['id'])) {
                        try {
                            $detail = \think\Db::name('prize')->where('id', intval($prize['id']))->field('status')->find();
                            if ($detail) {
                                return intval($detail['status']) === intval($status);
                            }
                        } catch (\Exception $e) {
                            // 忽略状态查询异常，回退到默认判断
                        }
                    }
                    return intval($status) === 1; // 默认启用
                });
            }

            // 过滤占位/默认产品（fallback图片）以及禁用的奖品
            $allPrizes = array_values(array_filter($allPrizes, function($prize) {
                // 占位图过滤 - 临时注释掉，允许fallback_prizes图片通过
                $img = '';
                if (isset($prize['image'])) { $img = (string)$prize['image']; }
                elseif (isset($prize['pic_url'])) { $img = (string)$prize['pic_url']; }
                elseif (isset($prize['prize_image'])) { $img = (string)$prize['prize_image']; }
                // $isFallbackImg = ($img !== '' && (strpos($img, '/assets/fallback_prizes/') !== false || strpos($img, 'fallback_prize_') !== false));
                // if ($isFallbackImg) {
                //     return false;
                // }
                // 禁用奖品过滤（以数据库真实状态为准）
                if (isset($prize['id'])) {
                    try {
                        $detail = \think\Db::name('prize')->where('id', intval($prize['id']))->field('status')->find();
                        if ($detail && intval($detail['status']) !== 1) {
                            return false;
                        }
                    } catch (\Exception $e) {
                        // 忽略查询异常，保留该奖品
                    }
                }
                return true;
            }));

            // 分页处理
            $count = count($allPrizes);
            $offset = ($page - 1) * $limit;
            $list = array_slice($allPrizes, $offset, $limit);
            
            // 在运行时记录设备最近使用的分润配置，供后台高亮
            try {
                $runtimePath = defined('RUNTIME_PATH') ? RUNTIME_PATH : (defined('ROOT_PATH') ? ROOT_PATH . 'runtime' . DIRECTORY_SEPARATOR : __DIR__ . '/../../../../runtime/');
                $storeDir = rtrim($runtimePath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . 'current_config';
                if (!is_dir($storeDir)) {
                    @mkdir($storeDir, 0755, true);
                }
                $filePath = $storeDir . DIRECTORY_SEPARATOR . 'device_' . md5((string)$device_id) . '.json';
                $record = [
                    'device_id' => (string)$device_id,
                    'config_id' => intval($config_id),
                    'config_name' => (string)($profitConfig['config_name'] ?? ''),
                    'lottery_amount' => isset($profitConfig['lottery_amount']) ? floatval($profitConfig['lottery_amount']) : 0,
                    'updated_at' => time()
                ];
                @file_put_contents($filePath, json_encode($record, JSON_UNESCAPED_UNICODE));
            } catch (\Exception $e) {
                \think\Log::warning('记录当前设备分润配置失败: ' . $e->getMessage());
            }
            
            // 格式化奖品数据并设置sort字段
            foreach ($list as $index => &$item) {
                // 尝试从数据库补齐价格与库存等字段
                try {
                    $prizeId = isset($item['id']) ? intval($item['id']) : 0;
                    if ($prizeId > 0) {
                        $detail = \think\Db::name('prize')
                            ->where('id', $prizeId)
                            ->where('status', 1)
                            ->field('prize_name,prize_image,original_price,activity_price,stock_quantity,status')
                            ->find();
                        if ($detail) {
                            // 名称与图片补齐
                            if (!isset($item['name']) || trim((string)$item['name']) === '') {
                                $item['name'] = isset($detail['prize_name']) ? (string)$detail['prize_name'] : '';
                            }
                            if ((empty($item['image']) && empty($item['pic_url']) && empty($item['prize_image'])) && !empty($detail['prize_image'])) {
                                $item['image'] = (string)$detail['prize_image'];
                            }
                            if (!isset($item['original_price']) || $item['original_price'] === '0.00') {
                                $item['original_price'] = isset($detail['original_price']) ? (string)$detail['original_price'] : '0.00';
                            }
                            if (!isset($item['activity_price']) || $item['activity_price'] === '0.00') {
                                $item['activity_price'] = isset($detail['activity_price']) ? (string)$detail['activity_price'] : '0.00';
                            }
                            if (!isset($item['stock_quantity'])) {
                                $item['stock_quantity'] = isset($detail['stock_quantity']) ? intval($detail['stock_quantity']) : 0;
                            }
                            if (!isset($item['status'])) {
                                $item['status'] = $detail['status'];
                            }
                        }
                    }
                } catch (\Exception $e) {
                    // 忽略补齐异常，使用默认值
                }
                $item['status_text'] = '启用'; // 分润配置中的奖品都认为是启用状态
                // 确保必要字段存在
                if (!isset($item['original_price'])) $item['original_price'] = '0.00';
                if (!isset($item['activity_price'])) $item['activity_price'] = '0.00';
                if (!isset($item['probability'])) $item['probability'] = 10.0;
                // 提供统一的 price 字段，便于前端兼容显示
                if (!isset($item['price'])) {
                    $item['price'] = isset($item['activity_price']) ? floatval($item['activity_price']) : floatval($item['original_price']);
                }
                // 默认图片占位（演示用）：当奖品缺少图片字段时，使用可访问的占位图
                if (empty($item['image'])) {
                    $seed = isset($item['id']) ? intval($item['id']) : ($offset + $index + 1);
                    $item['image'] = 'https://picsum.photos/seed/' . $seed . '/300/300';
                }
                
                // 使用position字段作为sort值，如果没有position则按照偏移量+索引
                if (isset($item['position'])) {
                    $item['sort'] = $item['position'];
                } else {
                    $item['sort'] = $offset + $index;
                }

                // 统一图片URL：对相对路径补齐CDN前缀，兼容 image/pic_url/prize_image
                try {
                    $imgFields = ['image', 'pic_url', 'prize_image'];
                    foreach ($imgFields as $f) {
                        if (isset($item[$f]) && !empty($item[$f]) && !preg_match('/^https?:\/\//i', (string)$item[$f])) {
                            $item[$f] = cdnurl((string)$item[$f], true);
                        }
                    }
                } catch (\Exception $e) {
                    // 忽略图片前缀补齐异常
                }

                // 统一 name 字段：兼容 prize_name 与 name，缺失时提供安全默认值
                try {
                    $name = '';
                    if (isset($item['name']) && is_string($item['name']) && trim((string)$item['name']) !== '') {
                        $name = (string)$item['name'];
                    } elseif (isset($item['prize_name']) && is_string($item['prize_name']) && trim((string)$item['prize_name']) !== '') {
                        $name = (string)$item['prize_name'];
                    }
                    if ($name === '') {
                        $name = '未命名产品';
                    }
                    $item['name'] = $name;
                } catch (\Exception $e) {
                    $item['name'] = isset($item['prize_name']) ? (string)$item['prize_name'] : '未命名产品';
                }

                // 统一 supplier 字段为安全字符串（为空时给出默认值），减少前端兼容负担
                try {
                    if (!isset($item['supplier']) || $item['supplier'] === '' || $item['supplier'] === null) {
                        $typeVal = isset($item['type']) ? (string)$item['type'] : '';
                        $typeValLower = strtolower($typeVal);
                        if ($typeValLower === 'supplier') {
                            $item['supplier'] = '供应商';
                        } else if ($typeValLower === 'merchant') {
                            $item['supplier'] = '商家';
                        } else {
                            $item['supplier'] = '系统默认';
                        }
                    } else {
                        $item['supplier'] = (string)$item['supplier'];
                    }
                } catch (\Exception $e) {
                    $item['supplier'] = '系统默认';
                }

                // 统一 is_depleted 字段：库存<=0 视为耗尽（若缺失库存则给出默认充足库存）
                $defaultStock = $this->request->param('default_stock', 999, 'intval');
                if (!isset($item['stock_quantity']) || intval($item['stock_quantity']) < 0) {
                    $item['stock_quantity'] = $defaultStock;
                }
                $item['is_depleted'] = (intval($item['stock_quantity']) <= 0) ? 1 : 0;
            }
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'total' => $count,
                    'list' => $list,
                    'page' => $page,
                    'limit' => $limit
                ]
            ]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 获取奖品列表（分润配置专用）
     * 使用与list接口相同的正确排序方式
     */
    public function list_fenrun()
    {
        // 获取参数
        $page = 1; // 固定返回16个格子，无分页
        $limit = 16; // 统一三端：只需要16个
        $offset = ($page - 1) * $limit; // 用于计算排序与占位图种子
        $status = $this->request->param('status', null);
        $device_id = $this->request->param('device_id', ''); // 必需的设备ID参数
        $config_id = $this->request->param('config_id', 0, 'intval'); // 分润配置ID参数
        $allowFallback = $this->request->param('allow_fallback', 1, 'intval'); // 默认允许占位图在后台设备编辑页显示
    
        try {
            // 强制要求设备ID参数
            if (empty($device_id)) {
                return json(['code' => 0, 'msg' => '缺少必需参数：device_id', 'data' => null]);
            }
    
            // 强制要求config_id参数，缺省则报错（不允许默认回退）
            if (empty($config_id)) {
                return json(['code' => 0, 'msg' => '缺少必需参数：config_id', 'data' => null]);
            }
    
            // 检查设备信息
            $device = \think\Db::name('device')->where('device_id', $device_id)->find();
            
            if (!$device) {
                return json(['code' => 0, 'msg' => '设备不存在', 'data' => null]);
            }
    
            // 调试设备允许不绑定分润配置（开发联调用）
            $isDebugDevice = !empty($device['is_debug']) && (int)$device['is_debug'] === 1;
    
            // 检查设备是否绑定了分润配置（非调试设备严格校验）
            // 放宽校验：允许设备未绑定时按指定配置ID返回奖品（非调试设备亦可），仅记录警告日志
            if (empty($device['profit_config_ids']) && !$isDebugDevice) {
                \think\Log::warning('设备 ' . $device_id . ' 未绑定任何分润配置，已按指定 config_id=' . $config_id . ' 返回奖品');
            }
    
            // 解析分润配置ID数组（调试设备无此字段也可继续）
            $profitConfigIds = [];
            if (!empty($device['profit_config_ids'])) {
                $profitConfigIds = json_decode($device['profit_config_ids'], true);
            }
            if (empty($profitConfigIds) && !$isDebugDevice) {
                // 放宽处理：设备未配置或字段格式异常时不再直接报错，按传入的 config_id 回退查询奖品
                \think\Log::warning('设备 ' . $device_id . ' 分润配置字段为空或格式异常，已按指定 config_id=' . $config_id . ' 回退获取奖品');
                $profitConfigIds = [];
            }
    
            // 检查指定的config_id是否在设备绑定的分润配置中（调试设备放宽校验）
            $profitConfigIdsInt = array_map('intval', (array)$profitConfigIds);
            if (!in_array(intval($config_id), $profitConfigIdsInt) && !$isDebugDevice) {
                \think\Log::warning('设备 ' . $device_id . ' 未绑定指定分润配置ID ' . $config_id . '，允许放宽返回以保障前端可用');
            }
    
            // 获取指定分润配置中的奖品数据
            $profitConfig = \think\Db::name('profit_config')->where('id', $config_id)->find();

            // 分润配置不存在则报错；配置存在但 config_data 为空时不直接报错，走数据库回退逻辑
            if (!$profitConfig) {
                return json(['code' => 0, 'msg' => '分润配置不存在', 'data' => null]);
            }
    
            // 解析配置中的奖品数据
            // 当 config_data 为空或格式异常时，依然允许后续数据库回退逻辑工作（不再提前返回错误）
            $configData = [];
            if (!empty($profitConfig['config_data'])) {
                $decoded = json_decode($profitConfig['config_data'], true);
                if (is_array($decoded)) {
                    $configData = $decoded;
                }
            }
            $supplierPrizes = [];
            $merchantPrizes = [];
            // 记录价池金额与配置名称，供前端限制选择与展示
            $lotteryAmount = isset($profitConfig['lottery_amount']) ? floatval($profitConfig['lottery_amount']) : 0.0;
            $configName = isset($profitConfig['config_name']) ? (string)$profitConfig['config_name'] : '';
            // 允许通过请求参数覆盖价池金额（以扫码价为准）
            $reqLotteryAmount = $this->request->param('lottery_amount', null);
            if ($reqLotteryAmount !== null && is_numeric($reqLotteryAmount)) {
                $val = floatval($reqLotteryAmount);
                if ($val > 0) { $lotteryAmount = $val; }
            }
            
            if (isset($configData['prizes'])) {
                // 获取商家奖品
                if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                    $merchantPrizes = $configData['prizes']['merchant']['data'];
                }
                
                // 获取供应商奖品
                if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                    $supplierPrizes = $configData['prizes']['supplier']['data'];
                }
            }
    
            // 根据来源优先级选择奖品：默认自动合并（不需要人为选择）
            $source = $this->request->param('source', 'auto'); // 可选: merchant | supplier | auto（默认auto）
            $allPrizes = [];
            if ($source === 'merchant') {
                $preferred = \app\common\library\PrizeSortHelper::sortPrizesByPosition($merchantPrizes);
                $fallback = \app\common\library\PrizeSortHelper::sortPrizesByPosition($supplierPrizes);
                $seen = [];
                foreach ($preferred as $p) {
                    $pid = isset($p['id']) ? intval($p['id']) : 0;
                    if ($pid > 0 && !in_array($pid, $seen)) { $seen[] = $pid; $p['type'] = 'merchant'; $allPrizes[] = $p; }
                    if (count($allPrizes) >= 16) break;
                }
                if (count($allPrizes) < 16) {
                    foreach ($fallback as $p) {
                        $pid = isset($p['id']) ? intval($p['id']) : 0;
                        if ($pid > 0 && !in_array($pid, $seen)) { $seen[] = $pid; $p['type'] = 'supplier'; $allPrizes[] = $p; }
                        if (count($allPrizes) >= 16) break;
                    }
                }
            } elseif ($source === 'supplier') {
                $preferred = \app\common\library\PrizeSortHelper::sortPrizesByPosition($supplierPrizes);
                $fallback = \app\common\library\PrizeSortHelper::sortPrizesByPosition($merchantPrizes);
                $seen = [];
                foreach ($preferred as $p) {
                    $pid = isset($p['id']) ? intval($p['id']) : 0;
                    if ($pid > 0 && !in_array($pid, $seen)) { $seen[] = $pid; $p['type'] = 'supplier'; $allPrizes[] = $p; }
                    if (count($allPrizes) >= 16) break;
                }
                if (count($allPrizes) < 16) {
                    foreach ($fallback as $p) {
                        $pid = isset($p['id']) ? intval($p['id']) : 0;
                        if ($pid > 0 && !in_array($pid, $seen)) { $seen[] = $pid; $p['type'] = 'merchant'; $allPrizes[] = $p; }
                        if (count($allPrizes) >= 16) break;
                    }
                }
            } else { // auto：原合并逻辑
                $allPrizes = \app\common\library\PrizeSortHelper::mergeAndSortPrizes($supplierPrizes, $merchantPrizes);
            }
    
            // 当配置数据为空或不足16个时，回退到数据库按 profit_config_id 拉取真实奖品（严格遵循当前 config_id）
            if (empty($allPrizes) || count($allPrizes) < 16) {
                try {
                    $rows = \think\Db::name('prize')
                        ->where('profit_config_id', intval($config_id))
                        ->where('status', 1)
                        ->field('id,prize_name,prize_image,original_price,activity_price,stock_quantity,status,position')
                        ->order('position', 'asc')
                        ->select();
    
                    $filtered = [];
                    foreach ((array)$rows as $r) {
                        // 价池限制：仅允许活动价等于当前分润配置金额（例如 0.01 专区）
                        $ap = isset($r['activity_price']) ? floatval($r['activity_price']) : null;
                        if ($lotteryAmount > 0 && $ap !== null) {
                            if (abs($ap - $lotteryAmount) > 0.000001) { continue; }
                        }
                        $filtered[] = [
                            'id' => intval($r['id']),
                            'name' => (string)($r['prize_name'] ?? ''),
                            'prize_name' => (string)($r['prize_name'] ?? ''),
                            'image' => (string)($r['prize_image'] ?? ''),
                            'prize_image' => (string)($r['prize_image'] ?? ''),
                            'original_price' => (string)($r['original_price'] ?? '0.00'),
                            'activity_price' => (string)($r['activity_price'] ?? '0.00'),
                            'stock_quantity' => intval($r['stock_quantity'] ?? 0),
                            'status' => $r['status'],
                            'position' => isset($r['position']) ? intval($r['position']) : null,
                            'type' => 'merchant',
                            'supplier' => '系统默认',
                        ];
                    }
    
                    // 合并到现有列表并按位置排序，同时以ID去重
                    $merged = \app\common\library\PrizeSortHelper::sortPrizesByPosition($filtered);
                    $ids = [];
                    foreach ($allPrizes as $p) { if (isset($p['id'])) { $ids[intval($p['id'])] = true; } }
                    foreach ($merged as $p) {
                        $pid = isset($p['id']) ? intval($p['id']) : 0;
                        if ($pid > 0 && !isset($ids[$pid])) { $allPrizes[] = $p; $ids[$pid] = true; }
                        if (count($allPrizes) >= 16) { break; }
                    }
                } catch (\Exception $e) {
                    \think\Log::warning('list_fenrun 回退DB失败: ' . $e->getMessage());
                }
            }
    
            if (empty($allPrizes)) {
                return json(['code' => 0, 'msg' => '指定分润配置中没有配置奖品', 'data' => null]);
            }
    
            // 根据status过滤（如果指定了）
            if ($status !== null) {
                $allPrizes = array_filter($allPrizes, function($prize) use ($status) {
                    // 优先以数据库真实状态为准
                    if (isset($prize['id'])) {
                        try {
                            $detail = \think\Db::name('prize')->where('id', intval($prize['id']))->field('status')->find();
                            if ($detail) {
                                return intval($detail['status']) === intval($status);
                            }
                        } catch (\Exception $e) { /* 忽略 */ }
                    }
                    return intval($status) === 1; // 默认启用
                });
            }
    
            // 过滤占位/默认产品（fallback图片）以及禁用的奖品（当 allow_fallback=1 时不过滤占位图）
            $allPrizes = array_values(array_filter($allPrizes, function($prize) use ($allowFallback) {
                // 占位图过滤（仅当 allow_fallback=0 时进行过滤）
                if (intval($allowFallback) === 0) {
                    $img = '';
                    if (isset($prize['image'])) { $img = (string)$prize['image']; }
                    elseif (isset($prize['pic_url'])) { $img = (string)$prize['pic_url']; }
                    elseif (isset($prize['prize_image'])) { $img = (string)$prize['prize_image']; }
                    $isFallbackImg = ($img !== '' && (strpos($img, '/assets/fallback_prizes/') !== false || strpos($img, 'fallback_prize_') !== false));
                    if ($isFallbackImg) { return false; }
                }
                // 禁用奖品过滤（以数据库真实状态为准）
                if (isset($prize['id'])) {
                    try {
                        $detail = \think\Db::name('prize')->where('id', intval($prize['id']))->field('status')->find();
                        if ($detail && intval($detail['status']) !== 1) { return false; }
                    } catch (\Exception $e) { /* 忽略 */ }
                }
                return true;
            }));
    
            // 新增：按扫码价过滤，仅保留活动价等于扫码价的奖品（与前端“仅允许活动价等于扫码价”一致）
            if ($lotteryAmount > 0) {
                $allPrizes = array_values(array_filter($allPrizes, function($prize) use ($lotteryAmount) {
                    $ap = null;
                    if (isset($prize['activity_price'])) {
                        $ap = floatval($prize['activity_price']);
                    } elseif (isset($prize['activityPrice'])) {
                        $ap = floatval($prize['activityPrice']);
                    } elseif (isset($prize['price'])) {
                        $ap = floatval($prize['price']);
                    }
                    return ($ap !== null) && (abs($ap - $lotteryAmount) <= 0.000001);
                }));
            }

            // 新增：在过滤后若不足16个，则按当前 config_id 从数据库补齐（保留已有顺序、按 position 排序、ID 去重，并遵循扫码价限制与占位图开关）
            if (count($allPrizes) < 16) {
                try {
                    $rows = \think\Db::name('prize')
                        ->where('profit_config_id', intval($config_id))
                        ->where('status', 1)
                        ->field('id,prize_name,prize_image,original_price,activity_price,stock_quantity,status,position')
                        ->order('position', 'asc')
                        ->select();

                    $ids = [];
                    foreach ($allPrizes as $p) { if (isset($p['id'])) { $ids[intval($p['id'])] = true; } }

                    $supplement = [];
                    foreach ((array)$rows as $r) {
                        // 价池限制：仅允许活动价等于当前分润配置金额（例如 0.01、10.00 专区）
                        $ap = isset($r['activity_price']) ? floatval($r['activity_price']) : null;
                        if ($lotteryAmount > 0 && $ap !== null) {
                            if (abs($ap - $lotteryAmount) > 0.000001) { continue; }
                        }
                        // 当 allow_fallback=0 时过滤占位图；否则允许显示
                        if (intval($allowFallback) === 0) {
                            $img = (string)($r['prize_image'] ?? '');
                            $isFallbackImg = ($img !== '' && (strpos($img, '/assets/fallback_prizes/') !== false || strpos($img, 'fallback_prize_') !== false));
                            if ($isFallbackImg) { continue; }
                        }
                        $pid = intval($r['id']);
                        if ($pid > 0 && !isset($ids[$pid])) {
                            $supplement[] = [
                                'id' => $pid,
                                'name' => (string)($r['prize_name'] ?? ''),
                                'prize_name' => (string)($r['prize_name'] ?? ''),
                                'image' => (string)($r['prize_image'] ?? ''),
                                'prize_image' => (string)($r['prize_image'] ?? ''),
                                'original_price' => (string)($r['original_price'] ?? '0.00'),
                                'activity_price' => (string)($r['activity_price'] ?? '0.00'),
                                'stock_quantity' => intval($r['stock_quantity'] ?? 0),
                                'status' => $r['status'],
                                'position' => isset($r['position']) ? intval($r['position']) : null,
                                'type' => 'merchant',
                                'supplier' => '系统默认',
                            ];
                            $ids[$pid] = true;
                        }
                        if (count($supplement) >= (16 - count($allPrizes))) { break; }
                    }

                    // 合并补齐并按 position 排序
                    if (!empty($supplement)) {
                        $merged = \app\common\library\PrizeSortHelper::sortPrizesByPosition(array_merge($allPrizes, $supplement));
                        // 重新裁剪到16个
                        $allPrizes = array_slice($merged, 0, 16);
                    }
                } catch (\Exception $e) {
                    \think\Log::warning('list_fenrun 过滤后回退DB补齐失败: ' . $e->getMessage());
                }
            }

            // 先对全部去重再限制为16个，避免切片后再去重导致不足16
            $count = count($allPrizes);
            try {
                $mapAll = [];
                $uniqueAll = [];
                foreach ($allPrizes as $row) {
                    $key = '';
                    if (isset($row['id'])) {
                        $key = 'id_' . intval($row['id']);
                    } else {
                        $name = isset($row['prize_name']) ? (string)$row['prize_name'] : (isset($row['name']) ? (string)$row['name'] : '');
                        $img = isset($row['image']) ? (string)$row['image'] : (isset($row['prize_image']) ? (string)$row['prize_image'] : '');
                        $key = 'mix_' . md5($name . '|' . $img);
                    }
                    if (!isset($mapAll[$key])) {
                        $mapAll[$key] = true;
                        $uniqueAll[] = $row;
                    }
                }
                $allPrizes = $uniqueAll;
            } catch (\Exception $e) {
                // 忽略去重异常，继续使用原列表
            }
    
            // 限制为16个格子（第一页，无分页），$offset仅用于后续sort/占位图计算
            $list = array_slice($allPrizes, 0, $limit);
            
            // 新增：检测是否为系统兜底设备或其分润配置，强制无限库存
            $forceInfinite = false;
            // 新增：允许通过参数强制视为库存充足（联调/应急用）
            $forceParam = $this->request->param('force_stock', 0, 'intval');
            try {
                $fallback = \think\Db::name('device')
                    ->where('device_id', 'DEV_TEST_DEFAULT')
                    ->field('profit_config_ids')
                    ->find();
                $fallbackIds = [];
                if ($fallback && !empty($fallback['profit_config_ids'])) {
                    $decoded = json_decode($fallback['profit_config_ids'], true);
                    $fallbackIds = is_array($decoded) ? array_map('intval', $decoded) : [];
                }
                // 调试设备直接视为兜底
                if ($isDebugDevice) {
                    $forceInfinite = true;
                }
                $forceInfinite = $forceInfinite
                    || ($device_id === 'DEV_TEST_DEFAULT')
                    || in_array(intval($config_id), $fallbackIds)
                    || ($forceParam === 1);
            } catch (\Exception $e) { /* 忽略兜底判定异常 */ }
            
            // 统一默认库存（用于字段缺失的情况）
            $defaultStock = $this->request->param('default_stock', 999, 'intval');
            
            // 格式化奖品数据并设置sort字段
            foreach ($list as $index => &$item) {
                // 尝试从数据库补齐价格、库存与状态字段，避免配置数据缺失导致显示为0
                try {
                    $prizeId = isset($item['id']) ? intval($item['id']) : 0;
                    if ($prizeId > 0) {
                        $detail = \think\Db::name('prize')
                            ->where('id', $prizeId)
                            ->field('prize_name,prize_image,original_price,activity_price,stock_quantity,status')
                            ->find();
                        if ($detail) {
                            // 价格补齐
                            if (!isset($item['original_price']) || $item['original_price'] === '0.00') {
                                $item['original_price'] = isset($detail['original_price']) ? (string)$detail['original_price'] : '0.00';
                            }
                            if (!isset($item['activity_price']) || $item['activity_price'] === '0.00') {
                                $item['activity_price'] = isset($detail['activity_price']) ? (string)$detail['activity_price'] : '0.00';
                            }
                            // 库存补齐：配置中的库存仅作为默认值，若为<=0则以数据库真实库存覆盖
                            $item['stock_quantity'] = (isset($item['stock_quantity']) && intval($item['stock_quantity']) > 0)
                                ? intval($item['stock_quantity'])
                                : intval($detail['stock_quantity']);
                            // 状态补齐（后续可能用于过滤）
                            if (!isset($item['status'])) {
                                // 后台定义：1=启用，0=禁用；若为字符串normal也兼容处理
                                $rawStatus = $detail['status'];
                                $item['status'] = ($rawStatus === 1 || $rawStatus === 'normal') ? 1 : 0;
                            }
                            // 名称与图片补齐
                            if (!isset($item['name']) || trim((string)$item['name']) === '') {
                                $item['name'] = isset($detail['prize_name']) ? (string)$detail['prize_name'] : '';
                            }
                            if ((empty($item['image']) && empty($item['pic_url']) && empty($item['prize_image'])) && !empty($detail['prize_image'])) {
                                $item['image'] = (string)$detail['prize_image'];
                            }
                        }
                    }
                } catch (\Exception $e) {
                    // 忽略单项补齐异常，继续后续处理
                }
                // 兼容 supplier 字段：统一为字符串并提供安全默认值
                try {
                    if (!isset($item['supplier']) || $item['supplier'] === null || (is_string($item['supplier']) && trim((string)$item['supplier']) === '')) {
                        $item['supplier'] = '系统默认';
                    } elseif (is_array($item['supplier'])) {
                        // 若为对象/数组结构，优先取 name 字段
                        $item['supplier'] = isset($item['supplier']['name']) && trim((string)$item['supplier']['name']) !== ''
                            ? (string)$item['supplier']['name']
                            : '系统默认';
                    }
                } catch (\Exception $e) {
                    // 忽略 supplier 字段处理异常，保持默认
                    $item['supplier'] = '系统默认';
                }

                // 统一 name 字段：兼容 prize_name 与 name，缺失时提供安全默认值
                try {
                    $name = '';
                    if (isset($item['name']) && is_string($item['name']) && trim((string)$item['name']) !== '') {
                        $name = (string)$item['name'];
                    } elseif (isset($item['prize_name']) && is_string($item['prize_name']) && trim((string)$item['prize_name']) !== '') {
                        $name = (string)$item['prize_name'];
                    }
                    if ($name === '') {
                        $name = '未命名产品';
                    }
                    $item['name'] = $name;
                } catch (\Exception $e) {
                    $item['name'] = isset($item['prize_name']) ? (string)$item['prize_name'] : '未命名产品';
                }
                // 确保库存字段最终存在（若上游补齐失败）
                if (!isset($item['stock_quantity'])) {
                    $item['stock_quantity'] = $defaultStock;
                }
                // 检查库存状态，添加is_depleted和status_text字段
                $stockQuantity = isset($item['stock_quantity']) ? intval($item['stock_quantity']) : 0;
                $item['is_depleted'] = $stockQuantity <= 0 ? 1 : 0;
                
                if ($item['is_depleted'] == 1) {
                    $item['status_text'] = '奖池已送完';
                } else {
                    $item['status_text'] = '启用';
                }
                // 新增：系统兜底设备或其配置，强制视为无限库存
                if ($forceInfinite) {
                    $defaultStock = $this->request->param('default_stock', 999, 'intval');
                    $item['stock_quantity'] = max(intval($item['stock_quantity']), $defaultStock);
                    $item['is_depleted'] = 0;
                    $item['status_text'] = '启用';
                }
                // 提供统一的 price 字段，便于前端兼容显示
                if (!isset($item['price'])) {
                    $item['price'] = isset($item['activity_price']) ? floatval($item['activity_price']) : floatval($item['original_price']);
                }
                
                // 使用position字段作为sort值，如果没有position则按照偏移量+索引
                if (isset($item['position'])) {
                    $item['sort'] = $item['position'];
                } else {
                    $item['sort'] = $offset + $index;
                }
            }

            // 去重：以ID为主键，若无ID则以名称+图片做哈希
            try {
                $map = [];
                $unique = [];
                foreach ($list as $row) {
                    $key = '';
                    if (isset($row['id'])) {
                        $key = 'id_' . intval($row['id']);
                    } else {
                        $name = isset($row['prize_name']) ? (string)$row['prize_name'] : (isset($row['name']) ? (string)$row['name'] : '');
                        $img = isset($row['image']) ? (string)$row['image'] : (isset($row['prize_image']) ? (string)$row['prize_image'] : '');
                        $key = 'mix_' . md5($name . '|' . $img);
                    }
                    if (!isset($map[$key])) {
                        $map[$key] = true;
                        $unique[] = $row;
                    }
                }
                $list = $unique;
            } catch (\Exception $e) {
                // 忽略去重异常
            }

            // 统一图片URL与占位图（相对路径补齐，绝对本机/局域网域名切换到当前域，缺失则默认）
            try {
                $currentDomain = $this->request->domain();
                foreach ($list as &$row) {
                    $fields = ['image', 'pic_url', 'prize_image'];
                    $hasImg = false;
                    foreach ($fields as $f) {
                        if (isset($row[$f]) && !empty($row[$f])) {
                            $hasImg = true;
                            $val = (string)$row[$f];
                            if (!preg_match('/^https?:\/\//i', $val)) {
                                // 相对路径补齐为绝对HTTPS
                                $row[$f] = cdnurl($val, true);
                            } else {
                                // 绝对路径：处理 /uploads/ 重定向到当前资源域名，或替换本机/局域网域名
                                $uploadsPos = strpos($val, '/uploads/');
                                if ($uploadsPos !== false) {
                                    $pathFromUploads = substr($val, $uploadsPos);
                                    $row[$f] = cdnurl($pathFromUploads, true);
                                } else {
                                    // 替换本机/局域网域名为当前域
                                    $row[$f] = preg_replace(
                                        '/^https?:\/\/((10\.0\.2\.2)|(127\.0\.0\.1)|(localhost)|(192\.168\.[0-9]{1,3}\.[0-9]{1,3}))(\:[0-9]+)?/i',
                                        rtrim($currentDomain, '/'),
                                        $val
                                    );
                                }
                            }
                        }
                    }
                    if (!$hasImg) {
                        $row['image'] = cdnurl('/assets/img/default-avatar.svg', true);
                    }
                }
                unset($row);
            } catch (\Exception $e) {
                // 忽略图片处理异常
            }

            // 已移除占位奖品补齐逻辑：仅返回真实配置/数据库中的奖品

            // 新增：按类型分组奖品数据，以匹配前端期望的数据格式
            $supplierGroups = [];
            $merchantPrizes = [];
            $supplierPrizesBySupplier = [];
            
            foreach ($list as $prize) {
                $prizeType = isset($prize['type']) ? $prize['type'] : 'merchant';
                $supplierName = isset($prize['supplier']) ? $prize['supplier'] : '系统默认';
                
                if ($prizeType === 'supplier') {
                    // 按供应商分组
                    if (!isset($supplierPrizesBySupplier[$supplierName])) {
                        $supplierPrizesBySupplier[$supplierName] = [
                            'supplier_id' => md5($supplierName), // 生成唯一ID
                            'supplier_name' => $supplierName,
                            'prizes' => []
                        ];
                    }
                    $supplierPrizesBySupplier[$supplierName]['prizes'][] = $prize;
                } else {
                    // 商家奖品
                    $merchantPrizes[] = $prize;
                }
            }
            
            // 转换供应商分组为数组格式
            foreach ($supplierPrizesBySupplier as $group) {
                $supplierGroups[] = $group;
            }
            
            // 计算统计数据
            $totalSupplierPrizes = 0;
            foreach ($supplierGroups as $group) {
                $totalSupplierPrizes += count($group['prizes']);
            }
            $totalMerchantPrizes = count($merchantPrizes);

            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'total' => $count,
                    'list' => $list, // 保持向后兼容
                    'page' => $page,
                    'limit' => $limit,
                    // 新增：前端期望的分组数据格式
                    'supplier_groups' => $supplierGroups,
                    'merchant_prizes' => $merchantPrizes,
                    'total_supplier_prizes' => $totalSupplierPrizes,
                    'total_merchant_prizes' => $totalMerchantPrizes,
                    // 补充分润配置元信息，便于前端进行金额上限校验
                    'meta' => [
                        'config_id' => intval($config_id),
                        'config_name' => $configName,
                        'lottery_amount' => $lotteryAmount
                    ]
                ]
            ]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    /**
     * 批量重置库存（联调/现场应急用）
     * GET /api/prize/reset_stock?amount=999&status=1&ids=1,2,3&secret=reset999
     * - amount: 重置为的库存数量，默认 999
     * - status: 过滤奖品状态，默认 1（启用）
     * - ids: 仅重置指定ID列表（逗号分隔），可选
     * - secret: 简单防护密钥，默认要求 reset999
     */
    public function reset_stock()
    {
        $secret = $this->request->param('secret', '');
        if ($secret !== 'reset999') {
            return json(['code' => 0, 'msg' => '未授权的操作', 'data' => null]);
        }

        $amount = $this->request->param('amount', 999, 'intval');
        $status = $this->request->param('status', 1, 'intval');
        $idsStr = $this->request->param('ids', '');

        try {
            $query = \think\Db::name('prize');
            if ($status !== null) {
                $query = $query->where('status', intval($status));
            }
            $ids = [];
            if (!empty($idsStr)) {
                $ids = array_filter(array_map('intval', explode(',', $idsStr)));
                if (!empty($ids)) {
                    $query = $query->where('id', 'in', $ids);
                }
            }

            // 统计符合条件的数量
            $matched = $query->count();

            // 重新构造更新查询（避免构造器状态复用产生副作用）
            $updateQuery = \think\Db::name('prize');
            if ($status !== null) {
                $updateQuery = $updateQuery->where('status', intval($status));
            }
            if (!empty($ids)) {
                $updateQuery = $updateQuery->where('id', 'in', $ids);
            }

            $updated = $updateQuery->update(['stock_quantity' => intval($amount)]);

            return json([
                'code' => 1,
                'msg' => '库存已批量重置',
                'data' => [
                    'matched' => $matched,
                    'updated' => $updated,
                    'amount' => intval($amount)
                ]
            ]);
        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '重置失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    public function detail()
    {
        $id = $this->request->param('id', 0, 'intval');
        if (empty($id)) {
            return json(['code' => 0, 'msg' => '参数错误：奖品ID不能为空', 'data' => null]);
        }

        try {
            $prize = \think\Db::name('prize')->where('id', $id)->find();
            if (empty($prize)) {
                return json(['code' => 0, 'msg' => '奖品不存在', 'data' => null]);
            }

            $prize['status_text'] = $prize['status'] == 1 ? '启用' : '禁用';
            return json(['code' => 1, 'msg' => '获取成功', 'data' => $prize]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    public function random()
    {
        $num = $this->request->param('num', 1, 'intval');
        $device_id = $this->request->param('device_id', ''); // 必需的设备ID参数
        
        if ($num <= 0 || $num > 100) {
            return json(['code' => 0, 'msg' => '参数错误：数量必须在1-100之间', 'data' => null]);
        }

        try {
            // 强制要求设备ID参数
            if (empty($device_id)) {
                return json(['code' => 0, 'msg' => '缺少必需参数：device_id', 'data' => null]);
            }

            $where = ['status' => 1];
            
            // 检查设备绑定的奖品供应商
            $device = \think\Db::name('device')->where('device_id', $device_id)->find();
            
            if (!$device) {
                return json(['code' => 0, 'msg' => '设备不存在', 'data' => null]);
            }
            
            if (empty($device['jiangpin_gongyingshang_id'])) {
                return json(['code' => 0, 'msg' => '该设备未绑定奖品供应商，无法获取奖品', 'data' => null]);
            }
            
            // 只查询该供应商的奖品
            $where['supplier_user_id'] = $device['jiangpin_gongyingshang_id'];
            
            $list = \think\Db::name('prize')->where($where)->orderRaw('RAND()')->limit($num)->select();
            if (empty($list)) {
                return json(['code' => 0, 'msg' => '暂无可用奖品', 'data' => null]);
            }

            foreach ($list as &$item) {
                $item['status_text'] = '启用';
            }
            return json(['code' => 1, 'msg' => '获取成功', 'data' => $list]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null]);
        }
    }

    public function stats()
    {
        try {
            $total = \think\Db::name('prize')->count();
            $enabled = \think\Db::name('prize')->where('status', 1)->count();
            $disabled = \think\Db::name('prize')->where('status', 0)->count();
            $suppliers = \think\Db::name('prize')->distinct(true)->count('supplier');

            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'total' => $total,
                    'enabled' => $enabled,
                    'disabled' => $disabled,
                    'suppliers' => $suppliers
                ]
            ]);

        } catch (\Exception $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null]);
        }
    }


    /**
     * 根据设备ID自动获取当前分润配置并返回奖品列表（复用 list_fenrun）
     * - device_id 必填
     * - allow_fallback 默认1；strict=0 时允许前端 lottery_amount 覆盖
     * - 透传 status/source/force_stock/default_stock
     */
    public function list_by_device()
    {
        try {
            $device_id = $this->request->param('device_id', '', 'trim');
            $allowFallback = $this->request->param('allow_fallback', 1, 'intval');
            $strict = $this->request->param('strict', 1, 'intval');
            $status = $this->request->param('status', null);
            $source = $this->request->param('source', null);
            $forceStock = $this->request->param('force_stock', null);
            $defaultStock = $this->request->param('default_stock', null);

            if ($device_id === '') {
                return json(['code' => 0, 'msg' => '缺少必需参数：device_id', 'data' => null]);
            }

            $cc = (new \app\api\controller\Device())->currentConfig();
            $ccData = null;
            if ($cc instanceof \think\response\Json) {
                $payload = $cc->getData();
                if (is_array($payload) && isset($payload['data'])) {
                    $ccData = $payload['data'];
                }
            } elseif (is_array($cc)) {
                $ccData = $cc;
            }

            if (!is_array($ccData) || empty($ccData['config_id'])) {
                return json(['code' => 0, 'msg' => '设备未找到当前分润配置', 'data' => null]);
            }

            $config_id = intval($ccData['config_id']);

            $_GET['device_id'] = $device_id;
            $_GET['config_id'] = $config_id;
            $_GET['allow_fallback'] = $allowFallback;
            if ($status !== null) { $_GET['status'] = $status; }
            if ($source !== null) { $_GET['source'] = $source; }
            if ($forceStock !== null) { $_GET['force_stock'] = $forceStock; }
            if ($defaultStock !== null) { $_GET['default_stock'] = $defaultStock; }

            if (intval($strict) === 0) {
                $la = $this->request->param('lottery_amount', null);
                if ($la !== null && $la !== '') {
                    $_GET['lottery_amount'] = $la;
                }
            }

            return $this->list_fenrun();
        } catch (\Throwable $e) {
            return json(['code' => 0, 'msg' => '获取失败：' . $e->getMessage(), 'data' => null]);
        }
    }
}
