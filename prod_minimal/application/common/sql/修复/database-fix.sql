-- 数据库修复脚本（FastAdmin 最小后端环境）
-- 作用：
-- 1) 创建最小化 fa_prize 表，避免订单关联 prize 报错
-- 2) 创建/补齐 fa_device 表关键字段，并用一个管理员ID绑定订单中的设备
-- 3) 兼容将 fa_order.device_id 统一为 varchar(64)
-- 4) 为 fa_order.prize_id 创建占位奖品，避免关联为空导致异常
--
-- 使用前必读：务必先备份数据库！！！
-- 运行环境：MySQL 5.7/8.0

SET NAMES utf8mb4;
SET @DB := DATABASE();

-- 显示当前库名
SELECT @DB AS current_database;

/* =========================
   一、创建最小化 fa_prize 表
   ========================= */
CREATE TABLE IF NOT EXISTS `fa_prize` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `prize_name` varchar(255) NOT NULL DEFAULT '',
  `status` varchar(20) DEFAULT 'normal',
  `createtime` int(11) DEFAULT NULL,
  `updatetime` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='最小化奖品表，供后台订单关联';

/* 奖品状态类型兼容处理：整数用 1，字符用 'normal' */
SELECT DATA_TYPE INTO @prize_status_type
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_prize' AND COLUMN_NAME='status'
LIMIT 1;
SET @prize_status_value := CASE
  WHEN @prize_status_type IN ('int','tinyint','bigint','smallint','mediumint','decimal','numeric') THEN 1
  ELSE 'normal'
END;

/* =========================
   二、创建最小化 fa_device 表（若不存在）
   ========================= */
CREATE TABLE IF NOT EXISTS `fa_device` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `device_id` varchar(64) NOT NULL,
  `sheng_daili_id` int(11) DEFAULT NULL,
  `shi_daili_id` int(11) DEFAULT NULL,
  `quxian_daili_id` int(11) DEFAULT NULL,
  `shebei_goumaizhe_id` int(11) DEFAULT NULL,
  `shebei_pushezhe_id` int(11) DEFAULT NULL,
  `shiti_shangjia_id` int(11) DEFAULT NULL,
  `jiangpin_gongyingshang_id` int(11) DEFAULT NULL,
  `jiangpin_gongyingshang_ids` text DEFAULT NULL,
  `createtime` int(11) DEFAULT NULL,
  `updatetime` int(11) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_device_id` (`device_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='最小化设备表，供订单数据权限过滤';

/* =========================
   三、补齐 fa_device 缺失字段（信息_schema 检测）
   ========================= */
SET @sql := NULL;

