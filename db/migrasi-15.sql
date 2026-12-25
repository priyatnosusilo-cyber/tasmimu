-- Target hafalan per juz (bisa beberapa juz sekaligus) dan jumlah murajaah
-- per hari per target. Rentang disimpan juga sebagai id ayat global
-- (ayat.id berurutan sesuai mushaf), supaya target satu surah dan target
-- beberapa juz dihitung dengan cara yang sama.

ALTER TABLE target
  ADD COLUMN jenis ENUM('surah','juz') NOT NULL DEFAULT 'surah' AFTER profil_id,
  MODIFY surah_id SMALLINT UNSIGNED NULL,
  MODIFY ayat_awal SMALLINT UNSIGNED NULL,
  MODIFY ayat_akhir SMALLINT UNSIGNED NULL,
  ADD COLUMN juz_awal TINYINT UNSIGNED NULL AFTER ayat_akhir,
  ADD COLUMN juz_akhir TINYINT UNSIGNED NULL AFTER juz_awal,
  ADD COLUMN ayat_id_awal SMALLINT UNSIGNED NULL AFTER juz_akhir,
  ADD COLUMN ayat_id_akhir SMALLINT UNSIGNED NULL AFTER ayat_id_awal,
  ADD COLUMN kali_sehari TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER ayat_id_akhir,
  ADD COLUMN potongan TINYINT UNSIGNED NOT NULL DEFAULT 5 AFTER kali_sehari;

UPDATE target t
   SET ayat_id_awal  = (SELECT a.id FROM ayat a WHERE a.surah_id = t.surah_id AND a.nomor = t.ayat_awal),
       ayat_id_akhir = (SELECT a.id FROM ayat a WHERE a.surah_id = t.surah_id AND a.nomor = t.ayat_akhir)
 WHERE t.ayat_id_awal IS NULL;

ALTER TABLE sesi
  ADD COLUMN target_id INT UNSIGNED NULL AFTER asal,
  ADD KEY idx_sesi_target (target_id, status);
