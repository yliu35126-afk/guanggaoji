-- 数据库字符集统一更新脚本
-- 将所有表的字符集统一为 utf8mb4 + utf8mb4_general_ci
-- 遵循系统开发规范文档要求

-- 1. 更新数据库默认字符集
ALTER DATABASE CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 2. 更新核心业务表
-- 设备表
ALTER TABLE `fa_device` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_device` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 订单表
ALTER TABLE `fa_order` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_order` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 用户表
ALTER TABLE `fa_user` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_user` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 奖品表（系统核心）
ALTER TABLE `fa_prize` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_prize` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 分润记录表
ALTER TABLE `fa_profit_record` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_profit_record` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 设备指令表
ALTER TABLE `fa_command` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_command` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 3. 更新系统管理表
-- 管理员表
ALTER TABLE `fa_admin` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_admin` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 权限规则表
ALTER TABLE `fa_auth_rule` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_auth_rule` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 权限组表
ALTER TABLE `fa_auth_group` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_auth_group` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 权限组访问表
ALTER TABLE `fa_auth_group_access` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_auth_group_access` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 配置表
ALTER TABLE `fa_config` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_config` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 4. 更新业务扩展表
-- 代理商表
ALTER TABLE `fa_agent` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_agent` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 业务监控日志表
ALTER TABLE `fa_business_monitor_log` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_business_monitor_log` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 订单状态日志表
ALTER TABLE `fa_order_status_log` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_order_status_log` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 奖品库存日志表
ALTER TABLE `fa_prize_stock_log` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_prize_stock_log` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 5. 更新推荐系统表
-- 推荐关系表
ALTER TABLE `fa_referral_relation` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_referral_relation` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 推荐奖励表
ALTER TABLE `fa_referral_reward` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_referral_reward` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 推荐配置表
ALTER TABLE `fa_referral_config` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_referral_config` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 6. 更新其他系统表
-- 地区表
ALTER TABLE `fa_area` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_area` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 用户代理关系表
ALTER TABLE `fa_user_agent_relation` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_user_agent_relation` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 附件表
ALTER TABLE `fa_attachment` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
ALTER TABLE `fa_attachment` DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;

-- 7. 验证字符集更新结果
-- 查询所有表的字符集信息
SELECT 
    TABLE_NAME,
    TABLE_COLLATION,
    ENGINE
FROM 
    information_schema.TABLES 
WHERE 
    TABLE_SCHEMA = DATABASE() 
    AND TABLE_NAME LIKE 'fa_%'
ORDER BY 
    TABLE_NAME;

-- 查询所有字段的字符集信息
SELECT 
    TABLE_NAME,
    COLUMN_NAME,
    CHARACTER_SET_NAME,
    COLLATION_NAME
FROM 
    information_schema.COLUMNS 
WHERE 
    TABLE_SCHEMA = DATABASE() 
    AND TABLE_NAME LIKE 'fa_%'
    AND CHARACTER_SET_NAME IS NOT NULL
ORDER BY 
    TABLE_NAME, COLUMN_NAME;