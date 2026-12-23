<?php
declare(strict_types=1);
require_once __DIR__ . '/../inc/rumah.php';
require_once __DIR__ . '/../inc/adab.php';

/**
 * Menyimpan satu rekaman adab. Hanya dari area orang tua, dan hanya kalau
 * PIN sedang terbuka. Satu jenis satu rekaman: merekam ulang menimpa yang
 * lama, berkas lamanya dihapus sekalian supaya folder tidak menumpuk.
 */

header('Content-Type: application/json; charset=utf-8');

$rumah = rumah_kini();
if (!$rumah || !pin_terbuka()) {
    http_response_code(403);
    exit(json_encode(['ok' => false, 'sebab' => 'perlu PIN orang tua']));
}
periksa_csrf($_POST['csrf'] ?? null);

$jenis = jenis_adab_sah((string)($_POST['jenis'] ?? ''));
if ($jenis === null) {
    http_response_code(400);
    exit(json_encode(['ok' => false, 'sebab' => 'jenis tidak dikenal']));
}

if (!isset($_FILES['suara']) || $_FILES['suara']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    exit(json_encode(['ok' => false, 'sebab' => 'berkas tidak terkirim']));
}

$ukuran = (int)$_FILES['suara']['size'];
if ($ukuran < 400 || $ukuran > 1024 * 1024) {
    http_response_code(400);
    exit(json_encode(['ok' => false, 'sebab' => 'ukuran tidak wajar']));
}

$detik = max(0, min(15, (int)($_POST['detik'] ?? 0)));
$mime  = (string)($_POST['mime'] ?? 'audio/webm');
if (!preg_match('~^audio/[a-z0-9.+-]{1,40}$~i', $mime)) {
    $mime = 'audio/webm';
}

$dir = folder_suara();
if (!is_dir($dir) || !is_writable($dir)) {
    http_response_code(500);
    exit(json_encode(['ok' => false, 'sebab' => 'folder suara tidak bisa ditulis']));
}

$nama   = $jenis . '-' . bin2hex(random_bytes(10)) . '.webm';
$tujuan = $dir . '/' . $nama;
if (!move_uploaded_file($_FILES['suara']['tmp_name'], $tujuan)) {
    http_response_code(500);
    exit(json_encode(['ok' => false, 'sebab' => 'gagal menyimpan']));
}
@chmod($tujuan, 0640);

$rid  = (int)$rumah['id'];
$lama = ambil1('SELECT berkas FROM suara WHERE rumah_id = ? AND jenis = ?', [$rid, $jenis]);

jalan(
    'INSERT INTO suara (rumah_id, jenis, berkas, mime, ukuran, detik)
     VALUES (?,?,?,?,?,?)
     ON DUPLICATE KEY UPDATE berkas = VALUES(berkas), mime = VALUES(mime),
                             ukuran = VALUES(ukuran), detik = VALUES(detik),
                             dibuat = NOW()',
    [$rid, $jenis, $nama, $mime, $ukuran, $detik]
);

if ($lama && (string)$lama['berkas'] !== $nama) {
    $usang = $dir . '/' . basename((string)$lama['berkas']);
    if (is_file($usang)) {
        @unlink($usang);
    }
}

$baru = ambil1('SELECT id FROM suara WHERE rumah_id = ? AND jenis = ?', [$rid, $jenis]);
echo json_encode([
    'ok'     => true,
    'jenis'  => $jenis,
    'ukuran' => $ukuran,
    'alamat' => '../api/adab.php?jenis=' . rawurlencode($jenis) . '&v=' . (int)($baru['id'] ?? 0),
]);
