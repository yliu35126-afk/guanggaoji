<?php

namespace app\common\validate;

use think\Validate;

/**
 * 奖品验证器
 */
class PrizeValidate extends Validate
{
    protected $rule = [
        'prize_name' => 'require|max:100',
        'activity_price' => 'require|float|egt:0.01|elt:99999.99',
        'stock_quantity' => 'require|integer|egt:0|elt:10000',
        'stock_probability' => 'float|egt:0.01|elt:999.99',
        'random_probability' => 'float|egt:0.01|elt:999.99',
        'supplier_id' => 'integer|gt:0',
        'merchant_id' => 'integer|gt:0',
        'status' => 'require|in:normal,hidden,soldout'
    ];

    protected $message = [
        'prize_name.require' => '奖品名称不能为空',
        'prize_name.max' => '奖品名称长度不能超过100个字符',
        'activity_price.require' => '活动价格不能为空',
        'activity_price.float' => '活动价格必须是数字',
        'activity_price.egt' => '活动价格不能小于0.01',
        'activity_price.elt' => '活动价格不能大于99999.99',
        'stock_quantity.require' => '库存数量不能为空',
        'stock_quantity.integer' => '库存数量必须是整数',
        'stock_quantity.egt' => '库存数量不能小于0',
        'stock_quantity.elt' => '库存数量不能大于10000',
        'stock_probability.float' => '库存概率必须是数字',
        'stock_probability.egt' => '库存概率不能小于0.01',
        'stock_probability.elt' => '库存概率不能大于999.99',
        'random_probability.float' => '随机概率必须是数字',
        'random_probability.egt' => '随机概率不能小于0.01',
        'random_probability.elt' => '随机概率不能大于999.99',
        'supplier_id.integer' => '供应商ID必须是整数',
        'supplier_id.gt' => '供应商ID必须大于0',
        'merchant_id.integer' => '商户ID必须是整数',
        'merchant_id.gt' => '商户ID必须大于0',
        'status.require' => '状态不能为空',
        'status.in' => '状态只能是normal、hidden或soldout'
    ];

    protected $scene = [
        'add' => ['prize_name', 'activity_price', 'stock_quantity', 'status'],
        'edit' => ['prize_name', 'activity_price', 'stock_quantity', 'status'],
        'stock_update' => ['stock_quantity'],
        'probability_update' => ['stock_probability', 'random_probability'],
        'supplier_prize' => ['prize_name', 'activity_price', 'stock_quantity', 'supplier_id'],
        'merchant_prize' => ['prize_name', 'activity_price', 'stock_quantity', 'merchant_id']
    ];

    /**
     * 验证奖品库存是否充足
     * @param int $prizeId 奖品ID
     * @param int $requiredQuantity 需要的数量
     * @return array
     */
    public function validateStock($prizeId, $requiredQuantity = 1)
    {
        if (!$prizeId || $prizeId <= 0) {
            return ['code' => 0, 'msg' => '奖品ID无效', 'data' => null];
        }

        if ($requiredQuantity <= 0) {
            return ['code' => 0, 'msg' => '需要数量必须大于0', 'data' => null];
        }

        try {
            $prize = \think\Db::name('prize')
                ->where('id', $prizeId)
                ->field('id, prize_name, stock_quantity, status')
                ->find();

            if (!$prize) {
                return ['code' => 0, 'msg' => '奖品不存在', 'data' => null];
            }

            if ($prize['status'] !== 'normal') {
                return ['code' => 0, 'msg' => '奖品状态异常', 'data' => null];
            }

            if ($prize['stock_quantity'] < $requiredQuantity) {
                return [
                    'code' => 0,
                    'msg' => '库存不足',
                    'data' => [
                        'current_stock' => $prize['stock_quantity'],
                        'required_quantity' => $requiredQuantity
                    ]
                ];
            }

            return [
                'code' => 1,
                'msg' => '库存充足',
                'data' => [
                    'prize_id' => $prize['id'],
                    'prize_name' => $prize['prize_name'],
                    'current_stock' => $prize['stock_quantity'],
                    'required_quantity' => $requiredQuantity
                ]
            ];

        } catch (\Exception $e) {
            return ['code' => 0, 'msg' => '验证失败：' . $e->getMessage(), 'data' => null];
        }
    }

    /**
     * 验证奖品价格区间
     * @param float $price 价格
     * @param float $minPrice 最小价格
     * @param float $maxPrice 最大价格
     * @return array
     */
    public function validatePriceRange($price, $minPrice = 0, $maxPrice = 99999.99)
    {
        if (!is_numeric($price) || $price < 0) {
            return ['code' => 0, 'msg' => '价格格式无效', 'data' => null];
        }

        if ($price < $minPrice) {
            return ['code' => 0, 'msg' => "价格不能低于{$minPrice}元", 'data' => null];
        }

        if ($price > $maxPrice) {
            return ['code' => 0, 'msg' => "价格不能高于{$maxPrice}元", 'data' => null];
        }

        return ['code' => 1, 'msg' => '价格验证通过', 'data' => ['price' => $price]];
    }

    /**
     * 验证奖品概率配置
     * @param array $probabilityConfig 概率配置
     * @return array
     */
    public function validateProbabilityConfig($probabilityConfig)
    {
        if (empty($probabilityConfig) || !is_array($probabilityConfig)) {
            return ['code' => 0, 'msg' => '概率配置不能为空', 'data' => null];
        }

        $errors = [];
        $totalProbability = 0;

        foreach ($probabilityConfig as $index => $config) {
            $position = $index + 1;

            if (!isset($config['probability']) || !is_numeric($config['probability'])) {
                $errors[] = "第{$position}个配置：概率值无效";
                continue;
            }

            $probability = floatval($config['probability']);

            if ($probability < 0.01 || $probability > 30.0) {
                $errors[] = "第{$position}个配置：概率值必须在0.01%-30%之间";
            }

            $totalProbability += $probability;
        }

        if ($totalProbability > 100) {
            $errors[] = "总概率不能超过100%，当前：{$totalProbability}%";
        }

        if (!empty($errors)) {
            return ['code' => 0, 'msg' => '概率配置验证失败', 'data' => ['errors' => $errors]];
        }

        return [
            'code' => 1,
            'msg' => '概率配置验证通过',
            'data' => [
                'total_probability' => $totalProbability,
                'config_count' => count($probabilityConfig)
            ]
        ];
    }

    /**
     * 验证奖品归属
     * @param int $prizeId 奖品ID
     * @param int $userId 用户ID
     * @param string $userType 用户类型：supplier 或 merchant
     * @return array
     */
    public function validatePrizeOwnership($prizeId, $userId, $userType = 'supplier')
    {
        if (!$prizeId || !$userId) {
            return ['code' => 0, 'msg' => '参数不能为空', 'data' => null];
        }

        try {
            $field = $userType === 'supplier' ? 'supplier_id' : 'merchant_id';
            
            $prize = \think\Db::name('prize')
                ->where('id', $prizeId)
                ->where($field, $userId)
                ->field('id, prize_name, ' . $field)
                ->find();

            if (!$prize) {
                return ['code' => 0, 'msg' => '奖品不存在或无权限访问', 'data' => null];
            }

            return [
                'code' => 1,
                'msg' => '权限验证通过',
                'data' => [
                    'prize_id' => $prize['id'],
                    'prize_name' => $prize['prize_name'],
                    'owner_id' => $prize[$field],
                    'owner_type' => $userType
                ]
            ];

        } catch (\Exception $e) {
            return ['code' => 0, 'msg' => '验证失败：' . $e->getMessage(), 'data' => null];
        }
    }
}