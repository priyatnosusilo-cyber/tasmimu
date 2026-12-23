<?php
declare(strict_types=1);
require_once __DIR__ . '/../inc/rumah.php';
require_once __DIR__ . '/../inc/adab.php';

/**
 * Mengeluarkan satu rekaman adab. Berkasnya ada di luar web root, jadi
 * satu-satunya jalan keluar adalah lewat sini, dan hanya untuk perangkat
 * yang dikenali sebagai bagian dari rumah pemilik rekaman.
 */

$rumah = rumah_kini();
if (!$rumah) {
    http_response_code(403);
    exit('Perangkat tidak dikenali.');
}
if (!adab_nyala($rumah)) {
    http_response_code(404);
    exit('Suara adab dimatikan.');
}

$jenis = jenis_adab_sah((string)($_GET['jenis'] ?? ''));
if ($jenis === null) {
    http_response_code(404);
    exit('Jenis tidak dikenal.');
}

$s = ambil1('SELECT * FROM suara WHERE rumah_id = ? AND jenis = ?',
            [(int)$rumah['id'], $jenis]);
if (!$s) {
    http_response_code(404);
    exit('Belum ada rekaman.');
}

$berkas = folder_suara() . '/' . basename((string)$s['berkas']);
if (!is_file($berkas)) {
    http_response_code(404);
    exit('Berkas hilang.');
}

$mime = (string)$s['mime'];
if (!preg_match('~^audio/[a-z0-9.+-]{1,40}$~i', $mime)) {
    $mime = 'audio/webm';
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string)filesize($berkas));
header('Content-Disposition: inline; filename="' . $jenis . '.webm"');
header('X-Content-Type-Options: nosniff');
// Alamatnya memuat nomor rekaman, jadi aman disimpan peramban: begitu
// orang tua merekam ulang, nomornya berganti dan alamatnya ikut berganti.
header('Cache-Control: private, max-age=604800');
readfile($berkas);
