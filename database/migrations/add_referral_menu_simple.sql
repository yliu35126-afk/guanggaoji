-- 添加推荐管理主菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', 0, 'referral', 'Referral Management', 'fa fa-share-alt', '', '', 'Referral Reward Management System', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐关系子菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', (SELECT id FROM fa_auth_rule WHERE name = 'referral'), 'referral/index', 'Referral Relations', 'fa fa-circle-o', '', '', '', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐奖励子菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', (SELECT id FROM fa_auth_rule WHERE name = 'referral'), 'referral/reward', 'Referral Rewards', 'fa fa-circle-o', '', '', '', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐统计子菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', (SELECT id FROM fa_auth_rule WHERE name = 'referral'), 'referral/stats', 'Referral Statistics', 'fa fa-circle-o', '', '', '', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加推荐配置子菜单
INSERT INTO fa_auth_rule (type, pid, name, title, icon, url, `condition`, remark, ismenu, createtime, updatetime, weigh, status) VALUES ('file', (SELECT id FROM fa_auth_rule WHERE name = 'referral'), 'referral/config', 'Referral Config', 'fa fa-circle-o', '', '', '', 1, UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');