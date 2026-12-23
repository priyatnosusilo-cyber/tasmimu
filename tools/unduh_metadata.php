<?php
declare(strict_types=1);
/**
 * Mengunduh metadata Al-Qur'an dari Tanzil ke data/quran-data.xml.
 * Buka: http://localhost/tasmimu/tools/unduh_metadata.php
 * Hanya berkas metadata. Dua berkas teksnya tetap diunduh sendiri dari
 * halaman tanzil.net/download karena harus lewat formulir.
 */

@set_time_limit(120);
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}
function out(string $s): void { echo $s . "\n"; @flush(); }

$url  = 'https://tanzil.net/res/text/metadata/quran-data.xml';
$tuju = __DIR__ . '/../data/quran-data.xml';

out('Mengambil ' . $url);

$isi = false;
if (function_exists('curl_init')) {
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_TIMEOUT        => 60,
        CURLOPT_USERAGENT      => 'TasmiMu/1.0',
    ]);
    $isi = curl_exec($ch);
    if ($isi === false) {
        out('curl gagal: ' . curl_error($ch));
    }
    curl_close($ch);
}
if ($isi === false || $isi === '') {
    $ctx = stream_context_create(['http' => ['timeout' => 60, 'user_agent' => 'TasmiMu/1.0']]);
    $isi = @file_get_contents($url, false, $ctx);
}

if ($isi === false || $isi === '') {
    out('GAGAL mengunduh. Kemungkinan allow_url_fopen mati dan ekstensi curl belum aktif.');
    out('Simpan manual saja: buka alamat di atas di peramban, klik kanan, Save as,');
    out('simpan ke C:\\xampp\\htdocs\\tasmimu\\data\\quran-data.xml');
    exit(1);
}

out('Terunduh: ' . number_format(strlen($isi)) . ' bita');

// Periksa dulu sebelum ditulis.
$xml = @simplexml_load_string($isi);
if ($xml === false) {
    out('GAGAL: isinya bukan XML yang sah. Tidak ada yang ditulis.');
    exit(1);
}
$n_sura = count($xml->xpath('//sura') ?: []);
$n_juz  = count($xml->xpath('//juz') ?: []);
out('Berisi ' . $n_sura . ' surah dan ' . $n_juz . ' batas juz.');

if ($n_sura !== 114 || $n_juz !== 30) {
    out('GAGAL: seharusnya 114 surah dan 30 juz. Tidak ada yang ditulis.');
    exit(1);
}

if (!is_dir(dirname($tuju))) {
    @mkdir(dirname($tuju), 0777, true);
}
if (@file_put_contents($tuju, $isi) === false) {
    out('GAGAL menulis ke ' . $tuju . '. Periksa hak tulis folder data.');
    exit(1);
}

out('Tersimpan: ' . realpath($tuju));
out('Selesai. Lanjut ke tools/import_quran.php setelah dua berkas teksnya juga ada.');
