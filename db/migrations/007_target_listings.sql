-- 007_target_listings: listings found by the targeted searches (one search per staple bag).
-- Kept apart from scraper_items, so the ordinary searches and their stop rule are not affected.
-- Only adds one new table; no existing table is changed.
-- Run with:
--   ssh serverpi "sudo mariadb mp_dashboard" < db/migrations/007_target_listings.sql
SET NAMES utf8mb4;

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
