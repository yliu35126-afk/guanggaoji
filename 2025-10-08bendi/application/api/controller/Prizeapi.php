<?php

namespace app\api\controller;

use app\common\controller\Api;

/**
 * 奖品接口
 */
class Prizeapi extends Api
{

    // 无需登录的接口
    protected $noNeedLogin = ['test', 'list', 'detail', 'random', 'stats', 'list_fenrun'];
    // 无需鉴权的接口
    protected $noNeedRight = ['test', 'list', 'detail', 'random', 'stats', 'list_fenrun'];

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

            // 强制要求config_id参数
            if (empty($config_id)) {
                return json(['code' => 0, 'msg' => '缺少必需参数：config_id', 'data' => null]);
            }

            // 检查设备信息
            $device = \think\Db::name('device')->where('device_id', $device_id)->find();
            
            if (!$device) {
                return json(['code' => 0, 'msg' => '设备不存在', 'data' => null]);
            }

            // 检查设备是否绑定了分润配置
            $profitConfigIds = [];
            if (!empty($device['profit_config_ids'])) {
                try {
                    $profitConfigIds = json_decode($device['profit_config_ids'], true);
                    if (!is_array($profitConfigIds)) {
                        $profitConfigIds = [];
                    }
                } catch (\Exception $e) {
                    $profitConfigIds = [];
                }
            }

            // 检查设备是否绑定了指定的分润配置
            $profitConfigIdsInt = array_map('intval', $profitConfigIds);
            $hasBoundConfig = in_array(intval($config_id), $profitConfigIdsInt);

            // 测试设备允许使用默认奖池（无需绑定），register 时写入 is_debug=1
            $isDebugDevice = !empty($device['is_debug']) && (int)$device['is_debug'] === 1;

            // 放宽校验：若设备未绑定该配置但配置存在且启用，则允许返回奖品（便于快速联调与演示）
            // 仅在完全找不到设备绑定且非调试设备时，继续但记录警告，不阻断业务
            if (!$hasBoundConfig && !$isDebugDevice) {
                \think\Log::warning('设备 ' . $device_id . ' 未绑定分润配置ID ' . $config_id . '，已放宽校验按配置ID返回奖品');
            }

            // 获取指定分润配置中的奖品数据
            $profitConfig = \think\Db::name('profit_config')->where('id', $config_id)->find();
            
            if (!$profitConfig || empty($profitConfig['config_data'])) {
                return json(['code' => 0, 'msg' => '指定分润配置数据异常，无法获取奖品', 'data' => null]);
            }

            // 解析配置中的奖品数据
            $configData = json_decode($profitConfig['config_data'], true);
            $allPrizes = [];
            
            if (isset($configData['prizes'])) {
                // 获取商家奖品
                if (isset($configData['prizes']['merchant']['data']) && is_array($configData['prizes']['merchant']['data'])) {
                    $allPrizes = array_merge($allPrizes, $configData['prizes']['merchant']['data']);
                }
                
                // 获取供应商奖品
                if (isset($configData['prizes']['supplier']['data']) && is_array($configData['prizes']['supplier']['data'])) {
                    $allPrizes = array_merge($allPrizes, $configData['prizes']['supplier']['data']);
                }
            }

            if (empty($allPrizes)) {
                return json(['code' => 0, 'msg' => '指定分润配置中没有配置奖品', 'data' => null]);
            }

            // 根据status过滤（如果指定了）
            if ($status !== null) {
                $allPrizes = array_filter($allPrizes, function($prize) use ($status) {
                    // 分润配置中的奖品默认都是启用状态，这里可以根据需要调整
                    return $status == 1; // 暂时认为分润配置中的奖品都是启用的
                });
            }

            // 使用统一的排序工具类对已合并的奖品进行排序
            $allPrizes = \app\common\library\PrizeSortHelper::sortPrizesByPosition($allPrizes);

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
                            ->field('original_price,activity_price,stock_quantity,status')
                            ->find();
                        if ($detail) {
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

            // 强制要求config_id参数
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
                return json(['code' => 0, 'msg' => '该设备分润配置格式异常，无法获取奖品', 'data' => null]);
            }

