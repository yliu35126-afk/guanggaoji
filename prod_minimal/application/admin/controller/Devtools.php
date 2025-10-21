<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

class Devtools extends Backend
{
    protected $noNeedLogin = ['seedPrizes39', 'seedProducts16'];
    protected $noNeedRight = ['seedPrizes39', 'seedProducts16'];

    /**
     * 批量添加指定活动价的奖品（默认39.90）
     * 示例：/devtools/seedPrizes39?count=15&price=39.9
     */
    public function seedPrizes39()
    {
        $count = intval($this->request->param('count', 15));
        if ($count <= 0) { $count = 15; }
        $price = floatval($this->request->param('price', 39.9));
        if (!is_numeric($price)) { $price = 39.9; }
        $price = round($price, 2);

        $created = [];
        $now = time();

        for ($i = 0; $i < $count; $i++) {
            $name = '测试奖品-' . date('mdHis') . '-' . mt_rand(1000, 9999);
            $orig = round($price + (mt_rand(0, 50) / 10), 2); // 原价略高于活动价
            $row = [
                'prize_name'      => $name,
                'supplier'        => '系统默认',
                'original_price'  => number_format($orig, 2, '.', ''),
                'activity_price'  => number_format($price, 2, '.', ''),
                'status'          => 1,
                'stock_quantity'  => mt_rand(50, 500),
                'prize_image'     => '',
                'createtime'      => $now,
                'updatetime'      => $now,
            ];

            try {
                // 使用 insertGetId 便于返回创建的ID
                $id = Db::name('prize')->insertGetId($row);
                
                // 同步奖品到分润配置（如果有配置ID）
                if (!empty($row['profit_config_id'])) {
                    $prizeController = new \app\admin\controller\Prize();
                    $prizeData = [
                        'id' => $id,
                        'name' => $row['prize_name'],
                        'image' => $row['prize_image'],
                        'original_price' => $row['original_price'],
                        'activity_price' => $row['activity_price']
                    ];
                    $prizeController->addPrizeToConfig($row['profit_config_id'], $prizeData, 'merchant');
                }
                
                $created[] = [ 'id' => $id, 'prize_name' => $name, 'activity_price' => $row['activity_price'] ];
            } catch (\Throwable $e) {
                return json([
                    'code' => 0,
                    'msg'  => '创建失败：' . $e->getMessage(),
                    'data' => ['created' => $created]
                ]);
            }
        }

        return json([
            'code' => 1,
            'msg'  => '已创建' . count($created) . '个奖品（活动价¥' . number_format($price, 2) . '）',
            'data' => [
                'price'   => number_format($price, 2),
                'count'   => count($created),
                'created' => $created,
            ]
        ]);
    }

