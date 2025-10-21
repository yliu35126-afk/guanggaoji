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
        $config_id = $this->request->param('config_id', defined('DEFAULT_PROFIT_CONFIG_ID') ? DEFAULT_PROFIT_CONFIG_ID : 26, 'intval'); // 分润配置ID参数（统一默认）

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
                    if (is_array($ccPayload) && isset($ccPayload['data'])) {
                        $ccData = $ccPayload['data'];
                    }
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
        
        // 移除未绑定设备强制回退到默认配置26的行为，改为严格按传入的config_id处理
        // 如需回退，请在调用方显式指定默认配置ID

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

                            // 供应商/商家名称补齐 + 价格来源标识
                            try {
                                $supplierId = isset($detail['supplier_user_id']) ? intval($detail['supplier_user_id']) : 0;
                                $merchantId = isset($detail['merchant_user_id']) ? intval($detail['merchant_user_id']) : 0;

                                // 解析名称
                                $supplierName = '';
                                $merchantName = '';
                                if ($supplierId > 0) {
                                    $u = \think\Db::name('admin')->where('id', $supplierId)->field('nickname,username')->find();
                                    $supplierName = $u ? ((string)($u['nickname'] ?: $u['username'])) : '';
                                }
                                if ($merchantId > 0) {
                                    $u2 = \think\Db::name('admin')->where('id', $merchantId)->field('nickname,username')->find();
                                    $merchantName = $u2 ? ((string)($u2['nickname'] ?: $u2['username'])) : '';
                                }
                                if (!isset($item['supplier_name'])) {
                                    $item['supplier_name'] = ($supplierName !== '' ? $supplierName : (isset($item['supplier']) ? (string)$item['supplier'] : '供应商/商家'));
                                }
                                if (!isset($item['merchant_name'])) {
                                    $item['merchant_name'] = ($merchantName !== '' ? $merchantName : '-');
                                }

                                // 确定来源并设置来源价格字段
                                $resolvedType = '';
                                if (isset($item['type']) && is_string($item['type'])) {
                                    $resolvedType = strtolower((string)$item['type']);
                                } else {
                                    if ($merchantId > 0 && $supplierId <= 0) { $resolvedType = 'merchant'; }
                                    elseif ($supplierId > 0 && $merchantId <= 0) { $resolvedType = 'supplier'; }
                                }
                                $item['price_source'] = ($resolvedType === 'merchant') ? 'merchant' : (($resolvedType === 'supplier') ? 'supplier' : 'unknown');
                                $ap = isset($item['activity_price']) ? floatval($item['activity_price']) : (isset($item['price']) ? floatval($item['price']) : 0.0);
                                if (!isset($item['merchant_price'])) { $item['merchant_price'] = ($resolvedType === 'merchant') ? $ap : 0.0; }
                                if (!isset($item['supplier_price'])) { $item['supplier_price'] = ($resolvedType === 'supplier') ? $ap : 0.0; }
                            } catch (\Exception $e) { /* 忽略名称与来源补齐异常 */ }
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
                $typeValLower = isset($item['type']) ? strtolower((string)$item['type']) : '';
                try {
                    if (!isset($item['supplier']) || $item['supplier'] === '' || $item['supplier'] === null) {
                        if ($typeValLower === 'supplier') {
                            $item['supplier'] = '供应商';
                        } else if ($typeValLower === 'merchant') {
                            $item['supplier'] = '商家';
                        } else {
                            $item['supplier'] = '供应商/商家';
                        }
                    } else if (is_array($item['supplier'])) {
                        $item['supplier'] = isset($item['supplier']['name']) && trim((string)$item['supplier']['name']) !== ''
                            ? (string)$item['supplier']['name']
                            : ($typeValLower === 'supplier' ? '供应商' : ($typeValLower === 'merchant' ? '商家' : '供应商/商家'));
                    } else {
                        $item['supplier'] = (string)$item['supplier'];
                    }
                } catch (\Exception $e) {
                    $item['supplier'] = ($typeValLower === 'supplier' ? '供应商' : ($typeValLower === 'merchant' ? '商家' : '供应商/商家'));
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
     * 商家私有优先，缺货或未配置时降级到供应商共享
     */
    public function list_fenrun()
    {
        // 兼容参数名：优先 device_id；缺失时读取 device
        $device_id = trim((string)$this->request->param('device_id', ''));
        if ($device_id === '') {
            $device_id = trim((string)$this->request->param('device', ''));
        }
        $config_id = $this->request->param('config_id');
        $limit = (int)$this->request->param('limit', 16);
        $debug = (int)$this->request->param('debug', 0);
        $trace = [];

        // 仅要求设备参数存在；config_id 允许缺省，后续回退
        if (empty($device_id)) {
            return json(['code' => 0, 'msg' => '缺少必需参数：device 或 device_id', 'data' => null]);
        }

        // 设备存在性检查
        $device = \think\Db::name('device')->where('device_id', $device_id)->find();
        if (!$device) {
            return json(['code' => 0, 'msg' => '设备不存在', 'data' => null]);
        }

        // config_id 缺省时：读取设备绑定；仍为空/0 则根据设备绑定的分润配置决定，不再强制回退 26
        if (empty($config_id)) {
            $config_id = isset($device['config_id']) ? intval($device['config_id']) : 0;
            if ($config_id <= 0) {
                // 尝试从设备的 profit_config_ids 中选择一个有效的配置
                $profitConfigIds = [];
                if (!empty($device['profit_config_ids'])) {
                    try {
                        $profitConfigIds = json_decode($device['profit_config_ids'], true);
                    } catch (\Throwable $e) {
                        $profitConfigIds = [];
                    }
                }
                if (is_array($profitConfigIds) && !empty($profitConfigIds)) {
                    // 选择列表中的第一个有效 config_id
                    $config_id = intval(reset($profitConfigIds));
                } else {
                    // 若设备未绑定任何配置，则返回错误，避免误用 0.01 默认配置
                    return json(['code' => 0, 'msg' => '设备未绑定分润配置：请绑定后再获取奖品', 'data' => null]);
                }
            }
        }

        // 读取分润配置（必须启用且数据非空）
        $config = \think\Db::name('profit_config')
            ->where('id', $config_id)
            ->field('id, config_name, lottery_amount, config_data, status')
            ->find();
        if (!$config || intval($config['status']) !== 1 || empty($config['config_data'])) {
            return json(['code' => 0, 'msg' => '分润配置不存在或数据为空', 'data' => null]);
        }
        $lottery_amount = isset($config['lottery_amount']) ? floatval($config['lottery_amount']) : 0;
        $cfg = [];
        try { $cfg = json_decode($config['config_data'], true) ?: []; } catch (\Throwable $e) { $cfg = []; }
        if ($debug) { $trace[] = ['stage' => 'config', 'config_id' => intval($config_id), 'lottery_amount' => $lottery_amount]; }

        // 单源：仅使用本配置的商家奖品
        $merchantPrizes = [];
        if (isset($cfg['prizes']['merchant']['data']) && is_array($cfg['prizes']['merchant']['data'])) {
            $merchantPrizes = $cfg['prizes']['merchant']['data'];
        }
        if ($debug) { $trace[] = ['stage' => 'source', 'rule' => 'single_source', 'used' => 'merchant_only', 'merchant_count' => is_array($merchantPrizes) ? count($merchantPrizes) : 0]; }

        // 过滤：只保留属于本 config_id 且启用的奖品
        $valid = [];
        foreach ((array)$merchantPrizes as $item) {
            $pid = intval($item['id'] ?? 0);
            if ($pid <= 0) { continue; }
            try {
                $row = \think\Db::name('prize')
                    ->where('id', $pid)
                    ->field('status, profit_config_id, prize_name, prize_image, original_price, activity_price, stock_quantity, supplier_user_id, merchant_user_id')
                    ->find();
                if (!$row) { continue; }
                if (intval($row['status']) !== 1) { continue; }
                if (!empty($row['profit_config_id']) && intval($row['profit_config_id']) !== intval($config_id)) { continue; }
                // 合并数据库真实字段
                $item['name'] = (string)($row['prize_name'] ?? (isset($item['name']) ? (string)$item['name'] : ''));
                $item['image'] = !empty($row['prize_image']) ? (string)$row['prize_image'] : (isset($item['image']) ? (string)$item['image'] : ((isset($item['pic_url']) ? (string)$item['pic_url'] : (isset($item['prize_image']) ? (string)$item['prize_image'] : ''))));
                $item['original_price'] = isset($row['original_price']) ? sprintf('%.2f', floatval($row['original_price'])) : (isset($item['original_price']) ? sprintf('%.2f', floatval($item['original_price'])) : '0.00');
                $item['activity_price'] = isset($row['activity_price']) ? sprintf('%.2f', floatval($row['activity_price'])) : (isset($item['activity_price']) ? sprintf('%.2f', floatval($item['activity_price'])) : '0.00');
                if (!isset($item['stock_quantity'])) { $item['stock_quantity'] = isset($row['stock_quantity']) ? intval($row['stock_quantity']) : 0; }
                $item['type'] = 'merchant';
                $valid[] = $item;
            } catch (\Exception $e) {
                // 忽略异常，跳过此奖品
                continue;
            }
        }

        if (empty($valid)) {
            if ($debug) { $trace[] = ['stage' => 'empty', 'reason' => 'no_merchant_prizes_or_all_invalid']; }
            return json(['code' => 0, 'msg' => '本商家奖品未配置或均不可用', 'data' => null]);
        }

        // 补齐到 limit：使用本商家奖品副本进行轮循补齐（不混用供应商原始奖品）
        $list = $valid;
        $current = count($list);
        if ($current < $limit) {
            $i = 0;
            while (count($list) < $limit && !empty($valid)) {
                $src = $valid[$i % count($valid)];
                $dup = $src;
                $dup['is_clone'] = 1; // 标记副本
                if (!isset($dup['position'])) { $dup['position'] = $current + $i; }
                $list[] = $dup;
                $i++;
            }
            if ($debug) { $trace[] = ['stage' => 'fill', 'filled' => ($limit - $current), 'strategy' => 'round_robin_merchant_clones']; }
        }

        // 格式化字段并设置 sort
        $page = 1; $offset = 0;
        foreach ($list as $index => &$item) {
            try {
                $item['status_text'] = '启用';
                if (!isset($item['price'])) {
                    $item['price'] = isset($item['activity_price']) ? floatval($item['activity_price']) : floatval($item['original_price'] ?? 0);
                }
                if (empty($item['image'])) {
                    $seed = isset($item['id']) ? intval($item['id']) : ($offset + $index + 1);
                    $item['image'] = 'https://picsum.photos/seed/' . $seed . '/300/300';
                }
                if (isset($item['position'])) { $item['sort'] = intval($item['position']); } else { $item['sort'] = $offset + $index; }
                // 统一相对路径图片为完整URL
                try {
                    $imgFields = ['image', 'pic_url', 'prize_image'];
                    foreach ($imgFields as $f) {
                        if (isset($item[$f]) && !empty($item[$f]) && !preg_match('/^https?:\/\//i', (string)$item[$f])) {
                            $item[$f] = cdnurl((string)$item[$f], true);
                        }
                    }
                } catch (\Exception $e) {}
                // 统一名称字段
                try {
                    $name = '';
                    if (isset($item['name']) && is_string($item['name']) && trim((string)$item['name']) !== '') {
                        $name = (string)$item['name'];
                    } elseif (isset($item['prize_name']) && is_string($item['prize_name']) && trim((string)$item['prize_name']) !== '') {
                        $name = (string)$item['prize_name'];
                    }
                    if ($name === '') { $name = '未命名产品'; }
                    $item['name'] = $name;
                } catch (\Exception $e) {
                    $item['name'] = isset($item['prize_name']) ? (string)$item['prize_name'] : '未命名产品';
                }
                // 统一来源标签：运行期仅展示商家
                $item['supplier'] = '商家';
                // 统一库存与耗尽标记
                $defaultStock = $this->request->param('default_stock', 999, 'intval');
                if (!isset($item['stock_quantity']) || intval($item['stock_quantity']) < 0) { $item['stock_quantity'] = $defaultStock; }
                $item['is_depleted'] = (intval($item['stock_quantity']) <= 0) ? 1 : 0;
            } catch (\Exception $e) { /* 忽略格式化异常 */ }
        }

        $resp = [
            'code' => 1,
            'msg' => '获取成功',
            'data' => [
                'list' => array_slice($list, 0, $limit),
                'total' => min(count($list), $limit),
                'meta' => [
                    'config_id' => intval($config_id),
                    'lottery_amount' => $lottery_amount,
                    'chosen' => 'merchant'
                ]
            ]
        ];
        if ($debug) { $resp['data']['debug'] = $trace; }
        return json($resp);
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
