

CREATE TABLE IF NOT EXISTS `fa_profit_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT '主键ID',
  `config_name` varchar(100) NOT NULL DEFAULT '' COMMENT '配置名称',
  `lottery_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT '抽奖金额',
  `config_data` text COMMENT '配置数据JSON',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT '状态: 1启用,0禁用',
  `createtime` int(10) DEFAULT NULL COMMENT '创建时间',
  `updatetime` int(10) DEFAULT NULL COMMENT '更新时间',
  PRIMARY KEY (`id`),
  KEY `idx_status` (`status`),
  KEY `idx_lottery_amount` (`lottery_amount`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='分润配置表';

INSERT INTO `fa_profit_config` (`id`, `config_name`, `lottery_amount`, `config_data`, `status`, `createtime`, `updatetime`)
VALUES (5, '默认分润配置', 0.00, '{"prizes":[]}', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP())
ON DUPLICATE KEY UPDATE `status` = VALUES(`status`);