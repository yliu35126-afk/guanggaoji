-- Add round_quota field to fa_prize table for round-based lottery mode
-- Execution time: 2025-01-XX
-- Description: Add round quota field for round-based lottery mode

ALTER TABLE `fa_prize` 
ADD COLUMN `round_quota` int(11) NOT NULL DEFAULT '0' COMMENT 'Round quota (max wins per round in round mode)' 
AFTER `random_probability`;

-- Update table comment
ALTER TABLE `fa_prize` COMMENT = 'Prize management table (supports 3 lottery modes: random, stock, round)';