<?php
// scripts/fix_prizes_20.php
// 目的：将 activity_price=0.01 的模板奖品批量克隆到指定价池（默认 config_id=32，price=20.00）
// 特性：可复用、幂等（按名称+价池+供应商维度判重）、可通过命令行参数覆盖默认值
// 用法：
//   php scripts/fix_prizes_20.php                     # 使用默认：config_id=32, price=20.00
//   php scripts/fix_prizes_20.php 32 20               # 位置参数：config=32, price=20
//   php scripts/fix_prizes_20.php --config=32 --price=20.00
//   php scripts/fix_prizes_20.php config_id=32 price=20.00

use think\Db;

require __DIR__ . '/../thinkphp/base.php';

// ----------------------------- 工具函数 -----------------------------
function parse_args(array $argv): array {
    $configId = 32;  // 默认目标价池ID
    $price    = '20.00'; // 默认目标价位

    // 去掉脚本本身
    array_shift($argv);

    foreach ($argv as $i => $arg) {
        if (preg_match('/^--?config(?:_id)?=(\d+)$/i', $arg, $m)) {
            $configId = (int)$m[1];
            continue;
        }
        if (preg_match('/^--?price=(\d+(?:\.\d+)?)$/i', $arg, $m)) {
            $price = number_format((float)$m[1], 2, '.', '');
            continue;
        }
        if (preg_match('/^config(?:_id)?=(\d+)$/i', $arg, $m)) {
            $configId = (int)$m[1];
            continue;
        }
        if (preg_match('/^price=(\d+(?:\.\d+)?)$/i', $arg, $m)) {
            $price = number_format((float)$m[1], 2, '.', '');
            continue;
        }
    }

    // 位置参数兜底（第一个数字=config_id，第二个数字=price）
    $pos = array_values(array_filter($argv, function ($v) { return preg_match('/^\d+(?:\.\d+)?$/', $v); }));
    if (!empty($pos)) {
        $configId = (int)$pos[0];
        if (isset($pos[1])) {
            $price = number_format((float)$pos[1], 2, '.', '');
        }
    }

    return [$configId, $price];
}

function price_label(string $price): string {
    // 20.00 -> 20, 12.50 -> 12.5
    $normalized = rtrim(rtrim($price, '0'), '.');
    return $normalized;
}

// ----------------------------- 主逻辑 -----------------------------
try {
    @set_time_limit(0);

    list($targetConfigId, $targetPrice) = parse_args($argv);
    $priceLabel = price_label($targetPrice);

    echo "[info] 目标价池 config_id={$targetConfigId}, 目标价位={$targetPrice}\n";

    // 选取模板奖品：activity_price = 0.01 且状态正常
    $sourceQuery = Db::name('prize')
        ->where('activity_price', '0.01')
        ->where('status', 'in', ['normal', 1]);

    $sourcePrizes = $sourceQuery->select();
    if (!$sourcePrizes) {
        echo "[warn] 未找到 activity_price=0.01 且 status=normal 的模板奖品，终止。\n";
        exit(0);
    }

    $inserted = 0;
    $skipped  = 0;

    foreach ($sourcePrizes as $p) {
        // 识别名称字段（兼容 prize_name/name 两种字段名）
        $nameField = isset($p['prize_name']) ? 'prize_name' : (isset($p['name']) ? 'name' : null);
        if ($nameField === null) {
            $skipped++;
            continue;
        }

        $new = $p;
        unset($new['id']);

        $suffix = '【' . $priceLabel . '元区】';
        $currentName = (string)$p[$nameField];
        if (mb_strpos($currentName, $suffix) === false) {
            $new[$nameField] = $currentName . $suffix;
        } else {
            $new[$nameField] = $currentName; // 已含后缀则不再追加
        }

        $new['profit_config_id'] = $targetConfigId;
        $new['activity_price']   = $targetPrice;
        if (array_key_exists('price', $new)) {
            $new['price'] = $targetPrice; // 兼容旧字段
        }
        $new['createtime'] = time();
        $new['updatetime'] = time();

        // 幂等：按 名称 + 目标价池 + （可选）供应商 维度判重
        $existsQuery = Db::name('prize')
            ->where('profit_config_id', $targetConfigId)
            ->where($nameField, $new[$nameField]);
        if (isset($p['supplier_user_id'])) {
            $existsQuery->where('supplier_user_id', $p['supplier_user_id']);
        }
        $exists = $existsQuery->count();
        if ($exists > 0) {
            $skipped++;
            continue;
        }

        Db::name('prize')->insert($new);
        $inserted++;
    }

    echo "✅ 成功复制 {$inserted} 个奖品到 {$priceLabel} 元价池 (config_id={$targetConfigId})\n";
    if ($skipped > 0) {
        echo "ℹ️ 跳过（已存在/缺少名称字段）: {$skipped} 条\n";
    }

} catch (\Throwable $e) {
    fwrite(STDERR, "[error] " . $e->getMessage() . "\n");
    exit(1);
}