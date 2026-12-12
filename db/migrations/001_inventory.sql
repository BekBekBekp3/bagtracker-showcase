-- 001_inventory: one record per bag from purchase to sale.
-- Approved 2026-11-08. Run once:
--   ssh serverpi "sudo mariadb mp_dashboard" < db/migrations/001_inventory.sql
-- Take a backup first (mariadb-dump to ~/backups/).

SET NAMES utf8mb4;

-- Packages: shipping.amount = freight, new column for import VAT/duty
ALTER TABLE shipping
  ADD COLUMN import_amount DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER amount,
  ADD COLUMN shipped_at DATE NULL AFTER import_amount;
UPDATE shipping SET shipped_at = DATE(created_at);

ALTER TABLE items
  ADD COLUMN sku VARCHAR(10) NULL AFTER id,
  ADD COLUMN status ENUM('købt','på_vej','modtaget','autentificeret','listet','solgt','returneret')
      NOT NULL DEFAULT 'købt' AFTER type,
  ADD COLUMN purchased_at DATE NULL AFTER status,
  ADD COLUMN received_at DATE NULL AFTER purchased_at,
  ADD COLUMN listed_at DATE NULL AFTER received_at,
  ADD COLUMN shipment_id INT NULL AFTER buy_price,
  ADD COLUMN auth_cost DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER shipment_id,
  ADD COLUMN other_cost DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER auth_cost,
  ADD COLUMN platform ENUM('vinted','vestiaire','ebay','depop','andet') NULL AFTER sell_price,
  ADD COLUMN platform_fee DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER platform,
  ADD COLUMN sale_shipping_cost DECIMAL(10,2) NOT NULL DEFAULT 0 AFTER platform_fee,
  ADD COLUMN auth_provider VARCHAR(100) NULL,
  ADD COLUMN auth_certificate_url VARCHAR(500) NULL;

-- SKU in purchase order (imported rows share a timestamp, so id breaks ties): BB-0001..
UPDATE items i
JOIN (SELECT id, ROW_NUMBER() OVER (ORDER BY created_at, id) AS rn FROM items) r ON r.id = i.id
SET i.sku = CONCAT('BB-', LPAD(r.rn, 4, '0'));

-- Dates and status for existing rows
UPDATE items SET purchased_at = DATE(created_at), received_at = DATE(created_at);
UPDATE items SET status = IF(sell_price IS NOT NULL, 'solgt', 'modtaget');

-- The lump-sum shipping row becomes package #1 holding the 92 bags imported 19/10
-- (whole amount as freight; can be split on the package page)
UPDATE items SET shipment_id = 1 WHERE created_at < '2026-10-20';

ALTER TABLE items
  MODIFY sku VARCHAR(10) NOT NULL,
  ADD UNIQUE KEY uq_items_sku (sku),
  ADD KEY idx_items_status (status),
  ADD CONSTRAINT fk_items_shipment FOREIGN KEY (shipment_id) REFERENCES shipping(id) ON DELETE SET NULL;

-- Calculated values (not stored). Package costs are split by buy_price.
CREATE VIEW items_inventory AS
SELECT i.*,
       s.description AS shipment_description,
       COALESCE(s.amount        * i.buy_price / NULLIF(t.pkg_buy, 0), 0) AS shipping_share,
       COALESCE(s.import_amount * i.buy_price / NULLIF(t.pkg_buy, 0), 0) AS import_share,
       i.buy_price
         + COALESCE(s.amount        * i.buy_price / NULLIF(t.pkg_buy, 0), 0)
         + COALESCE(s.import_amount * i.buy_price / NULLIF(t.pkg_buy, 0), 0)
         + i.auth_cost + i.other_cost AS cost_price,
       DATEDIFF(IF(i.status = 'solgt', i.sell_date, CURDATE()), i.purchased_at) AS days_in_stock
FROM items i
LEFT JOIN shipping s ON s.id = i.shipment_id
LEFT JOIN (SELECT shipment_id, SUM(buy_price) AS pkg_buy
           FROM items WHERE shipment_id IS NOT NULL GROUP BY shipment_id) t
       ON t.shipment_id = i.shipment_id;
