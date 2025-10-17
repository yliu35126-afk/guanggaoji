-- 推荐码模块一键修复脚本（可重复执行，安全幂等）
-- 目标：
-- 1) 确保管理员表存在 referral_code 字段；
-- 2) 规范 referral_code 数据（去空白、转大写、去重）；
-- 3) 为 referral_code 建立唯一索引；
-- 4) 为 referral_relation 表补充高频查询索引。
-- 说明：
-- - 自动识别实际表名（支持 fa_ 前缀与无前缀）。
-- - 若当前库版本较旧（如 MySQL 5.7），已使用 INFORMATION_SCHEMA + 动态 SQL 规避 IF NOT EXISTS 兼容性问题。

-- 选择当前数据库
SELECT DATABASE() INTO @db;

/* -------------------------
   一、定位实际表名
--------------------------*/
-- 管理员表（含推荐码字段）
SELECT t.TABLE_NAME
INTO @t_admin
FROM INFORMATION_SCHEMA.TABLES t
WHERE t.TABLE_SCHEMA = @db
  AND t.TABLE_NAME IN ('fa_admin','admin')
ORDER BY FIELD(t.TABLE_NAME,'fa_admin','admin')
LIMIT 1;

-- 推荐关系表
SELECT t.TABLE_NAME
INTO @t_relation
FROM INFORMATION_SCHEMA.TABLES t
WHERE t.TABLE_SCHEMA = @db
  AND t.TABLE_NAME IN ('fa_referral_relation','referral_relation')
ORDER BY FIELD(t.TABLE_NAME,'fa_referral_relation','referral_relation')
LIMIT 1;

/* -------------------------
   二、为管理员表补充 referral_code 列
--------------------------*/
SELECT COUNT(1)
INTO @has_col
FROM INFORMATION_SCHEMA.COLUMNS c
WHERE c.TABLE_SCHEMA=@db AND c.TABLE_NAME=@t_admin AND c.COLUMN_NAME='referral_code';

SET @sql := IF(@has_col=0,
  CONCAT('ALTER TABLE `', @t_admin, '` ADD COLUMN `referral_code` VARCHAR(16) NULL COMMENT ''推荐码'''),
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

/* -------------------------
   三、规范化与去重（在创建唯一索引之前执行）
--------------------------*/
-- 3.1 将空字符串/空白字符串归一为 NULL
SET @sql := CONCAT('UPDATE `', @t_admin, '` SET `referral_code`=NULL WHERE `referral_code` IS NOT NULL AND TRIM(`referral_code`)=''''');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3.2 统一为大写，便于展示与比较
SET @sql := CONCAT("UPDATE `", @t_admin, "` SET `referral_code`=UPPER(`referral_code`) WHERE `referral_code` REGEXP BINARY '[a-z]'");
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 3.3 对重复推荐码，仅保留最小ID一条，其余置为 NULL
SET @sql := CONCAT(
  'UPDATE `', @t_admin, '` a\n',
  'JOIN (\n',
  '  SELECT referral_code, MIN(id) AS keep_id\n',
  '  FROM `', @t_admin, '`\n',
  "  WHERE referral_code IS NOT NULL AND referral_code <> ''\n",
  '  GROUP BY referral_code\n',
  '  HAVING COUNT(*) > 1\n',
  ') d ON a.referral_code = d.referral_code AND a.id <> d.keep_id\n',
  'SET a.referral_code = NULL;'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

/* -------------------------
   四、为 referral_code 创建唯一索引（允许多 NULL）
--------------------------*/
SELECT COUNT(1)
INTO @has_idx
FROM INFORMATION_SCHEMA.STATISTICS s
WHERE s.TABLE_SCHEMA=@db AND s.TABLE_NAME=@t_admin AND s.INDEX_NAME='uk_referral_code';

SET @sql := IF(@has_idx=0,
  CONCAT('ALTER TABLE `', @t_admin, '` ADD UNIQUE KEY `uk_referral_code` (`referral_code`)'),
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

/* -------------------------
   五、推荐关系表常用索引
--------------------------*/
-- referrer_id 索引
SELECT COUNT(1) INTO @has_rel_idx1 FROM INFORMATION_SCHEMA.STATISTICS 
WHERE TABLE_SCHEMA=@db AND TABLE_NAME=@t_relation AND INDEX_NAME='idx_referrer_id';
SET @sql := IF(@has_rel_idx1=0 AND @t_relation IS NOT NULL,
  CONCAT('CREATE INDEX `idx_referrer_id` ON `', @t_relation, '` (`referrer_id`)'),
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- referee_id 索引
SELECT COUNT(1) INTO @has_rel_idx2 FROM INFORMATION_SCHEMA.STATISTICS 
WHERE TABLE_SCHEMA=@db AND TABLE_NAME=@t_relation AND INDEX_NAME='idx_referee_id';
SET @sql := IF(@has_rel_idx2=0 AND @t_relation IS NOT NULL,
  CONCAT('CREATE INDEX `idx_referee_id` ON `', @t_relation, '` (`referee_id`)'),
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- referral_code 索引
SELECT COUNT(1) INTO @has_rel_idx3 FROM INFORMATION_SCHEMA.STATISTICS 
WHERE TABLE_SCHEMA=@db AND TABLE_NAME=@t_relation AND INDEX_NAME='idx_referral_code';
SET @sql := IF(@has_rel_idx3=0 AND @t_relation IS NOT NULL,
  CONCAT('CREATE INDEX `idx_referral_code` ON `', @t_relation, '` (`referral_code`)'),
  'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

/* -------------------------
   六、结果回显（便于一次性查看现状）
--------------------------*/
-- 统计推荐码总体情况
SET @sql := CONCAT(
  'SELECT\n',
  '  (SELECT COUNT(1) FROM `', @t_admin, '`)                        AS total_users,\n',
  '  (SELECT COUNT(1) FROM `', @t_admin, '` WHERE referral_code IS NOT NULL) AS with_code,\n',
  '  (SELECT COUNT(1) FROM (\n',
  '     SELECT referral_code FROM `', @t_admin, '`\n',
  "     WHERE referral_code IS NOT NULL AND referral_code <> ''\n",
  '     GROUP BY referral_code\n',
  '  ) t) AS distinct_codes;'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 完成