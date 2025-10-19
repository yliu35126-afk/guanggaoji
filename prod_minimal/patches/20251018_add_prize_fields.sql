-- 20251018_add_prize_fields.sql (safe for MySQL 5.7/5.6)
-- 兼容旧版 MySQL：不使用 ALTER TABLE ... IF NOT EXISTS；改为信息_schema检测+动态DDL
-- 注意：部分图形化客户端可能关闭多语句执行；建议用命令行或开启允许多语句。

SET @db := DATABASE();

-- 添加 merchant_id 字段（如不存在）
SELECT COUNT(*) INTO @col_exists FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@db AND TABLE_NAME='fa_prize' AND COLUMN_NAME='merchant_id';
SET @ddl := IF(@col_exists=0,
  'ALTER TABLE `fa_prize` ADD COLUMN `merchant_id` VARCHAR(50) DEFAULT NULL COMMENT ''所属商家ID'';',
  'SELECT 1;'
);
PREPARE stmt FROM @ddl; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 添加 supplier_id 字段（如不存在）
SELECT COUNT(*) INTO @col_exists2 FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@db AND TABLE_NAME='fa_prize' AND COLUMN_NAME='supplier_id';
SET @ddl2 := IF(@col_exists2=0,
  'ALTER TABLE `fa_prize` ADD COLUMN `supplier_id` VARCHAR(50) DEFAULT NULL COMMENT ''所属供应商ID'';',
  'SELECT 1;'
);
PREPARE stmt2 FROM @ddl2; EXECUTE stmt2; DEALLOCATE PREPARE stmt2;

-- 添加商家过滤组合索引（如不存在）
SELECT COUNT(*) INTO @idx_exists FROM INFORMATION_SCHEMA.STATISTICS
WHERE TABLE_SCHEMA=@db AND TABLE_NAME='fa_prize' AND INDEX_NAME='idx_prize_scope_merchant';
SET @ddl3 := IF(@idx_exists=0,
  'ALTER TABLE `fa_prize` ADD INDEX `idx_prize_scope_merchant` (`merchant_id`, `activity_price`, `status`);',
  'SELECT 1;'
);
PREPARE stmt3 FROM @ddl3; EXECUTE stmt3; DEALLOCATE PREPARE stmt3;

-- 添加供应商过滤组合索引（如不存在）
SELECT COUNT(*) INTO @idx_exists2 FROM INFORMATION_SCHEMA.STATISTICS
WHERE TABLE_SCHEMA=@db AND TABLE_NAME='fa_prize' AND INDEX_NAME='idx_prize_scope_supplier';
SET @ddl4 := IF(@idx_exists2=0,
  'ALTER TABLE `fa_prize` ADD INDEX `idx_prize_scope_supplier` (`supplier_id`, `activity_price`, `status`);',
  'SELECT 1;'
);
PREPARE stmt4 FROM @ddl4; EXECUTE stmt4; DEALLOCATE PREPARE stmt4;

-- 验证输出（可选）
SELECT COLUMN_NAME FROM INFORMATION_SCHEMA.COLUMNS
WHERE TABLE_SCHEMA=@db AND TABLE_NAME='fa_prize' AND COLUMN_NAME IN ('merchant_id','supplier_id');

SELECT INDEX_NAME, SEQ_IN_INDEX, COLUMN_NAME FROM INFORMATION_SCHEMA.STATISTICS
WHERE TABLE_SCHEMA=@db AND TABLE_NAME='fa_prize' AND INDEX_NAME IN ('idx_prize_scope_merchant','idx_prize_scope_supplier')
ORDER BY INDEX_NAME, SEQ_IN_INDEX;