    /**
     * 批量创建产品（默认16个），支持固定商家/供应商与复用占位图片
     * 示例：/devtools/seedProducts16?count=16&price=29.9&supplier_id=12&merchant_id=34&use_fallback_images=1
     * 可选指定供应商名称列表（以逗号分隔）：&suppliers=A121212,琳宝,A333333,奖品供应商测试01（当未指定 supplier_id 时按名称映射）
     */
    public function seedProducts16()
    {
        // 读取参数
        $count = intval($this->request->param('count', 16));
        if ($count <= 0) { $count = 16; }
        $priceRaw = $this->request->param('price', null);
        if ($priceRaw === null || $priceRaw === '' || !is_numeric($priceRaw)) {
            return json(['code' => 0, 'msg' => '活动价无效，请输入数字且大于0', 'data' => null]);
        }
        $price = round(floatval($priceRaw), 2);
        if ($price <= 0) {
            return json(['code' => 0, 'msg' => '活动价必须大于0', 'data' => null]);
        }
        // 图片复用标志与默认图片
        $useFallbackImages = intval($this->request->param('use_fallback_images', 0)) ? true : false;
        $imageParam = (string)$this->request->param('image', '/assets/fallback_prizes/fallback_prize_01.png');

        // 可选：供应商名称列表（仅在未指定 supplier_id 时使用）
        $supplierNamesParam = trim((string)$this->request->param('suppliers', 'A121212,琳宝,A333333,奖品供应商测试01'));
        $supplierNames = array_filter(array_map('trim', explode(',', $supplierNamesParam)));

        // 指定的商家/供应商ID（用于固定归属）
        $supplierIdParam = intval($this->request->param('supplier_id', 0));
        $merchantIdParam = intval($this->request->param('merchant_id', 0));

        $now = time();

        // 引用服务：根据活动价自动分配价池（严格按填写价，未命中返回0=未分类）
        try {
            $poolId = \app\common\service\ProfitConfigService::assignByPrice($price);
        } catch (\Throwable $e) {
            $poolId = 0; // 兜底：未分类
        }

        // 获取供应商与商家用户ID
        try {
            $adminModel = new \app\admin\model\Admin();
            $supplierIds = $adminModel->getSupplierUserIds();
            $merchantIds = $adminModel->getMerchantUserIds();
        } catch (\Throwable $e) {
            $supplierIds = [];
            $merchantIds = [];
        }

        // 若提供了供应商名称，尝试映射到用户ID（nickname 或 username）
        $nameToId = [];
        foreach ($supplierNames as $nm) {
            try {
                $row = \think\Db::name('admin')
                    ->where('nickname|username', $nm)
                    ->find();
                if ($row && isset($row['id'])) {
                    $nameToId[$nm] = intval($row['id']);
                }
            } catch (\Throwable $e) {}
        }
        // 拼装最终供应商ID列表（优先用名字映射，否则用角色列表）
        $finalSupplierIds = [];
        foreach ($supplierNames as $nm) {
            if (isset($nameToId[$nm])) { $finalSupplierIds[] = $nameToId[$nm]; }
        }
        if (empty($finalSupplierIds)) { $finalSupplierIds = $supplierIds; }

        // 当没有任何供应商或商家账号可用时，直接写入主奖品表（fa_prize），避免前端无法批量添加
        $fallbackToPrize = (empty($finalSupplierIds) && empty($merchantIds) && $supplierIdParam <= 0 && $merchantIdParam <= 0);
        if ($fallbackToPrize) {
            $createdPrize = [];
            for ($i = 0; $i < $count; $i++) {
                $idx = ($i % 16) + 1;
                $idxStr = str_pad((string)$idx, 2, '0', STR_PAD_LEFT);
                $img = $useFallbackImages ? ('/assets/fallback_prizes/fallback_prize_' . $idxStr . '.png') : $imageParam;
                $orig = round($price + (mt_rand(10, 80) / 10), 2);
                $row = [
                    'prize_name'      => '批量产品-' . date('mdHis') . '-' . mt_rand(1000, 9999),
                    'original_price'  => number_format($orig, 2, '.', ''),
                    'activity_price'  => number_format($price, 2, '.', ''),
                    'status'          => 1,
                    'stock_quantity'  => mt_rand(50, 500),
                    'prize_image'     => $img,
                    'profit_config_id'=> $poolId,
                    'createtime'      => $now,
                    'updatetime'      => $now,
                ];
                try {
                    $pid = Db::name('prize')->insertGetId($row);
                    
                    // 同步奖品到分润配置（如果有配置ID）
                    if ($pid && !empty($row['profit_config_id'])) {
                        $prizeController = new \app\admin\controller\Prize();
                        $prizeData = [
                            'id' => $pid,
                            'name' => $row['prize_name'],
                            'image' => $row['prize_image'],
                            'original_price' => $row['original_price'],
                            'activity_price' => $row['activity_price']
                        ];
                        $prizeController->addPrizeToConfig($row['profit_config_id'], $prizeData, 'merchant');
                    }
                    
                    $createdPrize[] = ['id' => $pid, 'activity_price' => $row['activity_price']];
                } catch (\Throwable $e) {}
            }
        }

        $createdSupplier = [];
        $createdMerchant = [];
        $errors = [];

        // 生成数据：统一插入fa_prize表，根据用户选择的商家/供应商进行绑定
        for ($i = 0; $i < $count; $i++) {
            // 复用占位图片（循环16张），否则使用自定义图片
            $idx = ($i % 16) + 1;
            $idxStr = str_pad((string)$idx, 2, '0', STR_PAD_LEFT);
            $img = $useFallbackImages ? ('/assets/fallback_prizes/fallback_prize_' . $idxStr . '.png') : $imageParam;

            $orig = round($price + (mt_rand(10, 80) / 10), 2); // 原价略高
            $base = [
                'prize_name'      => '批量产品-' . date('mdHis') . '-' . mt_rand(1000, 9999),
                'original_price'  => number_format($orig, 2, '.', ''),
                'activity_price'  => number_format($price, 2, '.', ''),
                'status'          => 1,
                'stock_quantity'  => mt_rand(50, 500),
                'prize_image'     => $img,
                'profit_config_id' => $poolId,
                'price_pool'      => $poolId, // 同步设置price_pool字段
                'createtime'      => $now,
                'updatetime'      => $now,
            ];

            // 根据用户选择设置归属，优先使用指定的ID，否则按奇偶分配
            if ($supplierIdParam > 0) {
                // 用户指定了供应商，所有产品都归属该供应商
                $base['supplier_user_id'] = $supplierIdParam;
            } elseif ($merchantIdParam > 0) {
                // 用户指定了商家，所有产品都归属该商家
                $base['merchant_user_id'] = $merchantIdParam;
            } else {
                // 未指定时按奇偶分配（偶数→供应商，奇数→商家）
                if ($i % 2 === 0 && !empty($finalSupplierIds)) {
                    $sid = $finalSupplierIds[$i % count($finalSupplierIds)];
                    $base['supplier_user_id'] = $sid;
                } elseif ($i % 2 === 1 && !empty($merchantIds)) {
                    $mid = $merchantIds[$i % count($merchantIds)];
                    $base['merchant_user_id'] = $mid;
                }
            }

            try {
                $rowId = Db::name('prize')->insertGetId($base);
                if ($rowId) {
                    // 同步更新分润配置的prizes字段
                    if ($poolId > 0) {
                        $prizeData = [
                            'id' => intval($rowId),
                            'prize_name' => $base['prize_name'],
                            'prize_image' => $base['prize_image'],
                            'original_price' => floatval($base['original_price']),
                            'activity_price' => floatval($base['activity_price']),
                            'stock_quantity' => intval($base['stock_quantity'])
                        ];
                        
                        // 确定奖品类型
                        $prizeType = 'merchant'; // 默认为商家奖品
                        if (isset($base['supplier_user_id']) && !isset($base['merchant_user_id'])) {
                            $prizeType = 'supplier';
                        }
                        
                        // 调用Prize控制器的方法添加到配置
                        $prizeController = new \app\admin\controller\Prize();
                        $addResult = $prizeController->addPrizeToConfig($poolId, $prizeData, $prizeType);
                        
                        if (!$addResult['success'] && stripos($addResult['message'], '已存在') === false) {
                            $errors[] = "奖品创建成功但添加到分润配置失败: " . $addResult['message'];
                        }
                    }
                    
                    if (isset($base['supplier_user_id'])) {
                        $createdSupplier[] = ['id' => $rowId, 'supplier_user_id' => $base['supplier_user_id'], 'activity_price' => $base['activity_price']];
                    }
                    if (isset($base['merchant_user_id'])) {
                        $createdMerchant[] = ['id' => $rowId, 'merchant_user_id' => $base['merchant_user_id'], 'activity_price' => $base['activity_price']];
                    }
                    if (!isset($base['supplier_user_id']) && !isset($base['merchant_user_id'])) {
                        $createdPrize[] = ['id' => $rowId, 'activity_price' => $base['activity_price']];
                    }
                }
            } catch (\Throwable $e) {
                $errMsg = $e->getMessage();
                $errors[] = '奖品入库失败：' . $errMsg;
            }
        }

        // 统计总创建数量（含回落到 fa_prize 的情况），并修复字符串拼接错误
        $totalCreated = count($createdSupplier) + count($createdMerchant) + (isset($createdPrize) ? count($createdPrize) : 0);
        // 当全部失败时，返回明确的错误信息，避免 500
        if ($totalCreated === 0 && !empty($errors)) {
            return json([
                'code' => 0,
                'msg'  => '批量创建失败：' . implode('；', array_slice($errors, 0, 3)),
                'data' => [
                    'price'   => number_format($price, 2),
                    'count'   => 0,
                    'errors'  => $errors,
                    'created_supplier' => [],
                    'created_merchant' => [],
                    'created_prize'    => [],
                ]
            ]);
        }
        // 成功但有部分失败时，在提示中附带失败条数
        $failCount = count($errors);
        $msg = '已创建' . $totalCreated . '个奖品（活动价¥' . number_format($price, 2) . '）';
        if ($failCount > 0) {
            $msg .= '；失败' . $failCount . '条';
        }
        return json([
            'code' => 1,
            'msg'  => $msg,
            'data' => [
                'price'   => number_format($price, 2),
                'count'   => $totalCreated,
                'errors'  => $errors,
                'created_supplier' => $createdSupplier,
                'created_merchant' => $createdMerchant,
                'created_prize'    => isset($createdPrize) ? $createdPrize : [],
            ]
        ]);

    }

    /**
     * 根据用户ID返回供应商显示名称
     */
    private function resolveSupplierNameById($uid)
    {
        if (!$uid) return '';
        try {
            $row = Db::name('admin')->where('id', intval($uid))->field('nickname,username')->find();
            if ($row) {
                return $row['nickname'] ?: $row['username'];
            }
        } catch (\Throwable $e) {}
        return '';
    }
}