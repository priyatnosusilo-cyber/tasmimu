-- TasmiMu migrasi 05
-- Motivasi keutamaan Al-Qur'an dan suara adab (ta'awudz, basmalah, hamdalah).
--
-- Dua aturan yang dipegang berkas ini:
--
-- 1. Teks Arab ayat TIDAK diketik ulang di sini. Diambil langsung dari tabel
--    ayat hasil impor Tanzil lewat INSERT ... SELECT, jadi mustahil salah ketik.
--    Artinya baris ayat hanya jadi kalau impor Qur'an sudah jalan. Di server
--    urutannya biasanya terbalik: migrasi dulu, baru impor. Kalau begitu,
--    tiga belas INSERT ayat di bawah menyisipkan NOL baris tanpa galat apa
--    pun. Jalankan `php tools/isi_motivasi.php` setelah impor selesai untuk
--    mengisinya. Aman diulang.
-- 2. Hadits masuk sebagai draf dengan diperiksa = 0 dan tanpa teks Arab.
--    Tidak ada nomor hadits yang ditulis dari ingatan. Kutipan baru tampil ke
--    anak setelah orang tua menandainya sudah diperiksa di ortu_motivasi.php.
--
-- Jalankan sekali lewat phpMyAdmin: pilih basis data tasmimu, tab Import.

SET NAMES utf8mb4;

