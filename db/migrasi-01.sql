-- TasmiMu migrasi 01
-- Dua kolom tambahan yang ketahuan dibutuhkan setelah berkas Tanzil diperiksa:
--  1. surah.basmalah  : basmalah dipisah dari ayat 1 (kecuali Al-Fatihah dan At-Taubah)
--  2. kata.jenis      : menandai token tanda waqaf dan sajdah supaya tidak
--                       ikut dihitung sebagai kata dan tidak pernah ditutup
-- Jalankan lewat phpMyAdmin, tab Import, atau tempel di tab SQL.

USE tasmimu;

ALTER TABLE surah
  ADD COLUMN basmalah VARCHAR(160) NULL AFTER jumlah_ayat;

ALTER TABLE kata
  ADD COLUMN jenis ENUM('kata','waqaf') NOT NULL DEFAULT 'kata' AFTER huruf_awal;