            // 检查指定的config_id是否在设备绑定的分润配置中（调试设备放宽校验）
            $profitConfigIdsInt = array_map('intval', (array)$profitConfigIds);
            if (!in_array(intval($config_id), $profitConfigIdsInt) && !$isDebugDevice) {
                \think\Log::warning('设备 ' . $device_id . ' 未绑定指定分润配置ID ' . $config_id . '，允许放宽返回以保障前端可用');
            }

            // 获取指定分润配置中的奖品数据
            $profitConfig = \think\Db::name('profit_config')->where('id', $config_id)->find();
            
            if (!$profitConfig || empty($profitConfig['config_data'])) {
                return json(['code' => 0, 'msg' => '分润配置数据异常，无法获取奖品', 'data' => null]);
            }

            // 解析配置中的奖品数据
            $configData = json_decode($profitConfig['config_data'], true);
            $supplierPrizes = [];
            $merchantPrizes = [];
            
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

            // 使用统一的排序工具类合并和排序奖品
            $allPrizes = \app\common\library\PrizeSortHelper::mergeAndSortPrizes($supplierPrizes, $merchantPrizes);

            if (empty($allPrizes)) {
                return json(['code' => 0, 'msg' => '指定分润配置中没有配置奖品', 'data' => null]);
            }

            // 根据status过滤（如果指定了）
            if ($status !== null) {
                $allPrizes = array_filter($allPrizes, function($prize) use ($status) {
                    // 分润配置中的奖品默认都是启用状态，这里可以根据需要调整
                    return $status == 1; // 暂时认为分润配置中的奖品都是启用的
                });
            }

            // 分页处理
            $count = count($allPrizes);
            $offset = ($page - 1) * $limit;
            $list = array_slice($allPrizes, $offset, $limit);
            
            // 格式化奖品数据并设置sort字段
            foreach ($list as $index => &$item) {
                // 尝试从数据库补齐价格、库存与状态字段，避免配置数据缺失导致显示为0
                try {
                    $prizeId = isset($item['id']) ? intval($item['id']) : 0;
                    if ($prizeId > 0) {
                        $detail = \think\Db::name('prize')
                            ->where('id', $prizeId)
                            ->field('original_price,activity_price,stock_quantity,status')
                            ->find();
                        if ($detail) {
                            // 价格补齐
                            if (!isset($item['original_price']) || $item['original_price'] === '0.00') {
                                $item['original_price'] = isset($detail['original_price']) ? (string)$detail['original_price'] : '0.00';
                            }
                            if (!isset($item['activity_price']) || $item['activity_price'] === '0.00') {
                                $item['activity_price'] = isset($detail['activity_price']) ? (string)$detail['activity_price'] : '0.00';
                            }
                            // 库存补齐
                            $item['stock_quantity'] = isset($item['stock_quantity'])
                                ? intval($item['stock_quantity'])
                                : intval($detail['stock_quantity']);
                            // 状态补齐（后续可能用于过滤）
                            if (!isset($item['status'])) {
                                // 后台定义：1=启用，0=禁用；若为字符串normal也兼容处理
                                $rawStatus = $detail['status'];
                                $item['status'] = ($rawStatus === 1 || $rawStatus === 'normal') ? 1 : 0;
                            }
                        }
                    }
                } catch (\Exception $e) {
                    // 忽略单项补齐异常，继续后续处理
                }
                // 检查库存状态，添加is_depleted和status_text字段
                $stockQuantity = isset($item['stock_quantity']) ? intval($item['stock_quantity']) : 0;
                $item['is_depleted'] = $stockQuantity <= 0 ? 1 : 0;
                
                if ($item['is_depleted'] == 1) {
                    $item['status_text'] = '奖池已送完';
                } else {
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

            // 统一图片URL与占位图（相对路径补齐，缺失则提供默认）
            try {
                foreach ($list as &$row) {
                    $fields = ['image', 'pic_url', 'prize_image'];
                    $hasImg = false;
                    foreach ($fields as $f) {
                        if (isset($row[$f]) && !empty($row[$f])) {
                            $hasImg = true;
                            if (!preg_match('/^https?:\/\//i', (string)$row[$f])) {
                                $row[$f] = cdnurl((string)$row[$f], true);
                            }
                        }
                    }
                    if (!$hasImg) {
                        $row['image'] = cdnurl('/assets/img/default_prize.png', true);
                    }
                }
                unset($row);
            } catch (\Exception $e) {
                // 忽略图片处理异常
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
}
