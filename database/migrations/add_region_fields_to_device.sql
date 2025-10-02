-- 为设备表添加省市区字段
-- 执行时间: 2025-01-26

ALTER TABLE `fa_device` 
ADD COLUMN `province_code` varchar(10) DEFAULT NULL COMMENT '省份代码' AFTER `updatetime`,
ADD COLUMN `province_name` varchar(50) DEFAULT NULL COMMENT '省份名称' AFTER `province_code`,
ADD COLUMN `city_code` varchar(10) DEFAULT NULL COMMENT '城市代码' AFTER `province_name`,
ADD COLUMN `city_name` varchar(50) DEFAULT NULL COMMENT '城市名称' AFTER `city_code`,
ADD COLUMN `district_code` varchar(10) DEFAULT NULL COMMENT '区县代码' AFTER `city_name`,
ADD COLUMN `district_name` varchar(50) DEFAULT NULL COMMENT '区县名称' AFTER `district_code`;

-- 添加索引以提高查询性能
ALTER TABLE `fa_device` 
ADD INDEX `idx_province_code` (`province_code`),
ADD INDEX `idx_city_code` (`city_code`),
ADD INDEX `idx_district_code` (`district_code`);

-- 更新现有数据，从代理表中获取地区信息
UPDATE `fa_device` d 
LEFT JOIN `fa_agent` a ON d.quxian_daili_id = a.id AND a.agent_type = 'district'
SET 
    d.province_code = a.province_code,
    d.province_name = a.province_name,
    d.city_code = a.city_code,
    d.city_name = a.city_name,
    d.district_code = a.district_code,
    d.district_name = a.district_name
WHERE d.quxian_daili_id IS NOT NULL AND d.quxian_daili_id > 0;