-- ------------------------------------------------------------------ motivasi
CREATE TABLE IF NOT EXISTS motivasi (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rumah_id  INT UNSIGNED NULL,          -- NULL = bawaan, dipakai semua rumah
  kategori  ENUM('anak','mulai','selesai','ortu','pekan') NOT NULL,
  arab      TEXT NULL,
  arti      TEXT NOT NULL,
  sumber    VARCHAR(160) NOT NULL,
  catatan   VARCHAR(255) NULL,          -- catatan pemeriksaan dari orang tua
  diperiksa TINYINT(1) NOT NULL DEFAULT 0,
  aktif     TINYINT(1) NOT NULL DEFAULT 1,
  urutan    SMALLINT NOT NULL DEFAULT 0,
  dibuat    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_mot_pakai (kategori, aktif, diperiksa),
  KEY idx_mot_rumah (rumah_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- --------------------------------------------------------------------- suara
-- Satu rekaman per jenis per rumah. Berkasnya di luar web root, sama seperti
-- bukti suara, dan hanya keluar lewat api/adab.php.
CREATE TABLE IF NOT EXISTS suara (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rumah_id INT UNSIGNED NOT NULL,
  jenis    ENUM('taawudz','basmalah','hamdalah','barakallah','jazakallah') NOT NULL,
  berkas   VARCHAR(80) NOT NULL,
  mime     VARCHAR(60) NOT NULL DEFAULT 'audio/webm',
  ukuran   INT UNSIGNED NOT NULL DEFAULT 0,
  detik    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  dibuat   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_suara (rumah_id, jenis)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Saklar sendiri. Dimatikan berarti tidak ada suara adab sama sekali,
-- walau rekamannya sudah ada.
ALTER TABLE rumah ADD COLUMN suara_adab TINYINT(1) NOT NULL DEFAULT 1 AFTER bunyi;

-- ================================================== ayat, diambil dari tabel
-- Arti di bawah adalah makna ringkas dalam bahasa Indonesia, bukan terjemahan
-- resmi. Tampilannya menulis itu apa adanya. Orang tua boleh menggantinya.

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'anak', a.teks_uthmani,
  'Dan sungguh, telah Kami mudahkan Al-Qur''an untuk peringatan. Maka adakah orang yang mau mengambil pelajaran?',
  'QS Al-Qamar 54:17', 1, 1, 10
FROM ayat a WHERE a.surah_id = 54 AND a.nomor = 17;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'anak', a.teks_uthmani,
  'Sesungguhnya orang-orang yang selalu membaca Kitab Allah, menegakkan salat, dan menafkahkan sebagian rezeki yang Kami berikan kepada mereka, secara diam-diam maupun terang-terangan, mereka mengharapkan perniagaan yang tidak akan merugi.',
  'QS Fathir 35:29', 1, 1, 20
FROM ayat a WHERE a.surah_id = 35 AND a.nomor = 29;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'anak', a.teks_uthmani,
  'Sungguh, Al-Qur''an ini menunjukkan ke jalan yang paling lurus, dan memberi kabar gembira kepada orang beriman yang mengerjakan kebajikan bahwa bagi mereka ada pahala yang besar.',
  'QS Al-Isra 17:9', 1, 1, 30
FROM ayat a WHERE a.surah_id = 17 AND a.nomor = 9;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'anak', a.teks_uthmani,
  'Orang-orang yang telah Kami beri Kitab, lalu mereka membacanya dengan bacaan yang sebenar-benarnya, merekalah yang beriman kepadanya.',
  'QS Al-Baqarah 2:121', 1, 1, 40
FROM ayat a WHERE a.surah_id = 2 AND a.nomor = 121;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'anak', a.teks_uthmani,
  'Maka Mahatinggi Allah, Raja yang sebenar-benarnya. Dan janganlah engkau tergesa-gesa membaca Al-Qur''an sebelum selesai diwahyukan kepadamu, dan katakanlah, "Ya Tuhanku, tambahkanlah ilmu kepadaku."',
  'QS Taha 20:114', 1, 1, 50
FROM ayat a WHERE a.surah_id = 20 AND a.nomor = 114;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'anak', a.teks_uthmani,
  'Sesungguhnya Kamilah yang menurunkan Az-Zikr, dan sungguh Kami pula yang menjaganya.',
  'QS Al-Hijr 15:9', 1, 1, 60
FROM ayat a WHERE a.surah_id = 15 AND a.nomor = 9;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'mulai', a.teks_uthmani,
  'Maka apabila engkau hendak membaca Al-Qur''an, mohonlah perlindungan kepada Allah dari setan yang terkutuk.',
  'QS An-Nahl 16:98', 1, 1, 10
FROM ayat a WHERE a.surah_id = 16 AND a.nomor = 98;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'mulai', a.teks_uthmani,
  'Bacalah Kitab yang telah diwahyukan kepadamu, dan laksanakanlah salat. Sesungguhnya salat itu mencegah dari perbuatan keji dan mungkar.',
  'QS Al-Ankabut 29:45', 1, 1, 20
FROM ayat a WHERE a.surah_id = 29 AND a.nomor = 45;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'selesai', a.teks_uthmani,
  'Dan ingatlah ketika Tuhanmu memaklumkan, "Sungguh, jika kamu bersyukur, pasti Aku akan menambah nikmat kepadamu."',
  'QS Ibrahim 14:7', 1, 1, 10
FROM ayat a WHERE a.surah_id = 14 AND a.nomor = 7;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'selesai', a.teks_uthmani,
  'Kitab yang Kami turunkan kepadamu penuh berkah, agar mereka merenungkan ayat-ayatnya dan agar orang-orang yang berakal mengambil pelajaran.',
  'QS Sad 38:29', 1, 1, 20
FROM ayat a WHERE a.surah_id = 38 AND a.nomor = 29;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'ortu', a.teks_uthmani,
  'Dan orang-orang yang berkata, "Ya Tuhan kami, anugerahkanlah kepada kami pasangan dan keturunan kami sebagai penyejuk mata, dan jadikanlah kami pemimpin bagi orang-orang yang bertakwa."',
  'QS Al-Furqan 25:74', 1, 1, 10
FROM ayat a WHERE a.surah_id = 25 AND a.nomor = 74;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'ortu', a.teks_uthmani,
  'Dan perintahkanlah keluargamu untuk melaksanakan salat, dan bersabarlah dalam mengerjakannya. Kami tidak meminta rezeki kepadamu, Kamilah yang memberi rezeki kepadamu. Dan akibat yang baik itu bagi orang yang bertakwa.',
  'QS Taha 20:132', 1, 1, 20
FROM ayat a WHERE a.surah_id = 20 AND a.nomor = 132;

INSERT INTO motivasi (kategori, arab, arti, sumber, diperiksa, aktif, urutan)
SELECT 'pekan', a.teks_uthmani,
  'Dan sungguh, telah Kami mudahkan Al-Qur''an untuk peringatan. Maka adakah orang yang mau mengambil pelajaran?',
  'QS Al-Qamar 54:32', 1, 1, 10
FROM ayat a WHERE a.surah_id = 54 AND a.nomor = 32;

-- ====================================== hadits, draf, menunggu diperiksa
-- Tanpa teks Arab dan tanpa nomor hadits: dua hal itu tidak boleh ditulis
-- dari ingatan. Tulis sendiri setelah dicek di kitab sumbernya.

INSERT INTO motivasi (kategori, arab, arti, sumber, catatan, diperiksa, aktif, urutan) VALUES
('anak', NULL,
 'Sebaik-baik kalian adalah orang yang belajar Al-Qur''an dan mengajarkannya.',
 'HR Bukhari, kitab Fadhail Al-Qur''an', 'Cek nomor hadits dan lafalnya di kitab sumber.', 0, 1, 110),

('anak', NULL,
 'Orang yang mahir membaca Al-Qur''an bersama para malaikat yang mulia lagi taat. Dan orang yang membaca Al-Qur''an dengan terbata-bata serta berat baginya, ia mendapat dua pahala.',
 'HR Bukhari dan Muslim', 'Cek nomor hadits dan lafalnya di kitab sumber.', 0, 1, 120),

('anak', NULL,
 'Siapa membaca satu huruf dari Kitab Allah, baginya satu kebaikan, dan satu kebaikan dilipatkan sepuluh kali.',
 'HR Tirmidzi', 'Cek nomor hadits dan penilaian derajatnya.', 0, 1, 130),

('anak', NULL,
 'Bacalah Al-Qur''an, karena pada hari kiamat ia datang memberi syafaat kepada orang yang membacanya.',
 'HR Muslim', 'Cek nomor hadits dan lafalnya di kitab sumber.', 0, 1, 140),

('anak', NULL,
 'Perumpamaan orang beriman yang membaca Al-Qur''an seperti buah utrujjah: harum baunya dan manis rasanya.',
 'HR Bukhari dan Muslim', 'Ini potongan dari hadits yang lebih panjang. Cek lafal utuhnya.', 0, 1, 150),

('selesai', NULL,
 'Jagalah hafalan Al-Qur''an. Demi Zat yang jiwaku berada di tangan-Nya, ia lebih cepat lepas daripada unta dari ikatannya.',
 'HR Bukhari dan Muslim', 'Cek nomor hadits dan lafalnya di kitab sumber.', 0, 1, 110),

('ortu', NULL,
 'Siapa membaca Al-Qur''an, mempelajarinya, dan mengamalkannya, kedua orang tuanya dipakaikan mahkota pada hari kiamat.',
 'HR Abu Dawud dan Hakim',
 'Derajat hadits ini diperdebatkan ulama. Putuskan sendiri sebelum dipakai.', 0, 1, 110),

('ortu', NULL,
 'Didiklah anak-anak kalian atas tiga perkara: mencintai nabi kalian, mencintai keluarganya, dan membaca Al-Qur''an.',
 'HR Thabrani',
 'Sanad hadits ini dibicarakan ulama. Putuskan sendiri sebelum dipakai.', 0, 1, 120),

('pekan', NULL,
 'Amal yang paling dicintai Allah adalah yang terus-menerus walaupun sedikit.',
 'HR Bukhari dan Muslim', 'Cek nomor hadits dan lafalnya di kitab sumber.', 0, 1, 110);
