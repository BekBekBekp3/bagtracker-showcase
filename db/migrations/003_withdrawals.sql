-- 003_withdrawals: money the owner takes out of the business for themself.
-- Not a cost of the business: "Resultat i alt" shows the business result, and
-- the result after withdrawals separately.
-- Not run until approved. Run with:
--   ssh serverpi "sudo mariadb mp_dashboard" < db/migrations/003_withdrawals.sql
SET NAMES utf8mb4;

CREATE TABLE withdrawals (
  id INT NOT NULL AUTO_INCREMENT,
  amount DECIMAL(10,2) NOT NULL,
  taken_at DATE NOT NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_uca1400_ai_ci;

-- The 950 kr from the Resell sheet (the 600 + 350 lines under "Moms + shipping")
INSERT INTO withdrawals (amount, taken_at, note) VALUES
  (600.00, '2026-11-22', 'Fra arket (Moms + shipping-linje)'),
  (350.00, '2026-11-22', 'Fra arket (Moms + shipping-linje)');
