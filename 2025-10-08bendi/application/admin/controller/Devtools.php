<?php

namespace app\admin\controller;

use app\common\controller\Backend;
use think\Db;

/**
 * 开发辅助工具
 */
class Devtools extends Backend
{
    /**
     * 允许无需登录与权限访问（仅限本地开发环境）
     */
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
     * 批量创建产品（16个），分别绑定商家与供应商，活动价统一39.9
     * 示例：/devtools/seedProducts16?count=16&price=39.9
     * 可选指定供应商名称列表（以逗号分隔）：&suppliers=A121212,琳宝,A333333,奖品供应商测试01
     */
    public function seedProducts16()
    {
        // 读取参数
        $count = intval($this->request->param('count', 16));
        if ($count <= 0) { $count = 16; }
        $price = floatval($this->request->param('price', 39.9));
        if (!is_numeric($price)) { $price = 39.9; }
        $price = round($price, 2);
        // 统一图片（可通过参数覆盖）
        $imageParam = (string)$this->request->param('image', '/assets/img/default_prize.png');

        $supplierNamesParam = trim((string)$this->request->param('suppliers', 'A121212,琳宝,A333333,奖品供应商测试01'));
        $supplierNames = array_filter(array_map('trim', explode(',', $supplierNamesParam)));

        $now = time();

        // 引用服务：根据活动价自动分配价池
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

        if (empty($finalSupplierIds) && empty($merchantIds)) {
            return json(['code' => 0, 'msg' => '未找到可用的供应商或商家用户，请先创建相关账号', 'data' => null]);
        }

        $createdSupplier = [];
        $createdMerchant = [];

        // 生成数据：奇偶分配（偶数→供应商，奇数→商家）
        for ($i = 0; $i < $count; $i++) {
            $orig = round($price + (mt_rand(10, 80) / 10), 2); // 原价略高
            $base = [
                'prize_name'      => '批量产品-' . date('mdHis') . '-' . mt_rand(1000, 9999),
                'original_price'  => number_format($orig, 2, '.', ''),
                'activity_price'  => number_format($price, 2, '.', ''),
                'status'          => 1,
                'stock_quantity'  => mt_rand(50, 500),
                'prize_image'     => $imageParam,
                'random_probability' => mt_rand(10, 90) / 100.0,
                'stock_probability'   => mt_rand(10, 90) / 100.0,
                'profit_config_id' => $poolId,
                'price_pool'       => $poolId,
                'createtime'      => $now,
                'updatetime'      => $now,
            ];

            try {
                if ($i % 2 === 0) {
                    // 供应商产品
                    $sid = 0;
                    if (!empty($finalSupplierIds)) {
                        $sid = intval($finalSupplierIds[$i % count($finalSupplierIds)]);
                    }
                    $row = $base;
                    $row['supplier_user_id'] = $sid;
                    $row['merchant_user_id'] = 0;
                    $row['supplier'] = $this->resolveSupplierNameById($sid) ?: ($supplierNames[$i % max(1, count($supplierNames))] ?? '系统默认供应商');
                    // 不写入不存在的字段

                    $id = Db::name('prize')->insertGetId($row);
                    $createdSupplier[] = ['id' => $id, 'supplier_user_id' => $sid, 'activity_price' => $row['activity_price']];
                } else {
                    // 商家产品
                    $mid = 0;
                    if (!empty($merchantIds)) {
                        $mid = intval($merchantIds[$i % count($merchantIds)]);
                    }
                    $row = $base;
                    $row['merchant_user_id'] = $mid;
                    $row['supplier_user_id'] = 0;
                    $row['supplier'] = '商家自有';
                    // 不写入不存在的字段

                    $id = Db::name('prize')->insertGetId($row);
                    $createdMerchant[] = ['id' => $id, 'merchant_user_id' => $mid, 'activity_price' => $row['activity_price']];
                }
            } catch (\Throwable $e) {
                return json([
                    'code' => 0,
                    'msg'  => '创建失败：' . $e->getMessage(),
                    'data' => [
                        'supplier_created' => $createdSupplier,
                        'merchant_created' => $createdMerchant,
                        'profit_config_id' => $poolId,
                    ]
                ]);
            }
        }

        return json([
            'code' => 1,
            'msg'  => '已创建' . $count . '个产品（活动价¥' . number_format($price, 2) . '），其中供应商' . count($createdSupplier) . '个，商家' . count($createdMerchant) . '个',
            'data' => [
                'price'             => number_format($price, 2),
                'count'             => $count,
                'supplier_created'  => $createdSupplier,
                'merchant_created'  => $createdMerchant,
                'profit_config_id'  => $poolId,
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