<?php
// Align prize.activity_price to profit_config.lottery_amount and backfill original_price if missing
// Safe to run multiple times; prints affected rows.

require __DIR__ . '/../thinkphp/start.php';
use think\Db;

function run($sql, $label){
    try {
        $affected = Db::execute($sql);
        echo "[OK] $label affected_rows=" . intval($affected) . "\n";
    } catch (\Throwable $e) {
        echo "[ERR] $label: " . $e->getMessage() . "\n";
    }
}

// 1) 主对齐：将 activity_price 统一为对应价池的 lottery_amount
run(
    "UPDATE prize p JOIN profit_config pc ON p.profit_config_id = pc.id 
      SET p.activity_price = ROUND(pc.lottery_amount, 2)
      WHERE p.profit_config_id IS NOT NULL",
    "align activity_price by profit_config"
);

// 2) 兜底：没有绑定价池但已有活动价为0的，按原价进行最小回填（可选）
run(
    "UPDATE prize SET activity_price = ROUND(original_price, 2)
      WHERE (profit_config_id IS NULL OR profit_config_id=0) AND (activity_price IS NULL OR activity_price=0) AND original_price IS NOT NULL",
    "fallback activity_price to original_price when no profit_config"
);

// 3) 原价缺失回填（优先 price，其次 winning_probability）
run(
    "UPDATE prize SET original_price = price
      WHERE (original_price IS NULL OR original_price=0) AND price IS NOT NULL",
    "backfill original_price from price"
);
run(
    "UPDATE prize SET original_price = winning_probability 
      WHERE (original_price IS NULL OR original_price=0) AND winning_probability IS NOT NULL",
    "backfill original_price from winning_probability"
);

// 4) 规范化保留两位小数
run(
    "UPDATE prize SET activity_price = ROUND(activity_price, 2), original_price = ROUND(original_price, 2)",
    "normalize decimals"
);

echo "Done.\n";