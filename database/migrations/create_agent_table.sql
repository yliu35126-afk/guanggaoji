-- 创建代理管理表
CREATE TABLE IF NOT EXISTS `fa_agent` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT COMMENT 'ID',
  `agent_code` varchar(50) NOT NULL DEFAULT '' COMMENT '代理编号',
  `agent_name` varchar(100) NOT NULL DEFAULT '' COMMENT '代理名称',
  `agent_type` enum('province','city','district') NOT NULL DEFAULT 'district' COMMENT '代理类型:province=省代理,city=市代理,district=区代理',
  `parent_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '上级代理ID',
  `province_code` varchar(10) NOT NULL DEFAULT '' COMMENT '省份编码',
  `province_name` varchar(50) NOT NULL DEFAULT '' COMMENT '省份名称',
  `city_code` varchar(10) NOT NULL DEFAULT '' COMMENT '城市编码',
  `city_name` varchar(50) NOT NULL DEFAULT '' COMMENT '城市名称',
  `district_code` varchar(10) NOT NULL DEFAULT '' COMMENT '区县编码',
  `district_name` varchar(50) NOT NULL DEFAULT '' COMMENT '区县名称',
  `contact_person` varchar(50) NOT NULL DEFAULT '' COMMENT '联系人',
  `contact_phone` varchar(20) NOT NULL DEFAULT '' COMMENT '联系电话',
  `contact_email` varchar(100) NOT NULL DEFAULT '' COMMENT '联系邮箱',
  `profit_percentage` decimal(5,2) NOT NULL DEFAULT '0.00' COMMENT '分润比例(%)',
  `level` tinyint(1) NOT NULL DEFAULT '3' COMMENT '代理级别:1=省级,2=市级,3=区级',
  `status` enum('normal','disabled') NOT NULL DEFAULT 'normal' COMMENT '状态:normal=正常,disabled=禁用',
  `admin_id` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '关联管理员ID',
  `remark` text COMMENT '备注',
  `createtime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '创建时间',
  `updatetime` int(10) unsigned NOT NULL DEFAULT '0' COMMENT '更新时间',
  PRIMARY KEY (`id`),
  UNIQUE KEY `agent_code` (`agent_code`),
  KEY `parent_id` (`parent_id`),
  KEY `agent_type` (`agent_type`),
  KEY `province_code` (`province_code`),
  KEY `city_code` (`city_code`),
  KEY `district_code` (`district_code`),
  KEY `admin_id` (`admin_id`),
  KEY `status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 COLLATE=utf8_general_ci COMMENT='代理管理表';

-- 插入示例数据
INSERT INTO `fa_agent` (`id`, `agent_code`, `agent_name`, `agent_type`, `parent_id`, `province_code`, `province_name`, `city_code`, `city_name`, `district_code`, `district_name`, `contact_person`, `contact_phone`, `contact_email`, `profit_percentage`, `level`, `status`, `admin_id`, `remark`, `createtime`, `updatetime`) VALUES
(1, 'A110000', '北京省级代理', 'province', 0, '110000', '北京市', '', '', '', '', '张三', '13800138001', 'beijing@example.com', 15.00, 1, 'normal', 0, '北京省级代理商', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(2, 'A110100', '北京市级代理', 'city', 1, '110000', '北京市', '110100', '北京市', '', '', '李四', '13800138002', 'beijing_city@example.com', 10.00, 2, 'normal', 0, '北京市级代理商', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(3, 'A110101', '东城区代理', 'district', 2, '110000', '北京市', '110100', '北京市', '110101', '东城区', '王五', '13800138003', 'dongcheng@example.com', 5.00, 3, 'normal', 0, '东城区代理商', UNIX_TIMESTAMP(), UNIX_TIMESTAMP()),
(4, 'A110102', '西城区代理', 'district', 2, '110000', '北京市', '110100', '北京市', '110102', '西城区', '赵六', '13800138004', 'xicheng@example.com', 5.00, 3, 'normal', 0, '西城区代理商', UNIX_TIMESTAMP(), UNIX_TIMESTAMP());