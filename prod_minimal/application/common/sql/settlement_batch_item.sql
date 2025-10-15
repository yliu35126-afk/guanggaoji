-- 结算批次子表（按结算对象维度汇总：商户/代理账号）

CREATE TABLE IF NOT EXISTS `settlement_batch_item` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `batch_id` int(11) NOT NULL COMMENT '批次ID',
  `role_type` varchar(20) NOT NULL COMMENT 'merchant/agent',
  `subject_id` int(11) NOT NULL COMMENT '结算对象用户ID',
  `subject_name` varchar(100) DEFAULT '' COMMENT '结算对象名称',
  `total_amount` decimal(12,2) NOT NULL DEFAULT 0.00 COMMENT '对象总金额',
  `total_count` int(11) NOT NULL DEFAULT 0 COMMENT '对象笔数',
  `status` varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending/settled/failed',
  `createtime` int(11) NOT NULL DEFAULT 0,
  `updatetime` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_batch_subject` (`batch_id`,`role_type`,`subject_id`),
  KEY `idx_batch` (`batch_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='结算批次子项（按账号汇总）';