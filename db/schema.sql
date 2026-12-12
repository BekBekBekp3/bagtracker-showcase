-- Schema for database mp_dashboard (MariaDB 11.8 on the Pi).
-- Read 2026-11-08 after migration 001_inventory (002_listings added 2026-11-21, 003_withdrawals 2026-11-22, 004_mp_orders + 005_models + 006_model_min_profit 2026-11-29), with:
--   ssh serverpi "sudo mariadb mp_dashboard -e 'SHOW CREATE TABLE items\G SHOW CREATE TABLE shipping\G'"
-- AUTO_INCREMENT counters removed. Tables scraper_items and users are not included here.
-- Changes to the schema go in db/migrations/NNN_name.sql (see CLAUDE.md).

SET NAMES utf8mb4;

-- Packages: bags sent home together. amount = freight, import_amount = import VAT/duty.
CREATE TABLE `shipping` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `description` varchar(255) NOT NULL,
  `amount` decimal(10,2) NOT NULL,
  `import_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `shipped_at` date DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- One row per bag, from purchase to sale. type = model, sell_date = sold date.
CREATE TABLE `items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sku` varchar(10) NOT NULL,
  `mp_order_id` varchar(20) DEFAULT NULL,
  `brand` varchar(100) NOT NULL,
  `type` varchar(100) NOT NULL,
  `title_jp` varchar(255) DEFAULT NULL,
  `status` enum('købt','på_vej','modtaget','autentificeret','listet','solgt','returneret') NOT NULL DEFAULT 'købt',
  `mp_status` varchar(50) DEFAULT NULL,
  `store` enum('storea','storeb','storec','andet') DEFAULT NULL,
  `item_url` varchar(500) DEFAULT NULL,
  `image_url` varchar(500) DEFAULT NULL,
  `purchased_at` date DEFAULT NULL,
  `received_at` date DEFAULT NULL,
  `listed_at` date DEFAULT NULL,
  `buy_price` decimal(10,2) NOT NULL,
  `buy_price_jpy` int(11) DEFAULT NULL,
  `mp_fee_jpy` int(11) DEFAULT NULL,
  `domestic_shipping_jpy` int(11) DEFAULT NULL,
  `shipment_id` int(11) DEFAULT NULL,
  `auth_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `other_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sell_price` decimal(10,2) DEFAULT NULL,
  `platform` enum('vinted','vestiaire','ebay','depop','andet') DEFAULT NULL,
  `platform_fee` decimal(10,2) NOT NULL DEFAULT 0.00,
  `sale_shipping_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `sell_date` date DEFAULT NULL,
  `auth_provider` varchar(100) DEFAULT NULL,
  `auth_certificate_url` varchar(500) DEFAULT NULL,
  `mp_synced_at` datetime DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_items_sku` (`sku`),
  UNIQUE KEY `uq_items_mp_order` (`mp_order_id`),
  KEY `idx_items_status` (`status`),
  KEY `fk_items_shipment` (`shipment_id`),
  CONSTRAINT `fk_items_shipment` FOREIGN KEY (`shipment_id`) REFERENCES `shipping` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Calculated values (not stored). Package costs are split by buy_price.
-- Profit and profit % are calculated in web/lib.php (profit(), profit_pct()).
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

