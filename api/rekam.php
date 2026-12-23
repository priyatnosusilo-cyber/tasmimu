<?php
declare(strict_types=1);
require_once __DIR__ . '/../inc/rumah.php';
require_once __DIR__ . '/../inc/suara.php';


header('Content-Type: application/json; charset=utf-8');

$u = profil_kini();
if (!$u) {
    http_response_code(403);
    exit(json_encode(['ok' => false]));
}
periksa_csrf($_POST['csrf'] ?? null);

if (!boleh_rekam((int)$u['id'], (int)$u['rumah_id'])) {
    http_response_code(403);
    exit(json_encode(['ok' => false, 'sebab' => 'tidak diizinkan']));
}

$sesi_id = (int)($_POST['sesi'] ?? 0);
$ayat_id = (int)($_POST['ayat'] ?? 0) ?: null;
$detik   = max(0, min(60, (int)($_POST['detik'] ?? 0)));

$s = ambil1('SELECT id FROM sesi WHERE id = ? AND profil_id = ? AND status = ?',
            [$sesi_id, $u['id'], 'berjalan']);
if (!$s) {
    http_response_code(404);
    exit(json_encode(['ok' => false]));
}

// Satu rekaman per sesi, supaya penyimpanan terkendali.
if (ambil1('SELECT id FROM bukti WHERE sesi_id = ?', [$sesi_id])) {
    exit(json_encode(['ok' => true, 'lewat' => true]));
}

if (!isset($_FILES['suara']) || $_FILES['suara']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(400);
    exit(json_encode(['ok' => false, 'sebab' => 'berkas tidak terkirim']));
}

$ukuran = (int)$_FILES['suara']['size'];
if ($ukuran < 500 || $ukuran > 2 * 1024 * 1024) {
    http_response_code(400);
    exit(json_encode(['ok' => false, 'sebab' => 'ukuran tidak wajar']));
}

$dir   = folder_bukti();
$nama  = nama_berkas_bukti();
$tujuan = $dir . '/' . $nama;

if (!is_dir($dir) || !is_writable($dir)) {
    http_response_code(500);
    exit(json_encode(['ok' => false, 'sebab' => 'folder bukti tidak bisa ditulis']));
}
if (!move_uploaded_file($_FILES['suara']['tmp_name'], $tujuan)) {
    http_response_code(500);
    exit(json_encode(['ok' => false, 'sebab' => 'gagal menyimpan']));
}
@chmod($tujuan, 0640);

$hari = max(1, (int)(cfg()['bukti_hari'] ?? 30));
jalan(
    'INSERT INTO bukti (sesi_id, profil_id, ayat_id, berkas, ukuran, detik, kedaluwarsa)
     VALUES (?,?,?,?,?,?, DATE_ADD(CURDATE(), INTERVAL ? DAY))',
    [$sesi_id, (int)$u['id'], $ayat_id, $nama, $ukuran, $detik, $hari]
);


echo json_encode(['ok' => true, 'ukuran' => $ukuran]);
