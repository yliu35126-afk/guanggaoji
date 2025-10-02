-- 为分润记录表添加审核相关字段
-- 执行时间: 2025-01-27

-- 添加审核相关字段
ALTER TABLE `fa_profit_record` 
ADD COLUMN `lottery_user_id` int(11) DEFAULT NULL COMMENT '抽奖用户ID' AFTER `device_id`,
ADD COLUMN `config_id` int(11) DEFAULT NULL COMMENT '分润配置ID' AFTER `profit_amount`,
ADD COLUMN `config_name` varchar(100) DEFAULT NULL COMMENT '分润配置名称' AFTER `config_id`,
ADD COLUMN `audit_user_id` int(11) DEFAULT NULL COMMENT '审核人ID' AFTER `config_name`,
ADD COLUMN `audit_time` int(10) DEFAULT NULL COMMENT '审核时间' AFTER `audit_user_id`,
ADD COLUMN `audit_remark` text DEFAULT NULL COMMENT '审核备注' AFTER `audit_time`,
ADD COLUMN `prize_info` text DEFAULT NULL COMMENT '奖品信息JSON' AFTER `audit_remark`,
ADD COLUMN `updatetime` int(10) DEFAULT NULL COMMENT '更新时间' AFTER `createtime`;

-- 修改status字段，支持更多状态
ALTER TABLE `fa_profit_record` 
MODIFY COLUMN `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT '状态:pending待审核,approved已通过,rejected已拒绝,paid已支付';

-- 添加索引优化查询性能
ALTER TABLE `fa_profit_record` 
ADD INDEX `idx_lottery_user_id` (`lottery_user_id`),
ADD INDEX `idx_config_id` (`config_id`),
ADD INDEX `idx_status` (`status`),
ADD INDEX `idx_audit_user_id` (`audit_user_id`),
ADD INDEX `idx_createtime` (`createtime`),
ADD INDEX `idx_updatetime` (`updatetime`);

-- 添加外键约束（可选，根据实际情况决定是否启用）
-- ALTER TABLE `fa_profit_record` 
-- ADD CONSTRAINT `fk_profit_record_lottery_user` FOREIGN KEY (`lottery_user_id`) REFERENCES `fa_user` (`id`) ON DELETE SET NULL,
-- ADD CONSTRAINT `fk_profit_record_profit_user` FOREIGN KEY (`profit_user_id`) REFERENCES `fa_user` (`id`) ON DELETE CASCADE,
-- ADD CONSTRAINT `fk_profit_record_config` FOREIGN KEY (`config_id`) REFERENCES `fa_profit_config` (`id`) ON DELETE SET NULL,
-- ADD CONSTRAINT `fk_profit_record_audit_user` FOREIGN KEY (`audit_user_id`) REFERENCES `fa_admin` (`id`) ON DELETE SET NULL;

-- 更新表注释
ALTER TABLE `fa_profit_record` COMMENT = '分润记录表 - 支持审核流程';