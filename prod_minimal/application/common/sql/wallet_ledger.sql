-- 钱包流水表定义（面向对象账户的资金流水）

CREATE TABLE IF NOT EXISTS `wallet_ledger` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT '用户ID',
  `account_type` varchar(20) NOT NULL DEFAULT 'merchant' COMMENT '账户类型: merchant/agent',
  `type` varchar(20) NOT NULL COMMENT '类型: income/expense/freeze/unfreeze/adjust',
  `amount` decimal(12,2) NOT NULL COMMENT '金额',
  `balance_after` decimal(12,2) DEFAULT NULL COMMENT '余额快照',
  `source_type` varchar(30) NOT NULL COMMENT '来源类型: settlement/withdraw/profit/adjust',
  `source_id` int(11) NOT NULL DEFAULT 0 COMMENT '来源ID',
  `remark` varchar(255) DEFAULT '' COMMENT '备注',
  `createtime` int(11) NOT NULL DEFAULT 0 COMMENT '创建时间',
  `updatetime` int(11) NOT NULL DEFAULT 0 COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_user` (`user_id`),
  KEY `idx_source` (`source_type`,`source_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='对象钱包资金流水';