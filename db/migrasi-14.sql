-- Rentang ayat favorit per profil, tampil sebagai pintasan di beranda anak.
-- Paling banyak 8 per profil, dijaga di api/favorit.php.

CREATE TABLE IF NOT EXISTS favorit (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  profil_id  INT UNSIGNED NOT NULL,
  surah_id   SMALLINT UNSIGNED NOT NULL,
  ayat_awal  SMALLINT UNSIGNED NOT NULL,
  ayat_akhir SMALLINT UNSIGNED NOT NULL,
  dibuat     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_favorit (profil_id, surah_id, ayat_awal, ayat_akhir),
  KEY idx_favorit_profil (profil_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
