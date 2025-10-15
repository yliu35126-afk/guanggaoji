<?php

namespace app\admin\model;

use think\Model;
use think\Db;

class FinanceLedger extends Model
{
    // 表名
    protected $name = 'finance_ledger';

    // 自动写入时间戳字段
    protected $autoWriteTimestamp = 'integer';

    // 定义时间戳字段名
    protected $createTime = 'createtime';
    protected $updateTime = 'updatetime';
    protected $deleteTime = false;

    /**
     * 关联管理员模型
     */
    public function admin()
    {
        return $this->belongsTo('Admin', 'admin_id', 'id', [], 'LEFT')->setEagerlyType(0);
    }

    /**
     * 记录资金流水
     *
     * @param int    $adminId       管理员ID
     * @param string $type          类型：income|expense|freeze|unfreeze|adjust
     * @param float  $amount        金额
     * @param string $sourceType    来源类型：order|withdraw|profit|adjust
     * @param int    $sourceId      来源ID
     * @param string $remark        备注
     * @param float|null $balanceAfter  记录余额快照（可选）
     * @return bool
     */
    public static function record($adminId, $type, $amount, $sourceType, $sourceId, $remark = '', $balanceAfter = null)
    {
        try {
            $data = [
                'admin_id'      => (int)$adminId,
                'type'          => (string)$type,
                'amount'        => round(floatval($amount), 2),
                'source_type'   => (string)$sourceType,
                'source_id'     => (int)$sourceId,
                'balance_after' => $balanceAfter === null ? null : round(floatval($balanceAfter), 2),
                'remark'        => (string)$remark,
                'createtime'    => time(),
                'updatetime'    => time(),
            ];
            Db::name('finance_ledger')->insert($data);
            return true;
        } catch (\Throwable $e) {
            // 保底日志，不影响主流程
            try { \think\Log::error('写入资金流水失败: ' . $e->getMessage()); } catch (\Throwable $ignored) {}
            return false;
        }
    }
}