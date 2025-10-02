-- 奖品库存变更日志表
-- 用于记录所有奖品库存的变更操作，包括抽奖扣减、手动调整等

CREATE TABLE IF NOT EXISTS `fa_prize_stock_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键ID',
  `prize_id` int(11) NOT NULL COMMENT '奖品ID',
  `device_id` varchar(100) NOT NULL DEFAULT '' COMMENT '设备ID',
  `config_id` int(11) NOT NULL DEFAULT 0 COMMENT '分润配置ID',
  `change_type` varchar(20) NOT NULL DEFAULT '' COMMENT '变更类型：deduct=扣减，add=增加，adjust=调整',
  `change_quantity` int(11) NOT NULL DEFAULT 0 COMMENT '变更数量',
  `before_stock` int(11) NOT NULL DEFAULT 0 COMMENT '变更前库存',
  `after_stock` int(11) NOT NULL DEFAULT 0 COMMENT '变更后库存',
  `reason` varchar(255) NOT NULL DEFAULT '' COMMENT '变更原因',
  `algorithm_type` varchar(50) NOT NULL DEFAULT '' COMMENT '算法类型：库存概率/随机概率',
  `operator_id` int(11) NOT NULL DEFAULT 0 COMMENT '操作员ID（手动调整时使用）',
  `operator_name` varchar(50) NOT NULL DEFAULT '' COMMENT '操作员姓名',
  `remark` text COMMENT '备注信息',
  `createtime` int(11) NOT NULL DEFAULT 0 COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_prize_id` (`prize_id`),
  KEY `idx_device_id` (`device_id`),
  KEY `idx_config_id` (`config_id`),
  KEY `idx_change_type` (`change_type`),
  KEY `idx_createtime` (`createtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='奖品库存变更日志表';