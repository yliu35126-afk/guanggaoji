-- 为 fa_agent 表增加 user_id 列并建立索引，匹配服务层的保存逻辑
ALTER TABLE `fa_agent`
  ADD COLUMN `user_id` INT(10) UNSIGNED NOT NULL DEFAULT 0 COMMENT '关联前台用户ID' AFTER `admin_id`;
CREATE INDEX `idx_user_id` ON `fa_agent`(`user_id`);