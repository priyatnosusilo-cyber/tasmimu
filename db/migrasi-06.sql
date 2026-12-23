-- TasmiMu migrasi 06
-- Melengkapi hadits Bukhari dan Muslim: lafal Arab dan nomornya.
--
-- Lafal dan nomor di bawah dicocokkan lebih dulu ke sunnah.com, dorar.net,
-- dan hadeethenc.com, bukan ditulis dari ingatan. Yang dipakai adalah matan
-- sabda Nabi saja, tanpa sanadnya, supaya cukup pendek untuk satu kartu.
--
-- Semuanya tetap diperiksa = 0. Yang berhak menyetujui tetap Anda, bukan
-- saya. Buka ortu_motivasi.php, baca catatannya, lalu tekan Sudah diperiksa.
--
-- Jalankan lewat: tools/jalankan_sql.php?berkas=migrasi-06.sql

SET NAMES utf8mb4;

-- ------------------------------------------------- 1. HR Bukhari no. 5027
UPDATE motivasi SET
  arab    = 'خَيْرُكُمْ مَنْ تَعَلَّمَ الْقُرْآنَ وَعَلَّمَهُ',
  sumber  = 'HR Bukhari no. 5027, dari Utsman bin Affan',
  catatan = 'Lafal dan nomor sudah dicocokkan. Kitab Fadhail Al-Qur''an, bab khairukum man ta''allamal qur''ana wa ''allamah. Tinggal Anda setujui.'
WHERE rumah_id IS NULL AND kategori = 'anak' AND arti LIKE 'Sebaik-baik kalian%';

-- --------------------------- 2. HR Muslim no. 798, juga Bukhari no. 4937
UPDATE motivasi SET
  arab    = 'الْمَاهِرُ بِالْقُرْآنِ مَعَ السَّفَرَةِ الْكِرَامِ الْبَرَرَةِ، وَالَّذِي يَقْرَأُ الْقُرْآنَ وَيَتَتَعْتَعُ فِيهِ، وَهُوَ عَلَيْهِ شَاقٌّ، لَهُ أَجْرَانِ',
  sumber  = 'HR Muslim no. 798, dari Aisyah; juga Bukhari no. 4937',
  catatan = 'Lafal yang dipakai lafal Muslim. Bukhari no. 4937 meriwayatkan dengan lafal yang agak berbeda. Tinggal Anda setujui.'
WHERE rumah_id IS NULL AND kategori = 'anak' AND arti LIKE 'Orang yang mahir%';

-- ------------------------------------------------- 3. HR Muslim no. 804
UPDATE motivasi SET
  arab    = 'اقْرَؤُوا الْقُرْآنَ؛ فَإِنَّهُ يَأْتِي يَوْمَ الْقِيَامَةِ شَفِيعًا لِأَصْحَابِهِ',
  sumber  = 'HR Muslim no. 804, dari Abu Umamah al-Bahili',
  catatan = 'Ini potongan awal. Hadits aslinya berlanjut tentang Al-Baqarah dan Ali Imran. Tinggal Anda setujui.'
WHERE rumah_id IS NULL AND kategori = 'anak' AND arti LIKE 'Bacalah Al-Qur%syafaat%';

-- ------------------------- 4. HR Bukhari no. 5020 dan Muslim no. 797
UPDATE motivasi SET
  arab    = 'مَثَلُ الْمُؤْمِنِ الَّذِي يَقْرَأُ الْقُرْآنَ كَمَثَلِ الْأُتْرُجَّةِ، طَعْمُهَا طَيِّبٌ وَرِيحُهَا طَيِّبٌ',
  sumber  = 'HR Bukhari no. 5020 dan Muslim no. 797, dari Abu Musa al-Asy''ari',
  catatan = 'PERIKSA LAFALNYA. Ini potongan pertama saja; lanjutannya membandingkan orang yang tidak membaca dan orang fajir, kurang pas untuk anak. Urutan "tha''muha" dan "rihuha" berbeda antarriwayat, jadi cocokkan ke Sahih cetak Anda.'
WHERE rumah_id IS NULL AND kategori = 'anak' AND arti LIKE 'Perumpamaan orang beriman%';

-- ------------------- 5. HR Bukhari no. 5033 dan Muslim no. 791
UPDATE motivasi SET
  arab    = 'تَعَاهَدُوا الْقُرْآنَ، فَوَالَّذِي نَفْسِي بِيَدِهِ لَهُوَ أَشَدُّ تَفَصِّيًا مِنَ الْإِبِلِ فِي عُقُلِهَا',
  sumber  = 'HR Bukhari no. 5033 dan Muslim no. 791, dari Abu Musa al-Asy''ari',
  catatan = 'Lafal dan nomor sudah dicocokkan. Pas untuk layar selesai: murajaah itu menjaga ikatan. Tinggal Anda setujui.'
WHERE rumah_id IS NULL AND kategori = 'selesai' AND arti LIKE 'Jagalah hafalan%';

-- ------------------- 6. baru: HR Bukhari no. 5025 dan Muslim no. 815
INSERT INTO motivasi (rumah_id, kategori, arab, arti, sumber, catatan, diperiksa, aktif, urutan)
SELECT NULL, 'anak',
  'لَا حَسَدَ إِلَّا فِي اثْنَتَيْنِ: رَجُلٌ آتَاهُ اللَّهُ الْقُرْآنَ فَهُوَ يَقُومُ بِهِ آنَاءَ اللَّيْلِ وَآنَاءَ النَّهَارِ، وَرَجُلٌ آتَاهُ اللَّهُ مَالًا فَهُوَ يُنْفِقُهُ آنَاءَ اللَّيْلِ وَآنَاءَ النَّهَارِ',
  'Tidak boleh iri kecuali pada dua orang: orang yang Allah beri Al-Qur''an lalu ia menegakkannya siang dan malam, dan orang yang Allah beri harta lalu ia menafkahkannya siang dan malam.',
  'HR Bukhari no. 5025 dan Muslim no. 815, dari Abdullah bin Umar',
  'Lafal yang dipakai lafal Muslim. Bukhari no. 5025 memakai lafal yang mirip. Tinggal Anda setujui.',
  0, 1, 160
FROM DUAL
WHERE NOT EXISTS (
  SELECT 1 FROM (SELECT id FROM motivasi WHERE sumber LIKE 'HR Bukhari no. 5025%') x
);
