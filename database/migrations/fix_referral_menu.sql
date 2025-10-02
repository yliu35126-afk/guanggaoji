-- 修复推荐管理菜单配置
-- 删除重复的菜单项并重新添加正确的菜单结构

-- 删除所有推荐相关的菜单项
DELETE FROM fa_auth_rule WHERE name LIKE 'referral%';

-- 重新添加推荐管理主菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', 0, 'referral', 'Referral Management', 'fa fa-share-alt', '', '', 'Referral Reward Management System', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 获取主菜单ID
SET @referral_main_id = LAST_INSERT_ID();

-- 添加推荐关系子菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', @referral_main_id, 'referral/index', 'Referral Relations', 'fa fa-circle-o', '', '', '', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐奖励子菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', @referral_main_id, 'referral/reward', 'Referral Rewards', 'fa fa-circle-o', '', '', '', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐统计子菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', @referral_main_id, 'referral/stats', 'Referral Statistics', 'fa fa-circle-o', '', '', '', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐配置子菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', @referral_main_id, 'referral/config', 'Referral Config', 'fa fa-circle-o', '', '', '', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加权限节点
-- 推荐关系权限
SET @referral_index_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/index');
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES
('file', @referral_index_id, 'referral/index/index', 'View', 'fa fa-circle-o', '', '', '', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_index_id, 'referral/add', 'Add', 'fa fa-circle-o', '', '', '', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_index_id, 'referral/edit', 'Edit', 'fa fa-circle-o', '', '', '', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_index_id, 'referral/del', 'Del', 'fa fa-circle-o', '', '', '', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 推荐奖励权限
SET @referral_reward_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/reward');
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES
('file', @referral_reward_id, 'referral/reward/index', 'View', 'fa fa-circle-o', '', '', '', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 推荐统计权限
SET @referral_stats_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/stats');
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES
('file', @referral_stats_id, 'referral/stats/index', 'View', 'fa fa-circle-o', '', '', '', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 推荐配置权限
SET @referral_config_id = (SELECT id FROM fa_auth_rule WHERE name = 'referral/config');
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES
('file', @referral_config_id, 'referral/config/index', 'View', 'fa fa-circle-o', '', '', '', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @referral_config_id, 'referral/config/save', 'Save', 'fa fa-circle-o', '', '', '', 0, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');