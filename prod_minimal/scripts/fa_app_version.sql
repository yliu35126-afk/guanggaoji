-- 初始化 App 版本管理表
CREATE TABLE IF NOT EXISTS `fa_app_version` (
    `id` INT AUTO_INCREMENT PRIMARY KEY,
    `version_code` INT NOT NULL,
    `version_name` VARCHAR(255) NOT NULL,
    `apk_url` VARCHAR(255) NOT NULL,
    `update_log` TEXT,
    `force_update` TINYINT(1) DEFAULT 0,
    `release_time` DATETIME DEFAULT CURRENT_TIMESTAMP,
    `sha256` VARCHAR(64),
    `size` INT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;