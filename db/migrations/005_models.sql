-- 005_models: model catalog used by web/modeller.php (and later the deals page).
-- A listing (or one of your own bags) belongs to a model when it mentions the brand
-- (brand aliases in web/models_lib.php) and one of the model's keyword lines.
-- keywords: one alternative per line; every word on a line must appear in the title.
-- When several models match, the longest matching keyword line wins.
-- Not run until approved. Run with:
--   ssh serverpi "sudo mariadb mp_dashboard" < db/migrations/005_models.sql
SET NAMES utf8mb4;

CREATE TABLE models (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  brand VARCHAR(100) NOT NULL,
  name VARCHAR(100) NOT NULL,
  keywords TEXT NOT NULL,
  exclude_keywords TEXT NULL,
  guide_sell_price DECIMAL(10,2) NULL,  -- your expected sale price in DKK, used until you have 3 own sales
  is_staple TINYINT(1) NOT NULL DEFAULT 0,
  notes VARCHAR(255) NULL,
  created_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_models_brand_name (brand, name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- Starting catalog: the brands the scraper searches for and the models you have sold.
-- Generic "Boston"/"Tote"/"Bag" rows catch the rest of a brand; specific rows win over them.
INSERT INTO models (brand, name, keywords) VALUES
('Louis Vuitton', 'Speedy', 'スピーディ\nspeedy'),
('Louis Vuitton', 'Keepall', 'キーポル\nkeepall'),
('Louis Vuitton', 'Noé', 'ノエ\nnoe\nnoé'),
('Louis Vuitton', 'Alma', 'アルマ\nalma'),
('Louis Vuitton', 'Neverfull', 'ネヴァーフル\nネバーフル\nneverfull'),
('Louis Vuitton', 'Pochette Accessoires', 'ポシェット アクセソワール\npochette accessoires'),
('Louis Vuitton', 'Papillon', 'パピヨン\npapillon'),
('Louis Vuitton', 'Musette', 'ミュゼット\nmusette'),
('Louis Vuitton', 'Trouville', 'トゥルーヴィル\ntrouville'),
('Louis Vuitton', 'Deauville', 'ドーヴィル\ndeauville'),
('Louis Vuitton', 'Josephine', 'ジョセフィーヌ\njosephine'),
('Louis Vuitton', 'Vanity', 'ヴァニティ\nバニティ\nvanity'),
('Louis Vuitton', 'Boston (andre)', 'ボストン\nboston'),
('Louis Vuitton', 'Tote (andre)', 'トート\ntote\nカバ\ncabas'),
('Louis Vuitton', 'Skuldertaske (andre)', 'ショルダー\nshoulder'),
('Hermès', 'Fourre Tout', 'フールトゥ\nfourre tout\nfourretout'),
('Hermès', 'Herbag', 'エールバッグ\nherbag'),
('Hermès', 'Tote (andre)', 'トート\ntote'),
('Fendi', 'Zucca', 'ズッカ\nzucca'),
('Fendi', 'Mamma Baguette', 'マンマ\nmamma'),
('Fendi', 'Peekaboo', 'ピーカブー\npeekaboo'),
('Fendi', 'Boston (andre)', 'ボストン\nboston'),
('Fendi', 'Taske (andre)', 'バッグ\nbag\nトート\ntote'),
('Gucci', 'Jackie', 'ジャッキー\njackie'),
('Gucci', 'Abbey', 'アビー\nabbey'),
('Gucci', 'Boston (andre)', 'ボストン\nboston'),
('Gucci', 'Taske (andre)', 'バッグ\nbag\nショルダー\nshoulder'),
('Prada', 'Nylon / Tessuto', 'ナイロン\nnylon\nテスート\ntessuto'),
('Prada', 'Re-Edition', 'リエディション\nre-edition\nre edition'),
('Prada', 'Boston (andre)', 'ボストン\nboston'),
('Prada', 'Taske (andre)', 'バッグ\nbag'),
('Dior', 'Saddle', 'サドル\nsaddle'),
('Dior', 'Trotter', 'トロッター\ntrotter'),
('Dior', 'Boston (andre)', 'ボストン\nboston'),
('Chanel', 'Matelassé', 'マトラッセ\nmatelasse\nmatelassé'),
('Chanel', 'Taske (andre)', 'バッグ\nbag'),
('Balenciaga', 'Classic / City', 'クラシック\nシティ\nclassic\ncity'),
('Balenciaga', 'Everyday', 'エブリデイ\nエブリディ\neveryday'),
('Balenciaga', 'Taske (andre)', 'バッグ\nbag'),
('Bottega Veneta', 'Taske', 'バッグ\nbag\nイントレチャート\nintrecciato'),
('Bally', 'Boston', 'ボストン\nboston'),
('Moncler', 'Dunjakke', 'ダウン\ndown\nジャケット\njacket'),
('Canada Goose', 'Dunjakke', 'ダウン\ndown\nジャケット\njacket\nパーカ\nparka');
