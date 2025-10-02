-- 订单状态变更日志表
-- 用于记录所有订单状态的变更操作，确保状态流转可追溯

CREATE TABLE IF NOT EXISTS `fa_order_status_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键ID',
  `order_id` int(11) NOT NULL COMMENT '订单ID',
  `old_order_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '变更前订单状态',
  `new_order_status` tinyint(1) NOT NULL DEFAULT 0 COMMENT '变更后订单状态',
  `old_pay_status` varchar(20) NOT NULL DEFAULT '' COMMENT '变更前支付状态',
  `new_pay_status` varchar(20) NOT NULL DEFAULT '' COMMENT '变更后支付状态',
  `reason` varchar(255) NOT NULL DEFAULT '' COMMENT '状态变更原因',
  `operator_id` int(11) NOT NULL DEFAULT 0 COMMENT '操作员ID（系统操作为0）',
  `operator_name` varchar(50) NOT NULL DEFAULT 'system' COMMENT '操作员姓名',
  `operator_type` varchar(20) NOT NULL DEFAULT 'system' COMMENT '操作类型：system=系统自动，admin=管理员，api=接口',
  `extra_data` text COMMENT '额外数据（JSON格式）',
  `ip_address` varchar(45) NOT NULL DEFAULT '' COMMENT '操作IP地址',
  `user_agent` varchar(500) NOT NULL DEFAULT '' COMMENT '用户代理信息',
  `createtime` int(11) NOT NULL DEFAULT 0 COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_order_id` (`order_id`),
  KEY `idx_old_order_status` (`old_order_status`),
  KEY `idx_new_order_status` (`new_order_status`),
  KEY `idx_operator_id` (`operator_id`),
  KEY `idx_createtime` (`createtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='订单状态变更日志表';