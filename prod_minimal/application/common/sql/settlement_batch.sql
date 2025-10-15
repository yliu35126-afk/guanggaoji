-- 结算批次表定义（商户/代理结算）

CREATE TABLE IF NOT EXISTS `settlement_batch` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `batch_no` varchar(40) NOT NULL COMMENT '批次号',
  `role_type` varchar(20) NOT NULL COMMENT 'merchant/agent',
  `start_time` int(11) NOT NULL DEFAULT 0 COMMENT '开始时间',
  `end_time` int(11) NOT NULL DEFAULT 0 COMMENT '结束时间',
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT '总金额',
  `total_count` int(11) NOT NULL DEFAULT 0 COMMENT '记录数',
  `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/settled/failed',
  `admin_id` int(11) NOT NULL DEFAULT 0 COMMENT '创建人',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_batch_no` (`batch_no`),
  KEY `idx_role_status` (`role_type`,`status`),
  KEY `idx_time_range` (`start_time`,`end_time`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='结算批次';