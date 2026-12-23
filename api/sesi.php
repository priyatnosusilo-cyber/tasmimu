<?php
declare(strict_types=1);
require_once __DIR__ . '/../inc/rumah.php';
require_once __DIR__ . '/../inc/antrean.php';

header('Content-Type: application/json; charset=utf-8');

$u = profil_kini();
if (!$u) {
    http_response_code(403);
    exit(json_encode(['ok' => false]));
}
periksa_csrf($_POST['csrf'] ?? null);

$sesi_id = (int)($_POST['sesi'] ?? 0);
$tingkat = tingkat_sah((int)($_POST['tingkat'] ?? TINGKAT_BAWAAN));
$detik   = max(0, min(86400, (int)($_POST['detik'] ?? 0)));

$s = ambil1('SELECT * FROM sesi WHERE id = ? AND profil_id = ? AND status = ?',
            [$sesi_id, $u['id'], 'berjalan']);
if (!$s) {
    http_response_code(404);
    exit(json_encode(['ok' => false]));
}

$n = (int)(ambil1('SELECT COUNT(*) AS n FROM bantuan WHERE sesi_id = ?', [$sesi_id])['n'] ?? 0);

// Waktu nyata per ayat dan jawaban "aku rasa", dikirim halaman sebagai
// { ayat_id: { detik: N, rasa: 'lancar' } }
$kiriman = json_decode((string)($_POST['per_ayat'] ?? '{}'), true);
if (!is_array($kiriman)) {
    $kiriman = [];
}

$ayat = ambil(
    'SELECT a.id, a.juz, a.jumlah_kata,
            (SELECT COUNT(*) FROM bantuan b WHERE b.sesi_id = ? AND b.ayat_id = a.id) AS bantuan
       FROM ayat a WHERE a.surah_id = ? AND a.nomor BETWEEN ? AND ?',
    [$sesi_id, (int)$s['surah_id'], (int)$s['ayat_awal'], (int)$s['ayat_akhir']]
);

$wajar = laju_wajar($detik, (int)$s['jumlah_kata']);
$juz_tersentuh = [];
$n_macet = 0;

db()->beginTransaction();
try {
    foreach ($ayat as $a) {
        $aid = (int)$a['id'];
        $b   = (int)$a['bantuan'];
        $k   = $kiriman[(string)$aid] ?? null;

        $detik_ayat = is_array($k) ? max(0, min(7200, (int)($k['detik'] ?? 0))) : 0;
        $terukur    = $detik_ayat > 0 ? 1 : 0;
        $rasa       = is_array($k) && in_array($k['rasa'] ?? '', ['lancar', 'ragu', 'ulangi'], true)
                    ? $k['rasa'] : null;

        // Macet kalau banyak dibuka, atau anak sendiri bilang perlu diulang.
        $macet = ($b >= AMBANG_MACET || $rasa === 'ulangi') ? 1 : 0;

        jalan(
            'INSERT INTO sesi_ayat (sesi_id, ayat_id, detik, detik_terukur, jumlah_bantuan, macet, aku_rasa)
             VALUES (?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE detik = VALUES(detik), detik_terukur = VALUES(detik_terukur),
                                     jumlah_bantuan = VALUES(jumlah_bantuan), macet = VALUES(macet),
                                     aku_rasa = VALUES(aku_rasa)',
            [$sesi_id, $aid, $detik_ayat, $terukur, $b, $macet, $rasa]
        );

        if ($macet) {
            antrean_catat_macet((int)$u['id'], $aid);
            $n_macet++;
        } elseif ($wajar) {
            antrean_catat_lancar((int)$u['id'], $aid);
        }

        if ($a['juz'] !== null) {
            $juz_tersentuh[(int)$a['juz']] = true;
        }
    }

    jalan(
        "UPDATE sesi SET selesai = NOW(), status = 'selesai', tingkat = ?,
                tingkat_terendah = ?, jumlah_bantuan = ?, detik = ?, laju_wajar = ? WHERE id = ?",
        [$tingkat,
         tingkat_termudah((int)($s['tingkat_terendah'] ?? $s['tingkat_awal'] ?? $s['tingkat']), $tingkat),
         $n, $detik, $wajar ? 1 : 0, $sesi_id]
    );
    db()->commit();
} catch (Throwable $e) {
    db()->rollBack();
    http_response_code(500);
    exit(json_encode(['ok' => false]));
}

$pindah = null;
if ($wajar) {
    foreach (array_keys($juz_tersentuh) as $juz) {
        $p = tingkat_sesuaikan((int)$u['id'], $juz);
        if ($p) { $pindah = $p; }
    }
}

echo json_encode([
    'ok'      => true,
    'sesi'    => $sesi_id,
    'bantuan' => $n,
    'macet'   => $n_macet,
    'wajar'   => $wajar,
    'tingkat' => $pindah,
], JSON_UNESCAPED_UNICODE);
