-- Lima tingkat: awal kata (3) dan tertutup (5) dihapus.
-- Anak dan target yang masih memakainya dipindah ke tingkat terdekat:
-- awal kata ke acak (6), tertutup ke kabur (2). Catatan sesi lama dibiarkan
-- apa adanya dan tetap terbaca lewat TINGKAT_LAMA di inc/tingkat.php.

UPDATE tingkat_anak SET tingkat = 6 WHERE tingkat = 3;
UPDATE tingkat_anak SET tingkat = 2 WHERE tingkat = 5;
UPDATE target SET tingkat_min = 6 WHERE tingkat_min = 3;
UPDATE target SET tingkat_min = 2 WHERE tingkat_min = 5;
