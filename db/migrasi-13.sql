-- Dua mode murajaah.
--
-- sendiri : semua ayat dianggap lancar sampai ditandai ragu atau ulangi
--           lewat nomor ayatnya. Menggantikan tiga tombol per ayat.
-- simak   : penyimak memegang HP, teks tampil penuh, dan penyimak mengetuk
--           kata yang salah. Hasilnya masuk ke simakan dan antrean ulang,
--           tidak mengubah tingkat bantuan.
--
-- Sesi lama memakai tiga tombol per ayat; itu laporan diri, jadi dianggap
-- mode sendiri.

ALTER TABLE sesi ADD COLUMN mode ENUM('sendiri','simak') NOT NULL DEFAULT 'sendiri' AFTER asal;
ALTER TABLE sesi ADD COLUMN penyimak_id INT UNSIGNED NULL AFTER mode;

-- Simakan yang lahir dari sesi disimak menunjuk sesinya; simakan yang dicatat
-- manual di area orang tua tetap tanpa sesi.
ALTER TABLE simakan ADD COLUMN sesi_id INT UNSIGNED NULL AFTER profil_id;
ALTER TABLE simakan ADD KEY idx_simakan_sesi (sesi_id);

-- Kata mana yang salah, bukan hanya ayatnya. Kosong untuk simakan manual.
ALTER TABLE kesalahan_simakan ADD COLUMN kata_id INT UNSIGNED NULL AFTER ayat_id;
