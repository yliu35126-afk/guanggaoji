-- Add referral management menu items
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- Add main referral management menu
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', 0, 'referral', 'Referral Management', 'fa fa-share-alt', '', '', 'Referral Reward Management System', 1, NULL, '', 'tjgl', 'tuijianaguanli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 110, 'normal');

-- Get the inserted referral management main menu ID
SET @referral_menu_id = LAST_INSERT_ID();

-- Add referral relations submenu
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/referral', 'Referral Relations', 'fa fa-users', '', '', 'Referral Relations Management', 1, NULL, '', 'tjgx', 'tuijianaguanxi', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- Add referral rewards submenu
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/reward', 'Referral Rewards', 'fa fa-money', '', '', 'Referral Reward Records Management', 1, NULL, '', 'tjjl', 'tuijianjiangli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- Add referral statistics submenu
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/stats', 'Referral Statistics', 'fa fa-bar-chart', '', '', 'Referral Statistics Analysis', 1, NULL, '', 'tjtj', 'tuijiantongji', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- Add referral config submenu
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/config', 'Referral Config', 'fa fa-cog', '', '', 'Referral System Configuration Management', 1, NULL, '', 'tjpz', 'tuijianpeizhi', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- Get referral relations menu ID
SET @referral_list_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/referral');

-- Add related permission nodes
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES 
('file', @referral_list_id, 'referral/referral/index', 'View', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/add', 'Add', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/edit', 'Edit', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/del', 'Del', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/generateCode', 'Generate Code', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/createRelation', 'Create Relation', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- Get referral rewards menu ID
SET @referral_reward_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/reward');

-- Add referral rewards permission nodes
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES 
('file', @referral_reward_id, 'referral/reward/index', 'View', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- Get referral statistics menu ID
SET @referral_stats_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/stats');

-- Add referral statistics permission nodes
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES 
('file', @referral_stats_id, 'referral/stats/index', 'View', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- Get referral config menu ID
SET @referral_config_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/config');

-- Add referral config permission nodes
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES 
('file', @referral_config_id, 'referral/config/index', 'View', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_config_id, 'referral/config/save', 'Save', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

SET FOREIGN_KEY_CHECKS = 1;