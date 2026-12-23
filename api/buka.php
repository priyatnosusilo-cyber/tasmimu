<?php
declare(strict_types=1);
/**
 * Membuka satu kata yang tertutup, dan mencatatnya sebagai bantuan.
 *
 * Pada tingkat 3 sampai 6, teks kata yang tertutup tidak pernah dikirim ke
 * halaman. Halaman hanya memegang id kata. Teks aslinya baru diberikan di sini,
 * setelah diperiksa bahwa kata itu memang bagian dari rentang ayat sesi ini.
 */
require_once __DIR__ . '/../inc/rumah.php';

header('Content-Type: application/json; charset=utf-8');

$u = profil_kini();
if (!$u) {
    http_response_code(403);
    exit(json_encode(['ok' => false]));
}
periksa_csrf($_POST['csrf'] ?? null);

$sesi_id = (int)($_POST['sesi'] ?? 0);
$kata_id = (int)($_POST['kata'] ?? 0);

$s = ambil1('SELECT * FROM sesi WHERE id = ? AND profil_id = ? AND status = ?',
            [$sesi_id, $u['id'], 'berjalan']);
if (!$s) {
    http_response_code(404);
    exit(json_encode(['ok' => false]));
}

// Kata harus berada di dalam rentang ayat sesi ini, dan bukan tanda waqaf.
$k = ambil1(
    "SELECT k.id, k.teks, k.teks_polos, k.ayat_id
       FROM kata k
       JOIN ayat a ON a.id = k.ayat_id
      WHERE k.id = ?
        AND k.jenis = 'kata'
        AND a.surah_id = ?
        AND a.nomor BETWEEN ? AND ?",
    [$kata_id, (int)$s['surah_id'], (int)$s['ayat_awal'], (int)$s['ayat_akhir']]
);
if (!$k) {
    http_response_code(400);
    exit(json_encode(['ok' => false]));
}

// Satu kata dihitung sekali per sesi, walau dibuka berulang.
$sudah = ambil1('SELECT id FROM bantuan WHERE sesi_id = ? AND kata_id = ?', [$sesi_id, $kata_id]);
$baru  = false;
if (!$sudah) {
    jalan('INSERT INTO bantuan (sesi_id, ayat_id, kata_id) VALUES (?,?,?)',
          [$sesi_id, (int)$k['ayat_id'], $kata_id]);
    $baru = true;
}

echo json_encode([
    'ok'    => true,
    'baru'  => $baru,
    'teks'  => $k['teks'],
    'polos' => $k['teks_polos'],
], JSON_UNESCAPED_UNICODE);
