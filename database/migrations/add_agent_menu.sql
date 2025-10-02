-- 添加代理管理菜单项
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- 添加代理管理主菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', 0, 'agent', '代理管理', 'fa fa-users', '', '', '代理商管理系统', 1, NULL, '', 'dlgl', 'dailiaguanli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 120, 'normal');

-- 获取刚插入的代理管理主菜单ID
SET @agent_menu_id = LAST_INSERT_ID();

-- 添加代理列表子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @agent_menu_id, 'agent/agent', '代理列表', 'fa fa-list', '', '', '代理商列表管理', 1, NULL, '', 'dllb', 'dailialiebiao', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加代理分润子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @agent_menu_id, 'agent/profit', '分润管理', 'fa fa-money', '', '', '代理商分润管理', 1, NULL, '', 'frgl', 'fenrunguanli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 添加地域管理子菜单
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES ('file', @agent_menu_id, 'agent/region', '地域管理', 'fa fa-map-marker', '', '', '代理商地域保护管理', 1, NULL, '', 'dygl', 'diyuguanli', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

-- 获取代理列表菜单ID
SET @agent_list_id = (SELECT id FROM fa_auth_rule WHERE name = 'agent/agent');

-- 添加相关的权限节点
INSERT INTO `fa_auth_rule` (`type`, `pid`, `name`, `title`, `icon`, `url`, `condition`, `remark`, `ismenu`, `menutype`, `extend`, `py`, `pinyin`, `createtime`, `updatetime`, `weigh`, `status`) 
VALUES 
('file', @agent_list_id, 'agent/agent/index', 'View', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @agent_list_id, 'agent/agent/add', 'Add', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @agent_list_id, 'agent/agent/edit', 'Edit', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @agent_list_id, 'agent/agent/del', 'Del', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal'),
('file', @agent_list_id, 'agent/agent/multi', 'Multi', 'fa fa-circle-o', '', '', '', 0, NULL, '', '', '', UNIX_TIMESTAMP(), UNIX_TIMESTAMP(), 0, 'normal');

SET FOREIGN_KEY_CHECKS = 1;