-- 002_listings: listing text, photos and platform listings per bag (multi-poster).
-- Not run until approved. Run with:
--   ssh serverpi "sudo mariadb mp_dashboard" < db/migrations/002_listings.sql
SET NAMES utf8mb4;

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
