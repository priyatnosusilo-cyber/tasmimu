<?php
declare(strict_types=1);
/**
 * Penghapus berkala. Jalankan harian lewat Task Scheduler, atau buka sesekali:
 *   C:\xampp\php\php.exe tools\bersihkan.php
 *   http://localhost/tasmimu/tools/bersihkan.php
 *
 * Yang dihapus:
 *  1. Rekaman suara yang sudah lewat masa simpan, berkas dan barisnya.
 *  2. Sesi berstatus "berjalan" yang ditinggal lebih dari sehari, supaya
 *     tidak menumpuk dari halaman yang dibuka lalu ditutup.
 */
require_once __DIR__ . '/../inc/db.php';
require_once __DIR__ . '/../inc/suara.php';

if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
}
function out(string $s): void { echo $s . "\n"; }

$dir = folder_bukti();

// 1. Rekaman kedaluwarsa
$lewat = ambil('SELECT id, berkas FROM bukti WHERE kedaluwarsa < CURDATE()');
$hapus_berkas = 0;
$gagal = 0;
foreach ($lewat as $b) {
    $p = $dir . '/' . basename((string)$b['berkas']);
    if (is_file($p)) {
        if (@unlink($p)) {
            $hapus_berkas++;
        } else {
            $gagal++;
            continue;   // jangan hapus barisnya kalau berkasnya masih ada
        }
    }
    jalan('DELETE FROM bukti WHERE id = ?', [(int)$b['id']]);
}
out('Rekaman kedaluwarsa    : ' . count($lewat) . ' baris, ' . $hapus_berkas . ' berkas terhapus'
    . ($gagal ? ', ' . $gagal . ' gagal dihapus' : ''));

// 2. Berkas yatim: ada di folder tapi tidak ada barisnya di basis data
$yatim = 0;
if (is_dir($dir)) {
    $tercatat = [];
    foreach (ambil('SELECT berkas FROM bukti') as $r) {
        $tercatat[$r['berkas']] = true;
    }
    foreach ((glob($dir . '/*.webm') ?: []) as $f) {
        $n = basename($f);
        if (!isset($tercatat[$n]) && @unlink($f)) {
            $yatim++;
        }
    }
}
out('Berkas yatim dihapus   : ' . $yatim);

// 3. Sesi yang ditinggal
$n = jalan("DELETE FROM sesi WHERE status = 'berjalan' AND mulai < DATE_SUB(NOW(), INTERVAL 1 DAY)");
out('Sesi terbengkalai      : ' . $n . ' dihapus');

// 4. Audit lama


$sisa = ambil1('SELECT COUNT(*) AS n, COALESCE(SUM(ukuran),0) AS bita FROM bukti');
out('');
out('Sisa rekaman: ' . (int)$sisa['n'] . ' berkas, '
    . round(((int)$sisa['bita']) / 1048576, 2) . ' MB');
out('Folder      : ' . $dir);
