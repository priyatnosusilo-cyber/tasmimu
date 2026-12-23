<?php
declare(strict_types=1);
// Periksa hasil impor. Jalankan setelah tools/import_quran.php.
require_once __DIR__ . '/../inc/db.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}
function out(string $s): void { echo $s . "\n"; }

$n_surah = (int)(ambil1('SELECT COUNT(*) n FROM surah')['n'] ?? 0);
$n_ayat  = (int)(ambil1('SELECT COUNT(*) n FROM ayat')['n'] ?? 0);
$n_kata  = (int)(ambil1('SELECT COUNT(*) n FROM kata')['n'] ?? 0);

out('Surah : ' . $n_surah . ($n_surah === 114 ? '  OK' : '  SEHARUSNYA 114'));
out('Ayat  : ' . $n_ayat . ($n_ayat === 6236 ? '  OK' : '  SEHARUSNYA 6236'));
out('Kata  : ' . $n_kata);
out('');

// Jumlah ayat di tabel surah harus sama dengan hitungan nyata di tabel ayat.
$beda = ambil(
    'SELECT s.id, s.nama_latin, s.jumlah_ayat, COUNT(a.id) AS nyata
       FROM surah s LEFT JOIN ayat a ON a.surah_id = s.id
      GROUP BY s.id, s.nama_latin, s.jumlah_ayat
     HAVING s.jumlah_ayat <> COUNT(a.id)'
);
out($beda ? 'TIDAK COCOK pada ' . count($beda) . ' surah:' : 'Jumlah ayat tiap surah cocok.');
foreach ($beda as $b) {
    out('  ' . $b['id'] . ' ' . $b['nama_latin'] . ': tercatat ' . $b['jumlah_ayat'] . ', nyata ' . $b['nyata']);
}
out('');

// Ayat tanpa kata, atau jumlah_kata yang tidak sama dengan isi tabel kata.
$kosong = ambil(
    'SELECT a.surah_id, a.nomor FROM ayat a
      LEFT JOIN kata k ON k.ayat_id = a.id
      WHERE k.id IS NULL LIMIT 20'
);
out($kosong ? 'Ada ayat tanpa kata, contoh:' : 'Semua ayat punya kata.');
foreach ($kosong as $k) {
    out('  ' . $k['surah_id'] . ':' . $k['nomor']);
}
out('');

$juz = ambil('SELECT juz, COUNT(*) AS n FROM ayat WHERE juz IS NOT NULL GROUP BY juz ORDER BY juz');
if (!$juz) {
    out('Kolom juz kosong. Normal kalau quran-data.xml belum diunduh.');
} else {
    out('Jumlah ayat per juz, cocokkan dengan mushaf:');
    foreach ($juz as $j) {
        out('  juz ' . str_pad((string)$j['juz'], 2, ' ', STR_PAD_LEFT) . ' : ' . $j['n'] . ' ayat');
    }
}
out('');

$c = ambil1('SELECT teks_uthmani, teks_polos FROM ayat WHERE surah_id = 112 AND nomor = 1');
if ($c) {
    out('Contoh Al-Ikhlas ayat 1');
    out('  uthmani : ' . $c['teks_uthmani']);
    out('  polos   : ' . $c['teks_polos']);
}
