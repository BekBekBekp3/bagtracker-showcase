-- 006_model_min_profit: minimum profit per model (DKK). NULL = the page's default (400 kr).
-- Run with:
--   ssh serverpi "sudo mariadb mp_dashboard" < db/migrations/006_model_min_profit.sql
SET NAMES utf8mb4;

ALTER TABLE models ADD COLUMN min_profit DECIMAL(10,2) NULL AFTER guide_sell_price;

-- Cheap totes bought for 280-350 kr
UPDATE models SET min_profit = 250 WHERE brand = 'Hermès' AND name IN ('Tote (andre)', 'Fourre Tout');
