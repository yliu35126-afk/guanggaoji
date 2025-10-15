-- 钱包账户表定义（商户/代理等对象账户）

CREATE TABLE IF NOT EXISTS `wallet_account` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL COMMENT '账户所属用户ID',
  `account_type` varchar(20) NOT NULL DEFAULT 'merchant' COMMENT '账户类型: merchant/agent',
  `balance` decimal(12,2) NOT NULL DEFAULT 0 COMMENT '可用余额',
  `frozen_balance` decimal(12,2) NOT NULL DEFAULT 0 COMMENT '冻结余额',
  `status` enum('normal','disabled') NOT NULL DEFAULT 'normal' COMMENT '状态',
  `createtime` int(11) NOT NULL DEFAULT 0 COMMENT '创建时间',
  `updatetime` int(11) NOT NULL DEFAULT 0 COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `uniq_user_type` (`user_id`,`account_type`),
  KEY `idx_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COMMENT='对象钱包账户';