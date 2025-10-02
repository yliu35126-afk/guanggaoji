-- 添加推荐管理菜单项（UTF8版本）
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 删除可能存在的推荐相关菜单项
DELETE FROM fa_auth_rule WHERE name LIKE 'referral%';

-- 添加推荐管理主菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', 0, 'referral', 'Referral Management', 'fa fa-share-alt', '', '', 'Referral Reward Management System', 1, NULL, '', 'tjgl', 'tuijianaguanli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 110, 'normal');

-- 获取刚插入的推荐管理主菜单ID
SET @referral_menu_id = LAST_INSERT_ID();

-- 添加推荐关系子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/index', 'Referral Relations', 'fa fa-users', '', '', 'Referral Relations Management', 1, NULL, '', 'tjgx', 'tuijianaguanxi', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐奖励子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/reward', 'Referral Rewards', 'fa fa-money', '', '', 'Referral Reward Records Management', 1, NULL, '', 'tjjl', 'tuijianjiangli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐统计子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/statistics', 'Referral Statistics', 'fa fa-bar-chart', '', '', 'Referral Statistics Analysis', 1, NULL, '', 'tjtj', 'tuijiantongji', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐配置子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/config', 'Referral Config', 'fa fa-cog', '', '', 'Referral System Configuration Management', 1, NULL, '', 'tjpz', 'tuijianpeizhi', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐关系的CRUD权限
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/index') AS temp), 'referral/add', 'Add', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/index') AS temp), 'referral/edit', 'Edit', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/index') AS temp), 'referral/del', 'Delete', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/index') AS temp), 'referral/multi', 'Multi', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐配置的权限
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/config') AS temp), 'referral/generateCode', 'Generate Code', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

SET FOREIGN_KEY_CHECKS = 1;