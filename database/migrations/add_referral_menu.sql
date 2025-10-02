-- 添加推荐管理菜单项
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 添加推荐管理主菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', 0, 'referral', 'Referral Management', 'fa fa-share-alt', '', '', 'Referral Reward Management System', 1, NULL, '', 'tjgl', 'tuijianaguanli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 110, 'normal');

-- 获取刚插入的推荐管理主菜单ID
SET @referral_menu_id = LAST_INSERT_ID();

-- 添加推荐关系子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/referral', 'Referral Relations', 'fa fa-users', '', '', 'Referral Relations Management', 1, NULL, '', 'tjgx', 'tuijianaguanxi', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐奖励子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/reward', 'Referral Rewards', 'fa fa-money', '', '', 'Referral Reward Records Management', 1, NULL, '', 'tjjl', 'tuijianjiangli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐统计子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/stats', 'Referral Statistics', 'fa fa-bar-chart', '', '', 'Referral Statistics Analysis', 1, NULL, '', 'tjtj', 'tuijiantongji', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐配置子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/config', 'Referral Config', 'fa fa-cog', '', '', 'Referral System Configuration Management', 1, NULL, '', 'tjpz', 'tuijianpeizhi', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 获取推荐关系菜单ID
SET @referral_list_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/referral');

-- 添加相关的权限节点
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES 
('file', @referral_list_id, 'referral/referral/index', 'View', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/add', 'Add', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/edit', 'Edit', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/del', 'Del', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/generateCode', 'Generate Code', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_list_id, 'referral/referral/createRelation', 'Create Relation', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 获取推荐奖励菜单ID
SET @referral_reward_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/reward');

-- 添加推荐奖励权限节点
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES 
('file', @referral_reward_id, 'referral/reward/index', 'View', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 获取推荐统计菜单ID
SET @referral_stats_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/stats');

-- 添加推荐统计权限节点
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES 
('file', @referral_stats_id, 'referral/stats/index', 'View', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 获取推荐配置菜单ID
SET @referral_config_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/config');

-- 添加推荐配置权限节点
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES 
('file', @referral_config_id, 'referral/config/index', 'View', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_config_id, 'referral/config/save', 'Save', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

SET FOREIGN_KEY_CHECKS = 1;