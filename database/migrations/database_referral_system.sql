-- Referral System Database Design
-- Charset: utf8, Collation: utf8_general_ci

-- 1. Add referral_code field to fa_admin table
ALTER TABLE `fa_admin` ADD COLUMN `referral_code` varchar(20) DEFAULT '' COMMENT 'Referral Code' AFTER `balance`;
ALTER TABLE `fa_admin` ADD UNIQUE KEY `referral_code` (`referral_code`);

-- 2. Create referral relation table
DROP TABLE IF EXISTS `fa_referral_relation`;
CREATE TABLE `fa_referral_relation` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `referrer_id` int(11) NOT NULL COMMENT 'Referrer ID (Device Purchaser)',
  `referee_id` int(11) NOT NULL COMMENT 'Referee ID (New Device Purchaser)',
  `referral_code` varchar(20) NOT NULL COMMENT 'Used Referral Code',
  `device_id` varchar(50) DEFAULT '' COMMENT 'Device ID Purchased by Referee',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'Status: 1=Active, 0=Inactive',
  `createtime` int(10) DEFAULT NULL COMMENT 'Create Time',
  `updatetime` int(10) DEFAULT NULL COMMENT 'Update Time',
  PRIMARY KEY (`id`),
  KEY `referrer_id` (`referrer_id`),
  KEY `referee_id` (`referee_id`),
  KEY `referral_code` (`referral_code`),
  UNIQUE KEY `referee_unique` (`referee_id`) COMMENT 'Each referee can only have one referral relation'
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='Referral Relation Table';

-- 3. Create referral reward record table
DROP TABLE IF EXISTS `fa_referral_reward`;
CREATE TABLE `fa_referral_reward` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `referrer_id` int(11) NOT NULL COMMENT 'Referrer ID',
  `referee_id` int(11) NOT NULL COMMENT 'Referee ID',
  `device_id` varchar(50) NOT NULL COMMENT 'Device ID',
  `order_id` int(11) DEFAULT NULL COMMENT 'Related Order ID',
  `profit_record_id` int(11) DEFAULT NULL COMMENT 'Related Profit Record ID',
  `reward_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT 'Referral Reward Amount',
  `reward_rate` decimal(5,2) NOT NULL DEFAULT '0.00' COMMENT 'Referral Reward Rate (%)',
  `referee_profit` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT 'Referee Profit Amount',
  `status` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'Status: 1=Paid, 0=Pending',
  `remark` varchar(255) DEFAULT '' COMMENT 'Remark',
  `createtime` int(10) DEFAULT NULL COMMENT 'Create Time',
  `updatetime` int(10) DEFAULT NULL COMMENT 'Update Time',
  PRIMARY KEY (`id`),
  KEY `referrer_id` (`referrer_id`),
  KEY `referee_id` (`referee_id`),
  KEY `device_id` (`device_id`),
  KEY `order_id` (`order_id`),
  KEY `profit_record_id` (`profit_record_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='Referral Reward Record Table';

-- 4. Create referral configuration table
DROP TABLE IF EXISTS `fa_referral_config`;
CREATE TABLE `fa_referral_config` (
  `id` int(11) NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `name` varchar(100) NOT NULL COMMENT 'Config Name',
  `reward_rate` decimal(5,2) NOT NULL DEFAULT '10.00' COMMENT 'Referral Reward Rate (%)',
  `min_profit_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT 'Min Profit Amount to Trigger Referral Reward',
  `max_reward_amount` decimal(10,2) NOT NULL DEFAULT '0.00' COMMENT 'Max Referral Reward Amount per Transaction (0=No Limit)',
  `is_active` tinyint(1) NOT NULL DEFAULT '1' COMMENT 'Is Active: 1=Active, 0=Inactive',
  `description` text COMMENT 'Config Description',
  `createtime` int(10) DEFAULT NULL COMMENT 'Create Time',
  `updatetime` int(10) DEFAULT NULL COMMENT 'Update Time',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='Referral Configuration Table';

-- Insert default referral configuration
INSERT INTO `fa_referral_config` (`name`, `reward_rate`, `min_profit_amount`, `max_reward_amount`, `is_active`, `description`, `createtime`, `updatetime`) 
VALUES ('Default Referral Config', 10.00, 1.00, 0.00, 1, 'Referrer gets 10% of referee profit as referral reward', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());

-- 5. Generate referral codes for existing device purchasers
-- Generate 8-character random referral codes (letters + numbers)
UPDATE `fa_admin` SET `referral_code` = CONCAT(
    SUBSTRING('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', FLOOR(1 + RAND() * 36), 1),
    SUBSTRING('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', FLOOR(1 + RAND() * 36), 1),
    SUBSTRING('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', FLOOR(1 + RAND() * 36), 1),
    SUBSTRING('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', FLOOR(1 + RAND() * 36), 1),
    SUBSTRING('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', FLOOR(1 + RAND() * 36), 1),
    SUBSTRING('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', FLOOR(1 + RAND() * 36), 1),
    SUBSTRING('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', FLOOR(1 + RAND() * 36), 1),
    SUBSTRING('ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789', FLOOR(1 + RAND() * 36), 1)
) WHERE `referral_code` = '' OR `referral_code` IS NULL;