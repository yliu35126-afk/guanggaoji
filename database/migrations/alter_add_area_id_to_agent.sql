-- 为 fa_agent 表增加 area_id 列并建立索引，用于关联 fa_area
ALTER TABLE `fa_agent`
  ADD COLUMN `area_id` INT(10) UNSIGNED NULL COMMENT '关联fa_area表ID' AFTER `district_name`;
CREATE INDEX `idx_area_id` ON `fa_agent`(`area_id`);