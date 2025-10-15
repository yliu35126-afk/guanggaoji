-- 资金流水表定义
-- 手动执行到数据库中（MySQL示例）

CREATE TABLE IF NOT EXISTS `finance_ledger` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `admin_id` int(11) NOT NULL COMMENT '管理员ID',
  `type` varchar(20) NOT NULL COMMENT '类型: income/expense/freeze/unfreeze/adjust',
  `amount` decimal(10,2) NOT NULL COMMENT '金额',
  `source_type` varchar(20) NOT NULL COMMENT '来源类型: order/withdraw/profit/adjust',
  `source_id` int(11) NOT NULL DEFAULT 0 COMMENT '来源ID',
  `balance_after` decimal(10,2) DEFAULT NULL COMMENT '余额快照',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `createtime` int(11) NOT NULL DEFAULT 0 COMMENT '创建时间',
  `updatetime` int(11) NOT NULL DEFAULT 0 COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_admin` (`admin_id`),
  KEY `idx_type` (`type`),
  KEY `idx_source` (`source_type`, `source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='资金流水';