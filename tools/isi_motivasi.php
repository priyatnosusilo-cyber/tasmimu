<?php
declare(strict_types=1);

/**
 * Mengisi kutipan ayat ke tabel motivasi, teks Arabnya diambil langsung dari
 * tabel ayat hasil impor Tanzil.
 *
 * KENAPA ADA BERKAS INI
 *
 * migrasi-05.sql sudah memuat INSERT ... SELECT yang sama. Tapi migrasi
 * biasanya dijalankan sebelum teks Qur'an diimpor: di server urutannya
 * memang begitu, tabel dulu baru isinya. Waktu migrasi-05 jalan, tabel ayat
 * masih kosong, jadi tiga belas INSERT itu menyisipkan nol baris tanpa
 * mengeluarkan galat apa pun. Hasilnya diam-diam tidak ada satu pun kutipan
 * ayat, dan yang tersisa cuma haditsnya.
 *
 * Jadi: jalankan berkas ini SETELAH impor Qur'an selesai. Aman diulang,
 * baris yang sumbernya sudah ada dilewati.
 *
 *   php tools/isi_motivasi.php
 */

if (PHP_SAPI !== 'cli' && !in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)) {
    http_response_code(403);
    exit('Hanya dari baris perintah atau dari komputer ini.');
}
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}

require_once __DIR__ . '/../inc/db.php';

// kategori, surah, ayat, urutan, sumber, arti (makna ringkas, bukan terjemahan resmi)
$ayat = [
    ['anak', 54, 17, 10, 'QS Al-Qamar 54:17',
     'Dan sungguh, telah Kami mudahkan Al-Qur\'an untuk peringatan. Maka adakah orang yang mau mengambil pelajaran?'],
    ['anak', 35, 29, 20, 'QS Fathir 35:29',
     'Sesungguhnya orang-orang yang selalu membaca Kitab Allah, menegakkan salat, dan menafkahkan sebagian rezeki yang Kami berikan kepada mereka, secara diam-diam maupun terang-terangan, mereka mengharapkan perniagaan yang tidak akan merugi.'],
    ['anak', 17, 9, 30, 'QS Al-Isra 17:9',
     'Sungguh, Al-Qur\'an ini menunjukkan ke jalan yang paling lurus, dan memberi kabar gembira kepada orang beriman yang mengerjakan kebajikan bahwa bagi mereka ada pahala yang besar.'],
    ['anak', 2, 121, 40, 'QS Al-Baqarah 2:121',
     'Orang-orang yang telah Kami beri Kitab, lalu mereka membacanya dengan bacaan yang sebenar-benarnya, merekalah yang beriman kepadanya.'],
    ['anak', 20, 114, 50, 'QS Taha 20:114',
     'Maka Mahatinggi Allah, Raja yang sebenar-benarnya. Dan janganlah engkau tergesa-gesa membaca Al-Qur\'an sebelum selesai diwahyukan kepadamu, dan katakanlah, "Ya Tuhanku, tambahkanlah ilmu kepadaku."'],
    ['anak', 15, 9, 60, 'QS Al-Hijr 15:9',
     'Sesungguhnya Kamilah yang menurunkan Az-Zikr, dan sungguh Kami pula yang menjaganya.'],

    ['mulai', 16, 98, 10, 'QS An-Nahl 16:98',
     'Maka apabila engkau hendak membaca Al-Qur\'an, mohonlah perlindungan kepada Allah dari setan yang terkutuk.'],
    ['mulai', 29, 45, 20, 'QS Al-Ankabut 29:45',
     'Bacalah Kitab yang telah diwahyukan kepadamu, dan laksanakanlah salat. Sesungguhnya salat itu mencegah dari perbuatan keji dan mungkar.'],

    ['selesai', 14, 7, 10, 'QS Ibrahim 14:7',
     'Dan ingatlah ketika Tuhanmu memaklumkan, "Sungguh, jika kamu bersyukur, pasti Aku akan menambah nikmat kepadamu."'],
    ['selesai', 38, 29, 20, 'QS Sad 38:29',
     'Kitab yang Kami turunkan kepadamu penuh berkah, agar mereka merenungkan ayat-ayatnya dan agar orang-orang yang berakal mengambil pelajaran.'],

    ['ortu', 25, 74, 10, 'QS Al-Furqan 25:74',
     'Dan orang-orang yang berkata, "Ya Tuhan kami, anugerahkanlah kepada kami pasangan dan keturunan kami sebagai penyejuk mata, dan jadikanlah kami pemimpin bagi orang-orang yang bertakwa."'],
    ['ortu', 20, 132, 20, 'QS Taha 20:132',
     'Dan perintahkanlah keluargamu untuk melaksanakan salat, dan bersabarlah dalam mengerjakannya. Kami tidak meminta rezeki kepadamu, Kamilah yang memberi rezeki kepadamu. Dan akibat yang baik itu bagi orang yang bertakwa.'],

    ['pekan', 54, 32, 10, 'QS Al-Qamar 54:32',
     'Dan sungguh, telah Kami mudahkan Al-Qur\'an untuk peringatan. Maka adakah orang yang mau mengambil pelajaran?'],
];

$jumlah_ayat = (int)(ambil1('SELECT COUNT(*) AS n FROM ayat')['n'] ?? 0);
echo "Ayat di basis data: $jumlah_ayat\n";
if ($jumlah_ayat === 0) {
    echo "\nTabel ayat masih kosong. Impor teks Qur'an dulu:\n";
    echo "  php tools/unduh_metadata.php\n  php tools/import_quran.php\n  php tools/potong_ayat.php\n";
    exit(1);
}
echo str_repeat('-', 62) . "\n";

$tambah = $lewat = $hilang = 0;

foreach ($ayat as [$kategori, $surah, $nomor, $urutan, $sumber, $arti]) {
    if (ambil1('SELECT id FROM motivasi WHERE sumber = ?', [$sumber])) {
        $lewat++;
        printf("LEWAT   %-24s sudah ada\n", $sumber);
        continue;
    }
    $a = ambil1('SELECT teks_uthmani FROM ayat WHERE surah_id = ? AND nomor = ?', [$surah, $nomor]);
    if (!$a) {
        $hilang++;
        printf("HILANG  %-24s ayatnya tidak ketemu di tabel ayat\n", $sumber);
        continue;
    }
    jalan(
        'INSERT INTO motivasi (rumah_id, kategori, arab, arti, sumber, diperiksa, aktif, urutan)
         VALUES (NULL, ?, ?, ?, ?, 1, 1, ?)',
        [$kategori, (string)$a['teks_uthmani'], $arti, $sumber, $urutan]
    );
    $tambah++;
    printf("TAMBAH  %-24s %s\n", $sumber, $kategori);
}

echo str_repeat('-', 62) . "\n";
echo "Ditambah $tambah, dilewati $lewat, tidak ketemu $hilang\n";
echo "Total kutipan sekarang: "
   . (int)ambil1('SELECT COUNT(*) AS n FROM motivasi')['n'] . "\n";
exit($hilang > 0 ? 1 : 0);
