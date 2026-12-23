<?php
declare(strict_types=1);
/**
 * Mengimpor terjemahan Al-Qur'an bahasa Indonesia ke tabel terjemah.
 *
 * Pemakaian:
 *   php tools/import_terjemah.php [berkas] [--kredit="..."]
 *
 * Berkas bawaan: data/terjemah-id.txt. Format yang dikenali:
 *   1. Tanzil, "Text" dengan nomor ayat: tiap baris  surah|ayat|teks
 *      Baris yang diawali # (keterangan hak cipta) dilewati.
 *   2. CSV dari QuranEnc, dengan baris judul yang memuat kolom sura, aya,
 *      dan translation.
 *   3. JSON dari API QuranEnc: {"result":[{"sura":..,"aya":..,"translation":..}]}
 *
 * Teks disimpan persis seperti di berkas, tanpa diubah, sesuai syarat
 * penerbit. Harus lengkap 6236 ayat; kalau kurang, impor dibatalkan dan
 * tabel tidak disentuh.
 *
 * Kredit wajib tampil. Kalau --kredit tidak diberikan, dipakai kredit bawaan
 * sesuai format berkas. Untuk QuranEnc, sertakan nomor versinya di --kredit.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../inc/db.php';

$berkas = __DIR__ . '/../data/terjemah-id.txt';
$kredit = null;
$sebagian = false;
foreach (array_slice($argv, 1) as $a) {
    if (str_starts_with($a, '--kredit=')) {
        $kredit = trim(substr($a, 9), " \"'");
    } elseif ($a === '--boleh-sebagian') {
        $sebagian = true;      // hanya untuk uji
    } elseif ($a !== '' && $a[0] !== '-') {
        $berkas = $a;
    }
}
if (!is_file($berkas)) {
    fwrite(STDERR, "Berkas tidak ada: $berkas\nUnduh dulu, lihat data/BACA-DULU.txt.\n");
    exit(1);
}

$isi = file_get_contents($berkas);
$isi = preg_replace('/^\xEF\xBB\xBF/', '', (string)$isi);
$baris = [];
$format = '';

$json = json_decode($isi, true);
if (is_array($json) && isset($json['result']) && is_array($json['result'])) {
    $format = 'quranenc-json';
    foreach ($json['result'] as $r) {
        $baris[] = [(int)($r['sura'] ?? 0), (int)($r['aya'] ?? 0), (string)($r['translation'] ?? '')];
    }
} else {
    $lines = preg_split('/\r\n|\r|\n/', $isi);
    $pertama = strtolower((string)($lines[0] ?? ''));
    if (str_contains($pertama, 'sura') && str_contains($pertama, 'aya') && str_contains($pertama, 'translation')) {
        $format = 'quranenc-csv';
        $f = fopen($berkas, 'r');
        $judul = array_map(fn($x) => strtolower(trim((string)$x, "\xEF\xBB\xBF \"")), fgetcsv($f, 0, ',', '"', '\\') ?: []);
        $is = array_search('sura', $judul, true);
        $ia = array_search('aya', $judul, true);
        $it = array_search('translation', $judul, true);
        while (($r = fgetcsv($f, 0, ',', '"', '\\')) !== false) {
            if ($r === [null]) { continue; }
            $baris[] = [(int)($r[$is] ?? 0), (int)($r[$ia] ?? 0), (string)($r[$it] ?? '')];
        }
        fclose($f);
    } else {
        $format = 'tanzil';
        foreach ($lines as $l) {
            if ($l === '' || $l[0] === '#') { continue; }
            $p = explode('|', $l, 3);
            if (count($p) !== 3) {
                fwrite(STDERR, "Baris tidak dikenali: " . mb_substr($l, 0, 60) . "\n"
                    . "Pastikan memilih format teks dengan nomor ayat (surah|ayat|teks).\n");
                exit(1);
            }
            $baris[] = [(int)$p[0], (int)$p[1], $p[2]];
        }
    }
}

$bawaan = [
    'tanzil'        => 'Arti: terjemahan Kemenag (Kementerian Agama RI), sumber tanzil.net',
    'quranenc-csv'  => 'Arti: terjemahan Kemenag (Kementerian Agama RI), sumber QuranEnc.com',
    'quranenc-json' => 'Arti: terjemahan Kemenag (Kementerian Agama RI), sumber QuranEnc.com',
];
$kredit = $kredit ?: $bawaan[$format];

// Petakan surah dan nomor ayat ke id ayat.
$peta = [];
foreach (ambil('SELECT id, surah_id, nomor FROM ayat') as $a) {
    $peta[(int)$a['surah_id'] . ':' . (int)$a['nomor']] = (int)$a['id'];
}
if (count($peta) !== 6236) {
    fwrite(STDERR, "Teks Al-Qur'an belum lengkap di basis data (" . count($peta) . " ayat). Impor teks Arab dulu.\n");
    exit(1);
}

$siap = [];
$hilang = 0;
foreach ($baris as [$s, $a, $t]) {
    $kunci = $s . ':' . $a;
    $t = trim($t);
    if (!isset($peta[$kunci]) || $t === '') { $hilang++; continue; }
    $siap[$peta[$kunci]] = $t;
}
echo "Format: $format\nAyat terbaca: " . count($siap) . " dari 6236\n";
if ($hilang) { echo "Baris dilewati: $hilang\n"; }
if (count($siap) !== 6236 && !$sebagian) {
    fwrite(STDERR, "Tidak lengkap, impor dibatalkan. Tabel terjemah tidak diubah.\n");
    exit(1);
}

db()->beginTransaction();
try {
    jalan('DELETE FROM terjemah');
    $st = db()->prepare('INSERT INTO terjemah (ayat_id, teks) VALUES (?, ?)');
    foreach ($siap as $id => $t) {
        $st->execute([$id, $t]);
    }
    jalan('INSERT INTO setelan (kunci, nilai) VALUES (?, ?) ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)',
          ['terjemah_kredit', mb_substr($kredit, 0, 255)]);
    db()->commit();
} catch (Throwable $e) {
    db()->rollBack();
    fwrite(STDERR, 'Gagal: ' . $e->getMessage() . "\n");
    exit(1);
}
echo "Selesai. Kredit: $kredit\n";
