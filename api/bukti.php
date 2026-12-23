<?php
declare(strict_types=1);
/**
 * Memutar satu rekaman. Berkasnya ada di luar akar web, jadi hanya bisa
 * diambil lewat sini, setelah hak akses diperiksa: orang tua serumah,
 * atau anak itu sendiri.
 */
require_once __DIR__ . '/../inc/rumah.php';
require_once __DIR__ . '/../inc/suara.php';


$u = profil_kini();
if (!$u) {
    http_response_code(403);
    exit('Tidak punya akses.');
}

$id = (int)($_GET['id'] ?? 0);
$b  = ambil1(
    'SELECT b.*, p.rumah_id FROM bukti b JOIN profil p ON p.id = b.profil_id WHERE b.id = ?',
    [$id]
);
if (!$b) {
    http_response_code(404);
    exit('Tidak ditemukan.');
}

// Serumah boleh mendengar: orang tua, dan anak itu sendiri.
$boleh = (int)$u['rumah_id'] === (int)$b['rumah_id']
      && ($u['jenis'] === 'ortu' || (int)$u['id'] === (int)$b['profil_id']);
if (!$boleh) {
    http_response_code(403);
    exit('Tidak punya akses.');
}

$path = folder_bukti() . '/' . basename((string)$b['berkas']);
if (!is_file($path)) {
    http_response_code(410);
    exit('Rekaman sudah dihapus sesuai masa simpan.');
}



header('Content-Type: audio/webm');
header('Content-Length: ' . filesize($path));
header('Content-Disposition: inline; filename="rekaman.webm"');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($path);
