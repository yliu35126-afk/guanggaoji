<?php

namespace app\api\controller;

use app\common\controller\Api;
use think\Db;
use think\Log;

/**
 * 开发辅助工具接口（仅用于联调与数据修复）
 */
class Tools extends Api
{
    // 允许在开发环境下免登录使用此接口
    protected $noNeedLogin = ['batchFillMissingPrizeFields'];
    protected $noNeedRight = ['batchFillMissingPrizeFields'];

    /**
     * 批量补齐奖品的活动价、原价与库存
     * GET/POST: /api/tools/batchFillMissingPrizeFields
     * 可选参数：
     * - config_id: 仅处理指定分润配置中引用的奖品
     * - default_stock: 缺失库存时填充的默认值（默认100）
     * - dry_run: 1=仅预览不写入
     */
    public function batchFillMissingPrizeFields()
    {
        $configId = intval($this->request->param('config_id', 0));
        $defaultStock = intval($this->request->param('default_stock', 100));
        $dryRun = intval($this->request->param('dry_run', 0)) === 1;

        try {
            // 收集需要处理的奖品ID集合
            $targetPrizeIds = [];

            if ($configId > 0) {
                $config = Db::name('profit_config')
                    ->where('id', $configId)
                    ->where('status', 1)
                    ->field('id, config_name, lottery_amount, config_data')
                    ->find();

                if (!$config || empty($config['config_data'])) {
                    return json(['code' => 0, 'msg' => '分润配置不存在或未包含奖品', 'data' => null]);
                }

                $data = json_decode($config['config_data'], true);
                if (is_array($data) && isset($data['prizes'])) {
                    foreach (['supplier', 'merchant'] as $type) {
                        if (isset($data['prizes'][$type]['data']) && is_array($data['prizes'][$type]['data'])) {
                            foreach ($data['prizes'][$type]['data'] as $item) {
                                $pid = intval($item['id'] ?? 0);
                                if ($pid > 0) {
                                    $targetPrizeIds[] = $pid;
                                }
                            }
                        }
                    }
                }
                $targetPrizeIds = array_values(array_unique($targetPrizeIds));
            } else {
                // 未指定配置：处理所有存在缺失字段的奖品记录
                $candidates = Db::name('prize')
                    ->where(function($q){
                        $q->where('original_price', 0)->whereOr('original_price', 'NULL');
                    })
                    ->whereOr(function($q){
                        $q->where('activity_price', 0)->whereOr('activity_price', 'NULL');
                    })
                    ->whereOr(function($q){
                        $q->where('stock_quantity', 0)->whereOr('stock_quantity', 'NULL');
                    })
                    ->field('id')
                    ->select();
                foreach ($candidates as $c) {
                    $targetPrizeIds[] = intval($c['id']);
                }
                $targetPrizeIds = array_values(array_unique($targetPrizeIds));
            }

            if (empty($targetPrizeIds)) {
                return json(['code' => 1, 'msg' => '未发现需要补齐的奖品', 'data' => ['updated' => 0, 'preview' => []]]);
            }

            // 构建 prize_id -> lottery_amount 映射（便于设置活动价）
            $prizeToAmount = [];
            if ($configId > 0) {
                $config = Db::name('profit_config')
                    ->where('id', $configId)
                    ->field('lottery_amount')
                    ->find();
                if ($config) {
                    foreach ($targetPrizeIds as $pid) {
                        $prizeToAmount[$pid] = floatval($config['lottery_amount']);
                    }
                }
            } else {
                // 尝试为每个奖品找到任一包含它的配置金额（若有多配置，则取最小金额）
                $configs = Db::name('profit_config')->where('status', 1)->field('id,lottery_amount,config_data')->select();
                foreach ($configs as $cfg) {
                    $amount = floatval($cfg['lottery_amount']);
                    if (empty($cfg['config_data'])) continue;
                    $data = json_decode($cfg['config_data'], true);
                    foreach (['supplier','merchant'] as $type) {
                        if (isset($data['prizes'][$type]['data']) && is_array($data['prizes'][$type]['data'])) {
                            foreach ($data['prizes'][$type]['data'] as $item) {
                                $pid = intval($item['id'] ?? 0);
                                if ($pid > 0) {
                                    if (!isset($prizeToAmount[$pid])) {
                                        $prizeToAmount[$pid] = $amount;
                                    } else {
                                        $prizeToAmount[$pid] = min($prizeToAmount[$pid], $amount);
                                    }
                                }
                            }
                        }
                    }
                }
            }

            $updated = 0;
            $preview = [];

            foreach ($targetPrizeIds as $pid) {
                $row = Db::name('prize')
                    ->where('id', $pid)
                    ->field('id,prize_name,prize_image,status,original_price,activity_price,stock_quantity')
                    ->find();
                if (!$row) continue;

                $orig = floatval($row['original_price'] ?? 0);
                $act = floatval($row['activity_price'] ?? 0);
                $stock = intval($row['stock_quantity'] ?? 0);
                $name = trim((string)($row['prize_name'] ?? ''));
                $image = trim((string)($row['prize_image'] ?? ''));
                $status = intval($row['status'] ?? 0);
                $poolAmount = isset($prizeToAmount[$pid]) ? floatval($prizeToAmount[$pid]) : 0.0;

                // 计算填充值
                $newAct = $act > 0 ? $act : ($poolAmount > 0 ? $poolAmount : ($orig > 0 ? $orig : 9.90));
                $newOrig = $orig > 0 ? $orig : ($newAct > 0 ? $newAct : 9.90);
                $newStock = $stock > 0 ? $stock : max(1, $defaultStock);
                $newName = $name !== '' ? $name : ('测试奖品' . strval($pid));
                $newImage = $image !== '' ? $image : '/assets/fallback_prizes/fallback_prize_01.png';
                $newStatus = $status > 0 ? $status : 1;

                $preview[] = [
                    'id' => $pid,
                    'name' => (string)($row['prize_name'] ?? ''),
                    'before' => [
                        'original_price' => $orig,
                        'activity_price' => $act,
                        'stock_quantity' => $stock,
                        'prize_name' => $name,
                        'prize_image' => $image,
                        'status' => $status,
                    ],
                    'after' => [
                        'original_price' => $newOrig,
                        'activity_price' => $newAct,
                        'stock_quantity' => $newStock,
                        'prize_name' => $newName,
                        'prize_image' => $newImage,
                        'status' => $newStatus,
                    ]
                ];

                if (!$dryRun) {
                    $res = Db::name('prize')
                        ->where('id', $pid)
                        ->update([
                            'original_price' => $newOrig,
                            'activity_price' => $newAct,
                            'stock_quantity' => $newStock,
                            'prize_name' => $newName,
                            'prize_image' => $newImage,
                            'status' => $newStatus,
                            'updatetime' => time(),
                        ]);
                    if ($res !== false) {
                        $updated++;
                    }
                }
            }

            return json([
                'code' => 1,
                'msg' => $dryRun ? '预览完成' : '补齐完成',
                'data' => [
                    'updated' => $updated,
                    'count' => count($preview),
                    'preview' => $preview,
                ]
            ]);
        } catch (\Exception $e) {
            Log::error('批量补齐奖品字段失败: ' . $e->getMessage());
            return json(['code' => 0, 'msg' => '处理失败：' . $e->getMessage(), 'data' => null]);
        }
    }
}