-- TasmiMu migrasi 04 - avatar tanpa wajah
-- Kolom avatar sekarang menyimpan bentuk ('putra' atau 'putri'), bukan emoji,
-- dan warna kulit disimpan terpisah sebagai angka 1 sampai 5.

USE tasmimu;

ALTER TABLE profil
  ADD COLUMN kulit TINYINT UNSIGNED NOT NULL DEFAULT 3 AFTER avatar;

UPDATE profil SET avatar = 'putra' WHERE avatar NOT IN ('putra','putri');
