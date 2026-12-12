-- 008_nye: the page "Nye" (web/nye.php): new listings at prices the owner pays.
-- Three new tables and two new models. No existing row or column is changed.
-- Run with:
--   ssh serverpi "sudo mariadb mp_dashboard" < db/migrations/008_nye.sql
SET NAMES utf8mb4;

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

-- Models you asked for. Not named "(andre)", so they win over the catch-all models.
INSERT INTO models (brand, name, keywords, exclude_keywords) VALUES
('Chanel', 'Tote', 'トート\ntote', 'beaute\nbeauté\nbeauty\nボーテ\n非売品'),
('Louis Vuitton', 'Pochette', 'ポシェット\npochette', NULL);
