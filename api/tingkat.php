<?php
declare(strict_types=1);
/**
 * Pindah tingkat di tengah sesi, tanpa membuka sesi baru.
 *
 * Mengembalikan muatan kata untuk seluruh rentang sesi pada tingkat baru.
 * Halaman hanya memakainya untuk ayat yang belum dijawab; ayat yang sudah
 * dijawab tetap seperti saat dijawab.
 *
 * Tingkat terendah yang pernah dipakai dicatat di sesi. Itu yang dihitung
 * untuk naik tingkat dan lencana, jadi turun ke teks gundul lalu naik lagi
 * menjelang selesai tidak membuat sesi terhitung lulus di tingkat sulit.
 */
require_once __DIR__ . '/../inc/rumah.php';
require_once __DIR__ . '/../inc/muatan.php';

header('Content-Type: application/json; charset=utf-8');

$u = profil_kini();
if (!$u) {
    http_response_code(403);
    exit(json_encode(['ok' => false]));
}
periksa_csrf($_POST['csrf'] ?? null);

$sesi_id = (int)($_POST['sesi'] ?? 0);
$tingkat = tingkat_sah((int)($_POST['tingkat'] ?? 0));
$acak    = max(10, min(90, (int)($_POST['acak'] ?? 50)));

$s = ambil1('SELECT * FROM sesi WHERE id = ? AND profil_id = ? AND status = ?',
            [$sesi_id, $u['id'], 'berjalan']);
if (!$s) {
    http_response_code(404);
    exit(json_encode(['ok' => false]));
}

$siap = muatan_rentang((int)$s['surah_id'], (int)$s['ayat_awal'], (int)$s['ayat_akhir'], $tingkat, $acak);

// Termudah dihitung lewat urutan tingkat, bukan nomornya.
$terendah = tingkat_termudah(
    (int)($s['tingkat_terendah'] ?? $s['tingkat_awal'] ?? $s['tingkat']), $tingkat);
jalan('UPDATE sesi SET tingkat = ?, tingkat_terendah = ? WHERE id = ?',
      [$tingkat, $terendah, $sesi_id]);

echo json_encode([
    'ok'      => true,
    'tingkat' => $tingkat,
    'nama'    => nama_tingkat($tingkat),
    'ayat'    => $siap['muatan'],
], JSON_UNESCAPED_UNICODE);
