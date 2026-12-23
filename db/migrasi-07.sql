-- TasmiMu migrasi 07
-- Gembok percobaan PIN. Wajib sebelum aplikasi ini bisa diakses dari internet.
--
-- Sebelum ini, sambung.php mencoba PIN yang diketik ke SEMUA rumah di basis
-- data, tanpa batas percobaan, cuma dijeda sleep(1). Di localhost itu tidak
-- apa-apa. Begitu dipasang di domain publik, itu pintu depan: PIN enam angka
-- tanpa kunci bisa ditebak terus-menerus, dan peluangnya makin besar tiap
-- rumah baru ditambahkan.
--
-- Kunci lama di periksa_pin() juga tidak cukup, karena disimpan di sesi: hapus
-- cookie, hitungannya balik nol.
--
-- Jalankan lewat: tools/jalankan_sql.php?berkas=migrasi-07.sql

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS gembok (
  -- sha256 dari aksi dan alamat IP. IP-nya sendiri tidak disimpan: tabel ini
  -- untuk membatasi percobaan, bukan untuk mencatat siapa berkunjung.
  kunci    CHAR(64) NOT NULL PRIMARY KEY,
  n        SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  sampai   DATETIME NULL,
  terakhir DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_gembok_terakhir (terakhir)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
