-- 004_mp_orders: link bags to Marketplace orders (extension/ -> web/mp_sync_api.php).
-- buy_price stays the item's own price in DKK. Marketplace fee and shipping within
-- Japan are separate (nullable); international freight, duty and VAT stay on packages.
-- Not run until approved. Run with:
--   ssh serverpi "sudo mariadb mp_dashboard" < db/migrations/004_mp_orders.sql
SET NAMES utf8mb4;

ALTER TABLE items
  ADD COLUMN mp_order_id VARCHAR(20) NULL AFTER sku,
  ADD COLUMN mp_status VARCHAR(50) NULL AFTER status,
  ADD COLUMN store ENUM('storea','storeb','storec','andet') NULL AFTER mp_status,
  ADD COLUMN item_url VARCHAR(500) NULL AFTER store,
  ADD COLUMN image_url VARCHAR(500) NULL AFTER item_url,
  ADD COLUMN title_jp VARCHAR(255) NULL AFTER type,
  ADD COLUMN buy_price_jpy INT NULL AFTER buy_price,
  ADD COLUMN mp_fee_jpy INT NULL AFTER buy_price_jpy,
  ADD COLUMN domestic_shipping_jpy INT NULL AFTER mp_fee_jpy,
  ADD COLUMN mp_synced_at DATETIME NULL,
  ADD UNIQUE KEY uq_items_mp_order (mp_order_id);

-- Bags already typed in by hand (matched on 2026-11-28 against /en/profile/)
UPDATE items SET mp_order_id = 'xclc23' WHERE sku = 'BB-0094';  -- LV Jeune Fille
UPDATE items SET mp_order_id = 'xclc1'  WHERE sku = 'BB-0095';  -- Supreme Side Arc Crewneck
UPDATE items SET mp_order_id = 'xclc6'  WHERE sku = 'BB-0096';  -- LV Alma
UPDATE items SET mp_order_id = 'xclc7'  WHERE sku = 'BB-0097';  -- LV Speedy 40
UPDATE items SET mp_order_id = 'xclc5'  WHERE sku = 'BB-0098';  -- LV Petit Noé
UPDATE items SET mp_order_id = 'xclc16' WHERE sku = 'BB-0099';  -- Prada Nylon
UPDATE items SET mp_order_id = 'xclc19' WHERE sku = 'BB-0100';  -- LV Speedy 30
UPDATE items SET mp_order_id = 'xclc24' WHERE sku = 'BB-0101';  -- Fendi Mamma Baguette
