-- TasmiMu migrasi 08
-- Lapisan tetangga: beberapa keluarga di satu server, dengan kuota.
--
-- Rumah pertama (id terkecil) menjadi pengelola. Pengelola yang membuatkan
-- keluarga tetangga, dan sistem yang membuatkan PIN-nya: delapan angka acak
-- yang dijamin tidak sama dengan PIN keluarga lain. Karena tidak mungkin ada
-- dua keluarga dengan PIN sama, tetangga cukup mengetik PIN saja untuk masuk.
--
-- Keluarga selain pengelola wajib mengisi persetujuan sebelum bisa menambah
-- profil anak. Rumah pengelola tidak, karena itu urusan rumah tangganya
-- sendiri.
--
-- Jalankan: php tools/migrasi.php --jalan

SET NAMES utf8mb4;

ALTER TABLE rumah ADD COLUMN admin TINYINT(1) NOT NULL DEFAULT 0 AFTER nama;

-- Aman diulang: selalu menandai rumah yang paling awal dibuat.
UPDATE rumah SET admin = 1 ORDER BY id LIMIT 1;

CREATE TABLE IF NOT EXISTS persetujuan (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rumah_id     INT UNSIGNED NOT NULL,
  nama_ortu    VARCHAR(120) NOT NULL,
  hubungan     VARCHAR(20)  NOT NULL,          -- ayah, ibu, wali
  setuju_suara TINYINT(1)   NOT NULL DEFAULT 0,
  versi        VARCHAR(20)  NOT NULL,          -- versi teks pemberitahuan yang disetujui
  dibuat       DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_setuju_rumah (rumah_id),
  CONSTRAINT fk_setuju_rumah FOREIGN KEY (rumah_id) REFERENCES rumah(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS setelan (
  kunci VARCHAR(40)  NOT NULL PRIMARY KEY,
  nilai VARCHAR(255) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO setelan (kunci, nilai) VALUES
  ('kuota_rumah', '10'),
  ('pengelola_nama', ''),
  ('pengelola_kontak', '');
