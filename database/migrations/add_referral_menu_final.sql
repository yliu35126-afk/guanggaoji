-- 添加推荐管理菜单项（最终版本）
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 删除可能存在的推荐相关菜单项
DELETE FROM fa_auth_rule WHERE name LIKE 'referral%';

-- 添加推荐管理主菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', 0, 'referral', '推荐管理', 'fa fa-share-alt', '', '', '推荐奖励管理系统', 1, NULL, '', 'tjgl', 'tuijianaguanli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 110, 'normal');

-- 获取刚插入的推荐管理主菜单ID
SET @referral_menu_id = LAST_INSERT_ID();

-- 添加推荐关系子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/index', '推荐关系', 'fa fa-users', '', '', '推荐关系管理', 1, NULL, '', 'tjgx', 'tuijianaguanxi', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐奖励子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/reward', '推荐奖励', 'fa fa-money', '', '', '推荐奖励记录管理', 1, NULL, '', 'tjjl', 'tuijianjiangli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐统计子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/statistics', '推荐统计', 'fa fa-bar-chart', '', '', '推荐统计分析', 1, NULL, '', 'tjtj', 'tuijiantongji', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐配置子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @referral_menu_id, 'referral/config', '推荐配置', 'fa fa-cog', '', '', '推荐系统配置管理', 1, NULL, '', 'tjpz', 'tuijianpeizhi', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐关系的CRUD权限
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/index') AS temp), 'referral/add', '添加', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/index') AS temp), 'referral/edit', '编辑', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/index') AS temp), 'referral/del', '删除', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/index') AS temp), 'referral/multi', '批量更新', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐配置的CRUD权限
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', (SELECT id FROM (SELECT id FROM fa_auth_rule WHERE name = 'referral/config') AS temp), 'referral/generateCode', '生成推荐码', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

SET FOREIGN_KEY_CHECKS = 1;