-- device_id
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='device_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `device_id` varchar(64) NOT NULL COMMENT "设备ID";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 唯一索引 uniq_device_id
SELECT COUNT(*) INTO @idx_exists FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND INDEX_NAME='uniq_device_id';
SET @sql := IF(@idx_exists=0, 'ALTER TABLE `fa_device` ADD UNIQUE KEY `uniq_device_id` (`device_id`);', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 角色归属字段
SET @cols := 'sheng_daili_id,shi_daili_id,quxian_daili_id,shebei_goumaizhe_id,shebei_pushezhe_id,shiti_shangjia_id,jiangpin_gongyingshang_id,jiangpin_gongyingshang_ids,createtime,updatetime';
-- sheng_daili_id
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='sheng_daili_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `sheng_daili_id` int(11) DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- shi_daili_id
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='shi_daili_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `shi_daili_id` int(11) DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- quxian_daili_id
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='quxian_daili_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `quxian_daili_id` int(11) DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- shebei_goumaizhe_id
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='shebei_goumaizhe_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `shebei_goumaizhe_id` int(11) DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- shebei_pushezhe_id
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='shebei_pushezhe_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `shebei_pushezhe_id` int(11) DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- shiti_shangjia_id
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='shiti_shangjia_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `shiti_shangjia_id` int(11) DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- jiangpin_gongyingshang_id
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='jiangpin_gongyingshang_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `jiangpin_gongyingshang_id` int(11) DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- jiangpin_gongyingshang_ids
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='jiangpin_gongyingshang_ids';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `jiangpin_gongyingshang_ids` text DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- createtime
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='createtime';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `createtime` int(11) DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
-- updatetime
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_device' AND COLUMN_NAME='updatetime';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_device` ADD COLUMN `updatetime` int(11) DEFAULT NULL;', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

/* =========================
   四、统一 fa_order.device_id 为 varchar(64)，并补齐 prize_id
   ========================= */
-- device_id 类型修正/新增
SELECT DATA_TYPE, CHARACTER_MAXIMUM_LENGTH INTO @dtype, @clen
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='device_id' LIMIT 1;
SET @sql := IF(@dtype IS NULL,
  'ALTER TABLE `fa_order` ADD COLUMN `device_id` varchar(64) DEFAULT NULL COMMENT "设备ID";',
  IF(@dtype<>'varchar' OR IFNULL(@clen,0)<64,
     'ALTER TABLE `fa_order` MODIFY COLUMN `device_id` varchar(64) DEFAULT NULL COMMENT "设备ID";',
     'SELECT 1')
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- prize_id 新增（若缺失）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='prize_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `prize_id` int(11) DEFAULT NULL COMMENT "奖品ID";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

/* =========================
   四.1、补齐 fa_order 常用字段（信息_schema 检测，安全追加）
   ========================= */
-- openid（微信OpenID）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='openid';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `openid` varchar(128) DEFAULT NULL COMMENT "微信OpenID";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- pay_user（支付用户昵称/账号）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='pay_user';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `pay_user` varchar(255) DEFAULT NULL COMMENT "支付用户";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- order_amount（订单金额，decimal）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='order_amount';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `order_amount` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT "订单金额";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- balance（余额，decimal）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='balance';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `balance` decimal(10,2) NOT NULL DEFAULT 0.00 COMMENT "余额";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- order_status（订单状态，整型枚举：0待处理等）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='order_status';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `order_status` int(11) NOT NULL DEFAULT 0 COMMENT "订单状态";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- pay_status（支付状态，字符串：pending/paid/cancelled/refunded）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='pay_status';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `pay_status` varchar(20) NOT NULL DEFAULT "pending" COMMENT "支付状态";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- paid_time（支付时间）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='paid_time';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `paid_time` int(11) DEFAULT NULL COMMENT "支付时间";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- refund_time（退款时间）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='refund_time';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `refund_time` int(11) DEFAULT NULL COMMENT "退款时间";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- wx_transaction_id（微信交易号）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='wx_transaction_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `wx_transaction_id` varchar(64) DEFAULT NULL COMMENT "微信交易号";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- verification_code（核销码）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='verification_code';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `verification_code` varchar(64) DEFAULT NULL COMMENT "核销码";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- verification_status（核销状态）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='verification_status';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `verification_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT "核销状态";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- verification_time（核销时间）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='verification_time';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `verification_time` int(11) DEFAULT NULL COMMENT "核销时间";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- prize_name（奖品名称）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='prize_name';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `prize_name` varchar(255) DEFAULT NULL COMMENT "奖品名称";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- config_id（分润配置ID）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='config_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `config_id` int(11) NOT NULL DEFAULT 0 COMMENT "分润配置ID";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 设备归属商家ID（用于后台筛选统计）
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='shiti_shangjia_id';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `shiti_shangjia_id` int(11) NOT NULL DEFAULT 0 COMMENT "设备归属商家ID";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- createtime
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='createtime';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `createtime` int(11) DEFAULT NULL COMMENT "创建时间";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- updatetime
SELECT COUNT(*) INTO @exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_order' AND COLUMN_NAME='updatetime';
SET @sql := IF(@exists=0, 'ALTER TABLE `fa_order` ADD COLUMN `updatetime` int(11) DEFAULT NULL COMMENT "更新时间";', 'SELECT 1');
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

/* =========================
   五、为 fa_order 中出现的 prize_id 创建占位奖品
   ========================= */
INSERT INTO `fa_prize` (`id`, `prize_name`, `status`, `createtime`, `updatetime`)
SELECT DISTINCT o.`prize_id`, CONCAT('占位奖品#', o.`prize_id`), @prize_status_value, UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM `fa_order` o
WHERE o.`prize_id` IS NOT NULL AND o.`prize_id` <> 0
  AND NOT EXISTS (SELECT 1 FROM `fa_prize` p WHERE p.`id` = o.`prize_id`);

-- 修正自增游标
SET @next_ai := (SELECT COALESCE(MAX(id),0)+1 FROM `fa_prize`);
SET @sql := CONCAT('ALTER TABLE `fa_prize` AUTO_INCREMENT = ', @next_ai);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

/* =========================
   六、绑定订单中的设备到一个可用管理员ID
   ========================= */
-- 选一个“正常状态”的管理员ID（若需要指定，请手动将 @ADMIN_ID 改为你的ID）
SELECT DATA_TYPE INTO @admin_status_type
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_admin' AND COLUMN_NAME='status'
LIMIT 1;
SET @admin_status_normal := CASE
  WHEN @admin_status_type IN ('int','tinyint','bigint','smallint','mediumint','decimal','numeric') THEN 1
  ELSE 'normal'
END;
SET @ADMIN_ID := (SELECT a.id FROM `fa_admin` a WHERE a.status=@admin_status_normal ORDER BY a.id LIMIT 1);
SET @ADMIN_ID := IFNULL(@ADMIN_ID, (SELECT a.id FROM `fa_admin` a ORDER BY a.id LIMIT 1));
SELECT @ADMIN_ID AS using_admin_id;

-- 为订单出现的设备创建占位设备，并绑定到该管理员
INSERT INTO `fa_device` (`device_id`, `shiti_shangjia_id`, `jiangpin_gongyingshang_id`, `jiangpin_gongyingshang_ids`, `createtime`, `updatetime`)
SELECT DISTINCT o.`device_id`, @ADMIN_ID, @ADMIN_ID, CONCAT('[', @ADMIN_ID, ']'), UNIX_TIMESTAMP(), UNIX_TIMESTAMP()
FROM `fa_order` o
WHERE o.`device_id` IS NOT NULL AND o.`device_id` <> ''
  AND NOT EXISTS (SELECT 1 FROM `fa_device` d WHERE d.`device_id` = o.`device_id`);

-- 进一步把占位设备的其他角色归属也补齐为该管理员（最大化可见）
UPDATE `fa_device`
SET 
  `shebei_goumaizhe_id` = IFNULL(`shebei_goumaizhe_id`, @ADMIN_ID),
  `shebei_pushezhe_id` = IFNULL(`shebei_pushezhe_id`, @ADMIN_ID),
  `sheng_daili_id` = IFNULL(`sheng_daili_id`, @ADMIN_ID),
  `shi_daili_id` = IFNULL(`shi_daili_id`, @ADMIN_ID),
  `quxian_daili_id` = IFNULL(`quxian_daili_id`, @ADMIN_ID)
WHERE `device_id` IN (
  SELECT DISTINCT o.`device_id` FROM `fa_order` o WHERE o.`device_id` IS NOT NULL AND o.`device_id` <> ''
);

/* =========================
   七、验证（可选）
   ========================= */
-- 检查绑定设备数量
SELECT COUNT(*) AS bound_devices FROM `fa_device` WHERE `shiti_shangjia_id`=@ADMIN_ID;
-- 检查订单数量（可见设备）
SELECT COUNT(*) AS orders_on_bound_devices
FROM `fa_order` o
WHERE o.`device_id` IN (SELECT d.`device_id` FROM `fa_device` d WHERE d.`shiti_shangjia_id`=@ADMIN_ID);

-- 完成
/* =========================
   八、补齐权限节点并追加到权限组（安全，不覆盖原有）
   ========================= */
-- 目标接口节点（如有更多，按同样模式追加即可）
SET @rule_names := 'device/getSuppliers,device/getPriceZones,device/getBuyers,device/getMerchantSuppliers,device/qrcode,prizeapi/list_fenrun';

-- 自适应 fa_auth_rule.status 类型：整型用 1，字符用 'normal'
SELECT DATA_TYPE INTO @ar_status_type
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_auth_rule' AND COLUMN_NAME='status' LIMIT 1;
SET @ar_status_normal := CASE WHEN @ar_status_type IN ('int','tinyint','bigint','smallint','mediumint','decimal','numeric') THEN 1 ELSE 'normal' END;
SET @ar_status_normal_val := CASE WHEN @ar_status_type IN ('int','tinyint','bigint','smallint','mediumint','decimal','numeric') THEN '1' ELSE QUOTE('normal') END;

-- 自适应 fa_auth_rule.type 类型：整型用 1，字符用 'menu'
SELECT DATA_TYPE INTO @ar_type_type
FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_auth_rule' AND COLUMN_NAME='type' LIMIT 1;
SET @ar_type_menu_val := CASE WHEN @ar_type_type IN ('int','tinyint','bigint','smallint','mediumint','decimal','numeric') THEN '1' ELSE QUOTE('menu') END;

-- 检测 weigh 列是否存在
SELECT COUNT(*) INTO @ar_weigh_exists FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=@DB AND TABLE_NAME='fa_auth_rule' AND COLUMN_NAME='weigh';
SET @ar_cols_list := IF(@ar_weigh_exists>0, '`type`,`pid`,`name`,`title`,`status`,`weigh`', '`type`,`pid`,`name`,`title`,`status`');

-- 插入缺失的权限节点（逐项插入，避免重复）
-- device/getSuppliers
SET @ar_sql := CONCAT('INSERT INTO `fa_auth_rule` (', @ar_cols_list, ') SELECT ',
  IF(@ar_weigh_exists>0,
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/getSuppliers'), ',', QUOTE('获取供应商列表'), ',', @ar_status_normal_val, ',0'),
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/getSuppliers'), ',', QUOTE('获取供应商列表'), ',', @ar_status_normal_val)
  ),
  ' WHERE NOT EXISTS (SELECT 1 FROM `fa_auth_rule` WHERE `name`=', QUOTE('device/getSuppliers'), ');'
);
PREPARE stmt FROM @ar_sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- device/getPriceZones
SET @ar_sql := CONCAT('INSERT INTO `fa_auth_rule` (', @ar_cols_list, ') SELECT ',
  IF(@ar_weigh_exists>0,
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/getPriceZones'), ',', QUOTE('获取价位专区'), ',', @ar_status_normal_val, ',0'),
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/getPriceZones'), ',', QUOTE('获取价位专区'), ',', @ar_status_normal_val)
  ),
  ' WHERE NOT EXISTS (SELECT 1 FROM `fa_auth_rule` WHERE `name`=', QUOTE('device/getPriceZones'), ');'
);
PREPARE stmt FROM @ar_sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- device/getBuyers
SET @ar_sql := CONCAT('INSERT INTO `fa_auth_rule` (', @ar_cols_list, ') SELECT ',
  IF(@ar_weigh_exists>0,
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/getBuyers'), ',', QUOTE('获取采购员'), ',', @ar_status_normal_val, ',0'),
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/getBuyers'), ',', QUOTE('获取采购员'), ',', @ar_status_normal_val)
  ),
  ' WHERE NOT EXISTS (SELECT 1 FROM `fa_auth_rule` WHERE `name`=', QUOTE('device/getBuyers'), ');'
);
PREPARE stmt FROM @ar_sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- device/getMerchantSuppliers
SET @ar_sql := CONCAT('INSERT INTO `fa_auth_rule` (', @ar_cols_list, ') SELECT ',
  IF(@ar_weigh_exists>0,
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/getMerchantSuppliers'), ',', QUOTE('获取商家供应商'), ',', @ar_status_normal_val, ',0'),
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/getMerchantSuppliers'), ',', QUOTE('获取商家供应商'), ',', @ar_status_normal_val)
  ),
  ' WHERE NOT EXISTS (SELECT 1 FROM `fa_auth_rule` WHERE `name`=', QUOTE('device/getMerchantSuppliers'), ');'
);
PREPARE stmt FROM @ar_sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- device/qrcode
SET @ar_sql := CONCAT('INSERT INTO `fa_auth_rule` (', @ar_cols_list, ') SELECT ',
  IF(@ar_weigh_exists>0,
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/qrcode'), ',', QUOTE('获取二维码'), ',', @ar_status_normal_val, ',0'),
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('device/qrcode'), ',', QUOTE('获取二维码'), ',', @ar_status_normal_val)
  ),
  ' WHERE NOT EXISTS (SELECT 1 FROM `fa_auth_rule` WHERE `name`=', QUOTE('device/qrcode'), ');'
);
PREPARE stmt FROM @ar_sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- prizeapi/list_fenrun
SET @ar_sql := CONCAT('INSERT INTO `fa_auth_rule` (', @ar_cols_list, ') SELECT ',
  IF(@ar_weigh_exists>0,
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('prizeapi/list_fenrun'), ',', QUOTE('分润配置列表'), ',', @ar_status_normal_val, ',0'),
     CONCAT(@ar_type_menu_val, ',0,', QUOTE('prizeapi/list_fenrun'), ',', QUOTE('分润配置列表'), ',', @ar_status_normal_val)
  ),
  ' WHERE NOT EXISTS (SELECT 1 FROM `fa_auth_rule` WHERE `name`=', QUOTE('prizeapi/list_fenrun'), ');'
);
PREPARE stmt FROM @ar_sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- 计算新增节点ID串
SET @new_rule_ids := (
  SELECT GROUP_CONCAT(id) FROM `fa_auth_rule`
  WHERE `name` IN ('device/getSuppliers','device/getPriceZones','device/getBuyers','device/getMerchantSuppliers','device/qrcode','prizeapi/list_fenrun')
);

-- 追加到管理员/商家组；若 rules='*' 则保持不变
UPDATE `fa_auth_group`
SET `rules` = IF(`rules`='*', `rules`, CONCAT_WS(',', `rules`, @new_rule_ids))
WHERE `id` IN (1,2) AND @new_rule_ids IS NOT NULL;

-- 提示：执行完毕后，在后端目录运行 `php think clear` 清缓存并重新登录

SELECT '数据库修复完成：请刷新后台订单列表' AS done;