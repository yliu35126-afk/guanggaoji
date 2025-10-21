<?php

namespace app\api\controller;

use app\common\controller\Api;
use app\common\library\PrizeService;
use think\Request;

/**
 * 奖品API接口
 */
class Jiangpin extends Api
{
    // 无需登录的接口
    protected $noNeedLogin = ['getJiangpinList'];
    // 无需鉴权的接口
    protected $noNeedRight = ['getJiangpinList'];

    protected $prizeService;

    public function _initialize()
    {
        parent::_initialize();
        $this->prizeService = new PrizeService();
    }

    /**
     * 获取奖品列表 - 支持价格筛选
     * @param Request $request
     * @return \think\Response
     */
    public function getJiangpinList(Request $request)
    {
        try {
            // 获取请求参数
            $params = $request->param();
            
            // 获取供应商用户ID列表
            $supplierUserIds = [];
            if (isset($params['supplier_user_ids'])) {
                $supplierUserIds = json_decode($params['supplier_user_ids'], true);
                if (!is_array($supplierUserIds)) {
                    $supplierUserIds = [];
                }
            }
            
            // 获取商家ID和价格范围
            $merchantId = $params['merchant_id'] ?? null;
            $minPrice = $params['min_price'] ?? null;
            $maxPrice = $params['max_price'] ?? null;
            
            // 构建查询条件
            $where = [];
            
            // 状态过滤 - 只显示正常状态的奖品
            $where['status'] = 1;
            
            // 供应商奖品基本条件：supplier_user_id > 0
            $where['supplier_user_id'] = ['>', 0];
            
            // 供应商过滤
            if (!empty($supplierUserIds)) {
                $where['supplier_user_id'] = ['in', $supplierUserIds];
            }
            
            // 价格范围过滤
            if ($minPrice !== null && $maxPrice !== null && $minPrice > 0 && $maxPrice > 0) {
                $where['activity_price'] = ['between', [$minPrice, $maxPrice]];
            } elseif ($minPrice !== null && $minPrice > 0) {
                $where['activity_price'] = ['>=', $minPrice];
            } elseif ($maxPrice !== null && $maxPrice > 0) {
                $where['activity_price'] = ['<=', $maxPrice];
            }
            
            // 获取奖品数据
            $prizeModel = new \app\admin\model\Prize();
            $list = $prizeModel->where($where)
                ->field('id,prize_name,original_price,activity_price,stock_quantity,prize_image,supplier_user_id,status')
                ->order('id desc')
                ->select();
            
            // 格式化数据
            $supplierPrizes = [];
            $merchantPrizes = [];
            
                foreach ($list as $prize) {
                    // 统一图片URL为绝对HTTPS
                    $img = isset($prize['prize_image']) ? (string)$prize['prize_image'] : '';
                    if (!preg_match('/^https?:\/\//i', $img)) {
                        $img = $img ? cdnurl($img, true) : cdnurl('/assets/fallback_prizes/fallback_prize_01.png', true);
                    }
                    $prizeData = [
                        'id' => $prize['id'],
                        'name' => $prize['prize_name'],
                        'prize_name' => $prize['prize_name'],
                        'original_price' => $prize['original_price'],
                        'activity_price' => $prize['activity_price'],
                        'stock_quantity' => isset($prize['stock_quantity']) ? (int)$prize['stock_quantity'] : 0,
                        'price' => $prize['original_price'], // 前端统一显示原价
                        'image' => $img,
                        'supplier_user_id' => $prize['supplier_user_id'],
                        'type' => 'supplier' // 标记为供应商奖品
                    ];

                    $supplierPrizes[] = $prizeData;
                }
            
            // 如果指定了商家ID，获取商家奖品（从fa_prize表中查询merchant_user_id字段）
            if ($merchantId) {
                $merchantWhere = ['merchant_user_id' => $merchantId, 'status' => 1];
                
                // 商家奖品也应用价格筛选
                if ($minPrice !== null && $maxPrice !== null && $minPrice > 0 && $maxPrice > 0) {
                    $merchantWhere['activity_price'] = ['between', [$minPrice, $maxPrice]];
                } elseif ($minPrice !== null && $minPrice > 0) {
                    $merchantWhere['activity_price'] = ['>=', $minPrice];
                } elseif ($maxPrice !== null && $maxPrice > 0) {
                    $merchantWhere['activity_price'] = ['<=', $maxPrice];
                }
                
                $merchantList = \think\Db::name('prize')->where($merchantWhere)
                    ->field('id,prize_name,original_price,activity_price,stock_quantity,prize_image,merchant_user_id,status')
                    ->order('id desc')
                    ->select();
                
                foreach ($merchantList as $prize) {
                    // 统一图片URL为绝对HTTPS
                    $mimg = isset($prize['prize_image']) ? (string)$prize['prize_image'] : '';
                    if (!preg_match('/^https?:\/\//i', $mimg)) {
                        $mimg = $mimg ? cdnurl($mimg, true) : cdnurl('/assets/fallback_prizes/fallback_prize_01.png', true);
                    }
                    $prizeData = [
                        'id' => $prize['id'],
                        'name' => $prize['prize_name'],
                        'prize_name' => $prize['prize_name'],
                        'original_price' => $prize['original_price'],
                        'activity_price' => $prize['activity_price'],
                        'stock_quantity' => isset($prize['stock_quantity']) ? (int)$prize['stock_quantity'] : 0,
                        'price' => $prize['original_price'], // 前端统一显示原价
                        'image' => $mimg,
                        'merchant_user_id' => $prize['merchant_user_id'],
                        'type' => 'merchant' // 标记为商家奖品
                    ];

                    $merchantPrizes[] = $prizeData;
                }
            }
            
            // 按供应商分组供应商奖品
            $supplierGroups = [];
            $supplierUsers = $this->prizeService->getSupplierUsers();
            
            foreach ($supplierUsers as $supplier) {
                $supplierGroups[$supplier['id']] = [
                    'supplier_id' => $supplier['id'],
                    'supplier_name' => $supplier['nickname'] ?: $supplier['username'],
                    'prizes' => []
                ];
            }
            
            foreach ($supplierPrizes as $prize) {
                $supplierId = $prize['supplier_user_id'];
                if (isset($supplierGroups[$supplierId])) {
                    $supplierGroups[$supplierId]['prizes'][] = $prize;
                }
            }
            
            // 移除没有奖品的供应商
            $supplierGroups = array_filter($supplierGroups, function($group) {
                return !empty($group['prizes']);
            });
            // （已删除）调试日志：返回前统计
            
            return json([
                'code' => 1,
                'msg' => '获取成功',
                'data' => [
                    'supplier_groups' => array_values($supplierGroups),
                    'merchant_prizes' => $merchantPrizes,
                    'total_supplier_prizes' => count($supplierPrizes),
                    'total_merchant_prizes' => count($merchantPrizes),
                    'filter_info' => [
                        'min_price' => $minPrice,
                        'max_price' => $maxPrice,
                        'merchant_id' => $merchantId,
                        'supplier_user_ids' => $supplierUserIds
                    ]
                ]
            ]);
            
        } catch (\Exception $e) {
            // （已删除）调试日志：异常信息
            return json([
                'code' => 0,
                'msg' => '获取奖品列表失败: ' . $e->getMessage(),
                'data' => null
            ]);
        }
    }
}