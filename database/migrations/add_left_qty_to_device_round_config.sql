-- 为轮次模式添加left_qty动态扣减和重置机制
-- 创建设备轮次配额管理表

CREATE TABLE IF NOT EXISTS `fa_device_round_quota` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键ID',
  `device_id` varchar(50) NOT NULL DEFAULT '' COMMENT '设备ID',
  `config_id` int(11) NOT NULL DEFAULT 0 COMMENT '分润配置ID',
  `prize_id` int(11) NOT NULL DEFAULT 0 COMMENT '奖品ID',
  `round_quota` int(11) NOT NULL DEFAULT 0 COMMENT '轮次总配额',
  `left_qty` int(11) NOT NULL DEFAULT 0 COMMENT '剩余配额',
  `round_number` int(11) NOT NULL DEFAULT 1 COMMENT '当前轮次号',
  `last_reset_time` int(11) NOT NULL DEFAULT 0 COMMENT '最后重置时间',
  `total_drawn` int(11) NOT NULL DEFAULT 0 COMMENT '累计抽中次数',
  `status` tinyint(1) NOT NULL DEFAULT 1 COMMENT '状态：1=启用，0=禁用',
  `createtime` int(11) NOT NULL DEFAULT 0 COMMENT '创建时间',
  `updatetime` int(11) NOT NULL DEFAULT 0 COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `unique_device_config_prize` (`device_id`, `config_id`, `prize_id`),
  KEY `idx_device_id` (`device_id`),
  KEY `idx_config_id` (`config_id`),
  KEY `idx_prize_id` (`prize_id`),
  KEY `idx_round_number` (`round_number`),
  KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='设备轮次配额管理表';

-- 创建轮次重置日志表
CREATE TABLE IF NOT EXISTS `fa_round_reset_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键ID',
  `device_id` varchar(50) NOT NULL DEFAULT '' COMMENT '设备ID',
  `config_id` int(11) NOT NULL DEFAULT 0 COMMENT '分润配置ID',
  `old_round_number` int(11) NOT NULL DEFAULT 0 COMMENT '旧轮次号',
  `new_round_number` int(11) NOT NULL DEFAULT 0 COMMENT '新轮次号',
  `reset_type` varchar(20) NOT NULL DEFAULT '' COMMENT '重置类型：auto=自动重置，manual=手动重置',
  `reset_reason` varchar(255) NOT NULL DEFAULT '' COMMENT '重置原因',
  `affected_prizes` text COMMENT '受影响的奖品配置（JSON格式）',
  `operator_id` int(11) NOT NULL DEFAULT 0 COMMENT '操作员ID（手动重置时使用）',
  `operator_name` varchar(50) NOT NULL DEFAULT '' COMMENT '操作员姓名',
  `createtime` int(11) NOT NULL DEFAULT 0 COMMENT '创建时间',
  PRIMARY KEY (`id`),
  KEY `idx_device_id` (`device_id`),
  KEY `idx_config_id` (`config_id`),
  KEY `idx_reset_type` (`reset_type`),
  KEY `idx_createtime` (`createtime`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci COMMENT='轮次重置日志表';