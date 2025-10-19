-- 2239 结构修复（MySQL 5.7 兼容）
-- 运行建议：mysql --force -u root -p 202510042239 < F:\fuwuqi09-26\extracted\backend\prod_minimal\scripts\fix_structure_2239.sql
-- 注：MySQL 5.7 不支持 ADD COLUMN IF NOT EXISTS，使用 --force 忽略重复列错误

USE 202510042239;

-- fa_prize
ALTER TABLE fa_prize ADD COLUMN activity_price DECIMAL(10,2) DEFAULT 0.01 COMMENT '活动价（扫码价）';
ALTER TABLE fa_prize ADD COLUMN profit_config_id INT DEFAULT 26 COMMENT '分润配置ID';
ALTER TABLE fa_prize ADD COLUMN supplier_id INT DEFAULT 1 COMMENT '供应商ID';

-- fa_device
ALTER TABLE fa_device ADD COLUMN config_id INT DEFAULT 26 COMMENT '设备默认配置ID';
ALTER TABLE fa_device ADD COLUMN jiangpin_gongyingshang_id INT DEFAULT 1 COMMENT '默认奖品供应商';
ALTER TABLE fa_device ADD COLUMN jiangpin_gongyingshang_ids TEXT COMMENT '供应商ID数组';

-- fa_order
ALTER TABLE fa_order ADD COLUMN lottery_amount DECIMAL(10,2) DEFAULT 0 COMMENT '抽奖金额';
ALTER TABLE fa_order ADD COLUMN config_id INT DEFAULT 26 COMMENT '对应奖池配置';

-- fa_profit_config
ALTER TABLE fa_profit_config ADD COLUMN lottery_amount DECIMAL(10,2) DEFAULT 0 COMMENT '奖池对应价位';