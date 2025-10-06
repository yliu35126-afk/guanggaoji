-- 创建订单状态变更日志表（Agent::logVerification 等业务使用）
CREATE TABLE IF NOT EXISTS `fa_order_status_log` (
  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  `order_id` INT UNSIGNED NOT NULL COMMENT '订单ID（fa_order.id）',
  `old_order_status` TINYINT NOT NULL DEFAULT 0 COMMENT '旧订单状态',
  `new_order_status` TINYINT NOT NULL DEFAULT 0 COMMENT '新订单状态',
  `old_pay_status` VARCHAR(20) NULL COMMENT '旧支付状态',
  `new_pay_status` VARCHAR(20) NULL COMMENT '新支付状态',
  `reason` VARCHAR(64) NULL COMMENT '变更原因',
  `operator_id` INT UNSIGNED NULL COMMENT '操作人ID',
  `operator_name` VARCHAR(64) NULL COMMENT '操作人名称',
  `created_at` DATETIME NOT NULL COMMENT '变更时间',
  PRIMARY KEY (`id`),
  KEY `idx_order_id` (`order_id`),
  KEY `idx_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='订单状态变更日志';