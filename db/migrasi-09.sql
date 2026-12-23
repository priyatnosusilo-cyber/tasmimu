-- Pendaftaran terbuka dan kuota orang.
--
-- pin_cari: sidik HMAC dari PIN, supaya menyambung perangkat cukup satu
-- pencarian berindeks, bukan password_verify ke setiap rumah. Diisi saat PIN
-- dibuat atau diganti, dan untuk rumah lama diisi sendiri saat PIN-nya
-- pertama kali cocok.
--
-- dari: sidik alamat pendaftar, untuk membatasi berapa keluarga yang boleh
-- didaftarkan dari satu alamat dalam sehari. Alamat aslinya tidak disimpan.

ALTER TABLE rumah ADD COLUMN pin_cari CHAR(64) NULL AFTER pin_hash;
ALTER TABLE rumah ADD UNIQUE KEY uk_rumah_pin_cari (pin_cari);
ALTER TABLE rumah ADD COLUMN dari CHAR(64) NULL AFTER rekam_suara;
ALTER TABLE rumah ADD KEY ix_rumah_dari (dari, dibuat);

INSERT IGNORE INTO setelan (kunci, nilai) VALUES
  ('kuota_orang', '100'),
  ('daftar_terbuka', '1');