-- From 002_listings: listing text, photos and platform listings per bag
-- The listing, written once per bag and used on every platform
CREATE TABLE item_listing (
  item_id INT NOT NULL,
  title VARCHAR(150) NOT NULL DEFAULT '',
  description TEXT NULL,
  item_condition ENUM('ny_med_mærke','ny_uden_mærke','meget_god','god','tilfredsstillende') NULL,
  color VARCHAR(50) NULL,
  material VARCHAR(80) NULL,
  width_cm DECIMAL(5,1) NULL,
  height_cm DECIMAL(5,1) NULL,
  depth_cm DECIMAL(5,1) NULL,
  date_code VARCHAR(50) NULL,
  included VARCHAR(255) NULL,          -- e.g. dustbag, box, receipt
  price DECIMAL(10,2) NULL,            -- default asking price; can differ per platform below
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (item_id),
  CONSTRAINT fk_listing_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Photos; files live in /var/lib/bagtracker/photos (not in the database)
CREATE TABLE item_photos (
  id INT NOT NULL AUTO_INCREMENT,
  item_id INT NOT NULL,
  filename VARCHAR(100) NOT NULL,
  position SMALLINT NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_photo_file (filename),
  KEY idx_photo_item (item_id, position),
  CONSTRAINT fk_photo_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Where each bag is listed. A bag can be listed on several platforms at once.
CREATE TABLE item_listings (
  id INT NOT NULL AUTO_INCREMENT,
  item_id INT NOT NULL,
  platform ENUM('vinted','vestiaire','ebay','depop','andet') NOT NULL,
  price DECIMAL(10,2) NULL,
  url VARCHAR(500) NULL,
  status ENUM('aktiv','fjernet','solgt') NOT NULL DEFAULT 'aktiv',
  listed_at DATE NOT NULL,
  removed_at DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_listings_item (item_id),
  KEY idx_listings_status (status),
  CONSTRAINT fk_listings_item FOREIGN KEY (item_id) REFERENCES items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- From 003_withdrawals: money the owner takes out for themself (not a business cost)
CREATE TABLE withdrawals (
  id INT NOT NULL AUTO_INCREMENT,
  amount DECIMAL(10,2) NOT NULL,
  taken_at DATE NOT NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Model catalog (web/modeller.php). keywords: one alternative per line, all words on a line must be in the title.
CREATE TABLE `models` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `brand` varchar(100) NOT NULL,
  `name` varchar(100) NOT NULL,
  `keywords` text NOT NULL,
  `exclude_keywords` text DEFAULT NULL,
  `guide_sell_price` decimal(10,2) DEFAULT NULL,
  `min_profit` decimal(10,2) DEFAULT NULL,
  `is_staple` tinyint(1) NOT NULL DEFAULT 0,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_models_brand_name` (`brand`,`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Listings found by the targeted searches (scraper/targeted.py).
CREATE TABLE target_listings (
  model_id INT NOT NULL,                 -- the staple whose search found it
  id VARCHAR(50) NOT NULL,               -- Marketplace item code
  shop SMALLINT NOT NULL,                -- 28 StoreA, 27 StoreB, 25 StoreC
  title VARCHAR(500) NOT NULL,
  price_jpy INT NOT NULL,                -- updated every round
  image TEXT NULL,
  url VARCHAR(500) NOT NULL,
  bids INT NULL,
  time_left VARCHAR(100) NULL,           -- end time of an auction
  first_seen DATETIME NULL,              -- NULL = already there when the search first ran
  last_seen DATETIME NOT NULL,
  missing_since DATETIME NULL,           -- gone from a search that was read to the end
  PRIMARY KEY (model_id, id),
  KEY idx_target_last_seen (last_seen),
  CONSTRAINT fk_target_model FOREIGN KEY (model_id) REFERENCES models(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- The page web/nye.php.
-- How far each tab has been looked through
CREATE TABLE nye_seen (
  tab VARCHAR(20) NOT NULL PRIMARY KEY,
  seen_until DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Your own price limit per brand (DKK, the bag's own price). No row = the most you have paid for that brand.
CREATE TABLE nye_limits (
  brand VARCHAR(100) NOT NULL PRIMARY KEY,
  max_dkk DECIMAL(10,2) NOT NULL          -- 0 = do not show this brand
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- "Ikke interesseret". k = auction code, or title + price (dup_key) for fixed prices, so a repeated
-- listing with a new code stays hidden too.
CREATE TABLE nye_hidden (
  k VARCHAR(50) NOT NULL PRIMARY KEY,
  hidden_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;
