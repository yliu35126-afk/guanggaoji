-- Migration: Fix charset and collation to utf8 + utf8_general_ci
-- Scope: database tv923, all core fa_ tables
-- Note: This migration converts database default, table defaults, and textual columns to utf8/utf8_general_ci.

-- Ensure database default
ALTER DATABASE `tv923` CHARACTER SET utf8 COLLATE utf8_general_ci;

-- Convert core tables
ALTER TABLE `fa_device`              CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_order`               CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_user`                CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_prize`               CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_command`             CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_profit_record`       CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_auth_rule`           CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_order_status_log`    CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_business_monitor_log` CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_agent`               CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_referral_relation`   CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_referral_reward`     CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_referral_config`     CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_config`              CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_admin`               CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_prize_stock_log`     CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_area`                CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_user_agent_relation` CONVERT TO CHARACTER SET utf8 COLLATE utf8_general_ci;

-- Explicitly set table defaults
ALTER TABLE `fa_device`              DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_order`               DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_user`                DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_prize`               DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_command`             DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_profit_record`       DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_auth_rule`           DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_order_status_log`    DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_business_monitor_log` DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_agent`               DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_referral_relation`   DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_referral_reward`     DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_referral_config`     DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_config`              DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_admin`               DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_prize_stock_log`     DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_area`                DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;
ALTER TABLE `fa_user_agent_relation` DEFAULT CHARACTER SET utf8 COLLATE utf8_general_ci;