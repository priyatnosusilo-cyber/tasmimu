-- Pindah tingkat di tengah sesi.
--
-- tingkat_awal     : tingkat saat sesi dibuka.
-- tingkat_terendah : tingkat paling mudah yang sempat dipakai di sesi ini.
--                    Inilah yang dipakai untuk naik tingkat dan lencana,
--                    supaya turun ke teks gundul di tengah jalan tidak
--                    terhitung lulus di tingkat yang lebih sulit.
-- Kolom tingkat tetap berarti tingkat terakhir saat sesi ditutup.

ALTER TABLE sesi ADD COLUMN tingkat_awal TINYINT UNSIGNED NULL AFTER tingkat;
ALTER TABLE sesi ADD COLUMN tingkat_terendah TINYINT UNSIGNED NULL AFTER tingkat_awal;
UPDATE sesi SET tingkat_awal = tingkat, tingkat_terendah = tingkat WHERE tingkat_awal IS NULL;
