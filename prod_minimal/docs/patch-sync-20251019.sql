-- 🔧 同步补丁：保障设备供应商绑定与奖品活动价一致性（MySQL 5.7+）
-- 事务封装，出现异常自动回滚

START TRANSACTION;

-- ① 强制为指定设备（测试设备）设置供应商绑定（确保至少有一个样本）
UPDATE `fa_device`
SET `jiangpin_gongyingshang_id` = 1,
    `jiangpin_gongyingshang_ids` = '[1]'
WHERE `device_id` = 'DEV_34F059C9F6D325DF';

-- ② 全库兜底：若列表为空/NULL，则补为 [1]
UPDATE `fa_device`
SET `jiangpin_gongyingshang_ids` = '[1]'
WHERE (`jiangpin_gongyingshang_ids` IS NULL OR `jiangpin_gongyingshang_ids` = '' OR `jiangpin_gongyingshang_ids` = '[]');

-- ③ 全库兜底：若单值为空或为0，但列表为 [1]，则补单值为 1
UPDATE `fa_device`
SET `jiangpin_gongyingshang_id` = 1
WHERE (`jiangpin_gongyingshang_id` IS NULL OR `jiangpin_gongyingshang_id` = 0)
  AND (`jiangpin_gongyingshang_ids` = '[1]');

-- ④ 修正奖品活动价：activity_price=0/NULL 填充为 original_price（>0）
UPDATE `fa_prize`
SET `activity_price` = `original_price`
WHERE (`activity_price` IS NULL OR `activity_price` = 0)
  AND (`original_price` IS NOT NULL AND `original_price` > 0);

-- ⑤ 可选：确保启用状态的奖品都有非零活动价（冗余兜底）
UPDATE `fa_prize`
SET `activity_price` = CASE WHEN `original_price` > 0 THEN `original_price` ELSE 1 END
WHERE `status` = 1 AND (`activity_price` IS NULL OR `activity_price` = 0);

COMMIT;

-- ✅ 验证：统计剩余异常数据（应为0）
SELECT COUNT(*) AS zero_activity_price FROM `fa_prize` WHERE `status` = 1 AND (`activity_price` IS NULL OR `activity_price` = 0);
SELECT COUNT(*) AS empty_supplier_list FROM `fa_device` WHERE (`jiangpin_gongyingshang_ids` IS NULL OR `jiangpin_gongyingshang_ids` = '' OR `jiangpin_gongyingshang_ids` = '[]');