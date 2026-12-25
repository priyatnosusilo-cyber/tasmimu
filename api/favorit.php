<?php
declare(strict_types=1);
/**
 * Simpan atau hapus rentang ayat favorit profil yang sedang masuk.
 * POST aksi=tambah|hapus, surah, awal, akhir, csrf. Paling banyak 8.
 */
require_once __DIR__ . '/../inc/rumah.php';

header('Content-Type: application/json; charset=utf-8');

const FAVORIT_MAKS = 8;

$u = profil_kini();
if (!$u || $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(403);
    exit(json_encode(['ok' => false]));
}
periksa_csrf($_POST['csrf'] ?? null);

$pid   = (int)$u['id'];
$aksi  = (string)($_POST['aksi'] ?? '');
$surah = ambil1('SELECT id, jumlah_ayat FROM surah WHERE id = ?', [(int)($_POST['surah'] ?? 0)]);
$awal  = (int)($_POST['awal'] ?? 0);
$akhir = (int)($_POST['akhir'] ?? 0);

if (!$surah || $awal < 1 || $akhir < $awal || $akhir > (int)$surah['jumlah_ayat']) {
    http_response_code(422);
    exit(json_encode(['ok' => false, 'pesan' => 'Rentang ayat tidak sah.']));
}

if ($aksi === 'tambah') {
    $n = (int)ambil1('SELECT COUNT(*) AS n FROM favorit WHERE profil_id = ?', [$pid])['n'];
    $ada = ambil1('SELECT id FROM favorit WHERE profil_id = ? AND surah_id = ? AND ayat_awal = ? AND ayat_akhir = ?',
                  [$pid, (int)$surah['id'], $awal, $akhir]);
    if (!$ada && $n >= FAVORIT_MAKS) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'pesan' => 'Favorit sudah ' . FAVORIT_MAKS . '. Hapus satu dulu.']));
    }
    if (!$ada) {
        jalan('INSERT INTO favorit (profil_id, surah_id, ayat_awal, ayat_akhir) VALUES (?,?,?,?)',
                 [$pid, (int)$surah['id'], $awal, $akhir]);
    }
} elseif ($aksi === 'hapus') {
    jalan('DELETE FROM favorit WHERE profil_id = ? AND surah_id = ? AND ayat_awal = ? AND ayat_akhir = ?',
             [$pid, (int)$surah['id'], $awal, $akhir]);
} else {
    http_response_code(422);
    exit(json_encode(['ok' => false]));
}

echo json_encode(['ok' => true, 'favorit' => $aksi === 'tambah']);
