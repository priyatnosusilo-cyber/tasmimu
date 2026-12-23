<?php
declare(strict_types=1);

/**
 * Pelari migrasi untuk server. HANYA dari baris perintah.
 *
 *   php tools/migrasi.php          lihat mana yang belum dijalankan
 *   php tools/migrasi.php --jalan  jalankan yang belum
 *
 * Berbeda dari tools/jalankan_sql.php yang dipakai di localhost lewat
 * peramban, berkas ini menolak dijalankan lewat web sama sekali, jadi aman
 * ikut naik ke server. Yang sudah dijalankan dicatat di tabel `migrasi`,
 * jadi menjalankannya dua kali tidak mengerjakan apa pun lagi.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Berkas ini hanya untuk baris perintah.\n");
}

require_once __DIR__ . '/../inc/sql.php';

$akar = dirname(__DIR__);
$db   = db();

$db->exec(
    'CREATE TABLE IF NOT EXISTS migrasi (
       berkas   VARCHAR(80) NOT NULL PRIMARY KEY,
       dijalankan DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
     ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
);

$sudah = [];
foreach (ambil('SELECT berkas FROM migrasi') as $b) {
    $sudah[(string)$b['berkas']] = true;
}

$semua = glob($akar . '/db/*.sql') ?: [];
sort($semua, SORT_STRING);

// schema.sql didahulukan, sisanya urut nama.
usort($semua, function ($a, $b) {
    $pa = basename($a) === 'schema.sql' ? 0 : 1;
    $pb = basename($b) === 'schema.sql' ? 0 : 1;
    return $pa === $pb ? strcmp($a, $b) : $pa <=> $pb;
});

$belum = array_values(array_filter($semua, fn($f) => !isset($sudah[basename($f)])));

echo "Sudah dijalankan : " . count($sudah) . "\n";
echo "Belum dijalankan : " . count($belum) . "\n";
foreach ($belum as $f) {
    echo "  - " . basename($f) . "\n";
}

// Untuk basis data yang sudah terlanjur dimigrasi dengan cara lain (seperti
// XAMPP lokal yang memakai tools/jalankan_sql.php): tandai semuanya selesai
// tanpa menjalankan apa pun. Tanpa ini, menjalankan --jalan di sana akan
// menggandakan baris INSERT di migrasi-05 dan 06.
if (in_array('--tandai', $argv, true)) {
    foreach ($belum as $f) {
        jalan('INSERT IGNORE INTO migrasi (berkas) VALUES (?)', [basename($f)]);
        echo "  ditandai selesai: " . basename($f) . "\n";
    }
    echo "\nSemua ditandai selesai tanpa dijalankan.\n";
    exit(0);
}

if (!in_array('--jalan', $argv, true)) {
    echo "\nTambahkan --jalan untuk menjalankannya, atau --tandai untuk\n";
    echo "menandainya selesai tanpa menjalankan (basis data yang sudah terlanjur).\n";
    exit(0);
}
if (!$belum) {
    echo "\nTidak ada yang perlu dijalankan.\n";
    exit(0);
}

$tulis = function (string $baris) { echo '   ' . $baris . "\n"; };
$adaGagal = false;

foreach ($belum as $f) {
    $nama = basename($f);
    echo "\n== $nama\n";
    [$ok, $lewat, $gagal] = jalankan_berkas_sql($f, $tulis);
    echo "   berhasil $ok, dilewati $lewat, gagal $gagal\n";

    if ($gagal > 0) {
        // Berhenti di sini. Berkas yang gagal TIDAK dicatat sebagai selesai,
        // supaya tidak ada migrasi setengah jadi yang dianggap beres.
        $adaGagal = true;
        echo "\nBerhenti di $nama karena ada yang gagal. Perbaiki dulu, lalu jalankan lagi.\n";
        break;
    }
    jalan('INSERT INTO migrasi (berkas) VALUES (?)', [$nama]);
}

if (!$adaGagal) {
    echo "\nSelesai. Semua migrasi sudah dijalankan.\n";
}
exit($adaGagal ? 1 : 0);
