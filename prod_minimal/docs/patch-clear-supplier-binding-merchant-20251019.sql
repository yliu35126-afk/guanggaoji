-- 🚫 清理商家设备的供应商绑定（避免展示供应商奖品）
-- 作用范围：仅针对之前被兜底补为 [1] 的商家设备
-- 安全策略：仅处理 shiti_shangjia_id > 0 且 jiangpin_gongyingshang_ids='[1]' AND jiangpin_gongyingshang_id=1 的设备

START TRANSACTION;

-- 清理绑定：恢复为空列表与 0
UPDATE `fa_device`
SET `jiangpin_gongyingshang_ids` = '[]',
    `jiangpin_gongyingshang_id` = 0
WHERE `shiti_shangjia_id` > 0
  AND `jiangpin_gongyingshang_ids` = '[1]'
  AND `jiangpin_gongyingshang_id` = 1;

COMMIT;

-- 验证：统计商家设备剩余带供应商列表的数量（理想为0或仅保留用户明确绑定的）
SELECT COUNT(*) AS merchant_devices_with_supplier_list
FROM `fa_device`
WHERE `shiti_shangjia_id` > 0
  AND (`jiangpin_gongyingshang_ids` IS NOT NULL AND `jiangpin_gongyingshang_ids` <> '' AND `jiangpin_gongyingshang_ids` <> '[]');