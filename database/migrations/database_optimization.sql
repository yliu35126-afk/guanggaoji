-- 数据库性能优化SQL
-- 为关键表添加索引以提高查询性能
-- MySQL 5.7兼容版本

-- 选择数据库
USE `tv923`;

-- 创建存储过程用于条件创建索引
DELIMITER $$

DROP PROCEDURE IF EXISTS CreateIndexIfNotExists$$
CREATE PROCEDURE CreateIndexIfNotExists(
    IN table_name VARCHAR(128),
    IN index_name VARCHAR(128), 
    IN index_columns VARCHAR(255)
)
BEGIN
    DECLARE index_exists INT DEFAULT 0;
    
    SELECT COUNT(*) INTO index_exists
    FROM information_schema.statistics 
    WHERE table_schema = DATABASE()
    AND table_name = table_name
    AND index_name = index_name;
    
    IF index_exists = 0 THEN
        SET @sql = CONCAT('CREATE INDEX `', index_name, '` ON `', table_name, '` (', index_columns, ')');
        PREPARE stmt FROM @sql;
        EXECUTE stmt;
        DEALLOCATE PREPARE stmt;
    END IF;
END$$

DELIMITER ;

-- 1. 订单表(fa_order)索引优化
CALL CreateIndexIfNotExists('fa_order', 'idx_device_id', '`device_id`');
CALL CreateIndexIfNotExists('fa_order', 'idx_user_id', '`user_id`');
CALL CreateIndexIfNotExists('fa_order', 'idx_pay_status', '`pay_status`');
CALL CreateIndexIfNotExists('fa_order', 'idx_prize_id', '`prize_id`');
CALL CreateIndexIfNotExists('fa_order', 'idx_createtime', '`createtime`');
CALL CreateIndexIfNotExists('fa_order', 'idx_device_createtime', '`device_id`, `createtime`');
CALL CreateIndexIfNotExists('fa_order', 'idx_paystatus_createtime', '`pay_status`, `createtime`');

-- 2. 设备表(fa_device)索引优化
CALL CreateIndexIfNotExists('fa_device', 'idx_status', '`status`');
CALL CreateIndexIfNotExists('fa_device', 'idx_last_access_time', '`last_access_time`');

-- 3. 分润记录表(fa_profit_record)索引优化
CALL CreateIndexIfNotExists('fa_profit_record', 'idx_order_id', '`order_id`');
CALL CreateIndexIfNotExists('fa_profit_record', 'idx_device_id', '`device_id`');
CALL CreateIndexIfNotExists('fa_profit_record', 'idx_profit_user_id', '`profit_user_id`');
CALL CreateIndexIfNotExists('fa_profit_record', 'idx_profit_role', '`profit_role`');
CALL CreateIndexIfNotExists('fa_profit_record', 'idx_createtime', '`createtime`');
CALL CreateIndexIfNotExists('fa_profit_record', 'idx_device_createtime', '`device_id`, `createtime`');

-- 4. 业务监控日志表(fa_business_monitor_log)索引优化
CALL CreateIndexIfNotExists('fa_business_monitor_log', 'idx_type', '`type`');
CALL CreateIndexIfNotExists('fa_business_monitor_log', 'idx_level', '`level`');
CALL CreateIndexIfNotExists('fa_business_monitor_log', 'idx_device_id', '`device_id`');
CALL CreateIndexIfNotExists('fa_business_monitor_log', 'idx_status', '`status`');
CALL CreateIndexIfNotExists('fa_business_monitor_log', 'idx_createtime', '`createtime`');
CALL CreateIndexIfNotExists('fa_business_monitor_log', 'idx_type_level_createtime', '`type`, `level`, `createtime`');

-- 5. 奖品表(fa_prize)索引优化
CALL CreateIndexIfNotExists('fa_prize', 'idx_type', '`type`');
CALL CreateIndexIfNotExists('fa_prize', 'idx_status', '`status`');
CALL CreateIndexIfNotExists('fa_prize', 'idx_supplier', '`supplier`');

-- 清理存储过程
DROP PROCEDURE IF EXISTS CreateIndexIfNotExists;

-- 显示创建的索引
SELECT 
    table_name,
    index_name,
    GROUP_CONCAT(column_name ORDER BY seq_in_index) as columns
FROM information_schema.statistics 
WHERE table_schema = DATABASE()
AND table_name IN ('fa_order', 'fa_device', 'fa_profit_record', 'fa_business_monitor_log', 'fa_prize')
AND index_name NOT IN ('PRIMARY')
GROUP BY table_name, index_name
ORDER BY table_name, index_name;