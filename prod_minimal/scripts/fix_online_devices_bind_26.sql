-- 修复线上数据库设备绑定与默认配置 (config_id=26)
-- 适用: MySQL 5.7/8.0，按需替换当前库名：USE your_online_db;
-- 执行前建议在图形工具或命令行手动: SET sql_safe_updates=0;

/* 1) 切换到线上当前库（请把 your_online_db 换成真实库名） */
-- USE your_online_db;

/* 2) 备份关键表（幂等，存在则跳过或手动删除后再执行） */
CREATE TABLE IF NOT EXISTS fa_device_backup_20251019 AS
SELECT * FROM fa_device;
CREATE TABLE IF NOT EXISTS fa_profit_config_backup_20251019 AS
SELECT * FROM fa_profit_config;

/* 3) 确保 26 配置启用（不创建新记录，仅启用已存在的 26） */
UPDATE fa_profit_config SET status=1 WHERE id=26;

/* 4) 将 fa_device.config_id 设默认值 26（保留 NULL 允许，但默认填 26） */
ALTER TABLE fa_device MODIFY COLUMN config_id INT(11) NULL DEFAULT 26;

/* 5) 清洗现有设备的空配置：NULL 或 0 -> 26 */
UPDATE fa_device SET config_id=26 WHERE config_id IS NULL OR config_id=0;

/* 6) 重建触发器：插入/更新时自动把空配置绑定为 26 */
DROP TRIGGER IF EXISTS tg_device_bind_default_insert;
DROP TRIGGER IF EXISTS tg_device_bind_default_update;
DELIMITER $$
CREATE TRIGGER tg_device_bind_default_insert
BEFORE INSERT ON fa_device
FOR EACH ROW
BEGIN
  IF NEW.config_id IS NULL OR NEW.config_id = 0 THEN
    SET NEW.config_id = 26;
  END IF;
END$$
DELIMITER ;
DELIMITER $$
CREATE TRIGGER tg_device_bind_default_update
BEFORE UPDATE ON fa_device
FOR EACH ROW
BEGIN
  IF NEW.config_id IS NULL OR NEW.config_id = 0 THEN
    SET NEW.config_id = 26;
  END IF;
END$$
DELIMITER ;

/* 7) 可选：从备份库合并真实设备（如果保留了 beifenxianshang 库）
      把 beifenxianshang 改成你的备份库名；没有备份库可跳过此段 */
-- INSERT INTO fa_device (device_id, config_id, status, create_time, update_time)
-- SELECT d.device_id,
--        IFNULL(NULLIF(d.config_id,0),26) AS config_id,
--        d.status,
--        d.create_time,
--        NOW()
-- FROM beifenxianshang.fa_device d
-- ON DUPLICATE KEY UPDATE
--   config_id = IFNULL(NULLIF(d.config_id,0),26),
--   status    = VALUES(status),
--   update_time = VALUES(update_time);

/* 8) 辅助存储过程：按需注册/修复单台设备（可选） */
DROP PROCEDURE IF EXISTS sp_register_device_if_absent;
DELIMITER $$
CREATE PROCEDURE sp_register_device_if_absent(IN p_device_id VARCHAR(128))
BEGIN
  DECLARE v_exists INT DEFAULT 0;
  SELECT COUNT(*) INTO v_exists FROM fa_device WHERE device_id = p_device_id;
  IF v_exists = 0 THEN
    INSERT INTO fa_device (device_id, config_id, status, create_time, update_time)
    VALUES (p_device_id, 26, 1, NOW(), NOW());
  ELSE
    UPDATE fa_device
      SET config_id = IFNULL(NULLIF(config_id,0),26),
          update_time = NOW()
      WHERE device_id = p_device_id;
  END IF;
END$$
DELIMITER ;

/* 9) 验证 */
-- 检查设备绑定是否已统一到 26：
SELECT COUNT(*) AS total_devices FROM fa_device;
SELECT COUNT(*) AS bound_to_26 FROM fa_device WHERE config_id = 26;
-- 抽查最近更新的设备：
SELECT device_id, config_id, status FROM fa_device ORDER BY device_id DESC LIMIT 10;
-- 检查 26 配置启用状态：
SELECT id, status FROM fa_profit_config WHERE id = 26;
-- 如有奖品表：按需替换表名检查是否有启用奖品
-- SELECT COUNT(*) FROM fa_prize WHERE config_id = 26 AND status = 1;

/* 执行说明：
1) 把 "USE your_online_db;" 改为线上真实库名后整体执行此文件；
2) 如需修复某台设备，执行：CALL sp_register_device_if_absent('真实设备ID');
3) 如保留备份库且其中有现场设备，取消第 7 段注释并执行合并；
4) 完成后用接口：
   https://yiqilishi.com.cn/index.php/api/prizeapi/list_fenrun?device=<真实设备ID>&config_id=26&limit=16&mix=1
   期望返回 code=1 且有 list 数据。
*/