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

// Mode sesi. "sendiri": ayat yang tidak ditandai dianggap lancar.
// "simak": penyimak (profil lain di rumah yang sama) mengetuk kata yang salah.
$mode = ($_POST['mode'] ?? 'sendiri') === 'simak' ? 'simak' : 'sendiri';
$penyimak = null;
$salah_ayat = [];   // ayat_id => [[kata_id, jenis], ...]
if ($mode === 'simak') {
    $penyimak = ambil1('SELECT id, nama FROM profil WHERE id = ? AND rumah_id = ? AND id <> ?',
                       [(int)($_POST['penyimak'] ?? 0), (int)$u['rumah_id'], (int)$u['id']]);
    if (!$penyimak) {
        http_response_code(422);
        exit(json_encode(['ok' => false, 'pesan' => 'Pilih dulu siapa yang menyimak.']));
    }
    $daftar = json_decode((string)($_POST['kesalahan'] ?? '[]'), true);
    $jenis_sah = ['lupa', 'tertukar', 'makhraj', 'tajwid', 'waqaf'];
    $minta = [];
    foreach (is_array($daftar) ? $daftar : [] as $x) {
        $kid = (int)($x['kata'] ?? 0);
        $j   = (string)($x['jenis'] ?? 'lupa');
        if ($kid > 0) {
            $minta[$kid] = in_array($j, $jenis_sah, true) ? $j : 'lupa';
        }
    }
    if ($minta) {
        // Hanya kata yang memang ada di rentang sesi ini yang diterima.
        $tanda = implode(',', array_fill(0, count($minta), '?'));
        $sah = ambil(
            "SELECT k.id, k.ayat_id FROM kata k JOIN ayat a ON a.id = k.ayat_id
              WHERE k.id IN ($tanda) AND k.jenis = 'kata'
                AND a.surah_id = ? AND a.nomor BETWEEN ? AND ?",
            array_merge(array_keys($minta), [(int)$s['surah_id'], (int)$s['ayat_awal'], (int)$s['ayat_akhir']])
        );
        foreach ($sah as $r) {
            $salah_ayat[(int)$r['ayat_id']][] = [(int)$r['id'], $minta[(int)$r['id']]];
        }
    }
}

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

        if ($mode === 'simak') {
            // Penilaian dari penyimak, bukan dari anak.
            $rasa  = isset($salah_ayat[$aid]) ? 'ulangi' : 'lancar';
            $macet = isset($salah_ayat[$aid]) ? 1 : 0;
        } else {
            // Mode sendiri: yang tidak ditandai dianggap lancar.
            $rasa  = $rasa ?? 'lancar';
            // Macet kalau banyak dibuka, atau anak sendiri bilang perlu diulang.
            $macet = ($b >= AMBANG_MACET || $rasa === 'ulangi') ? 1 : 0;
        }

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
                tingkat_terendah = ?, jumlah_bantuan = ?, detik = ?, laju_wajar = ?,
                mode = ?, penyimak_id = ? WHERE id = ?",
        [$tingkat,
         tingkat_termudah((int)($s['tingkat_terendah'] ?? $s['tingkat_awal'] ?? $s['tingkat']), $tingkat),
         $n, $detik, $wajar ? 1 : 0, $mode, $penyimak ? (int)$penyimak['id'] : null, $sesi_id]
    );

    if ($mode === 'simak') {
        // Catatan simakan, sama dengan yang dicatat manual di area orang tua.
        // Hasil: tanpa kesalahan lancar; lebih dari separuh ayat salah
        // mengulang; selain itu kurang.
        $n_ayat = max(1, count($ayat));
        $n_salah_ayat = count($salah_ayat);
        $hasil = $n_salah_ayat === 0 ? 'lancar' : ($n_salah_ayat * 2 > $n_ayat ? 'mengulang' : 'kurang');
        jalan('INSERT INTO simakan (profil_id, sesi_id, oleh, tanggal, surah_id, ayat_awal, ayat_akhir, hasil)
               VALUES (?,?,?,CURDATE(),?,?,?,?)',
              [(int)$u['id'], $sesi_id, (int)$penyimak['id'], (int)$s['surah_id'],
               (int)$s['ayat_awal'], (int)$s['ayat_akhir'], $hasil]);
        $sim_id = (int)db()->lastInsertId();
        foreach ($salah_ayat as $aid => $daftar_kata) {
            foreach ($daftar_kata as [$kid, $j]) {
                jalan('INSERT INTO kesalahan_simakan (simakan_id, ayat_id, kata_id, jenis) VALUES (?,?,?,?)',
                      [$sim_id, $aid, $kid, $j]);
            }
        }
    }
    db()->commit();
} catch (Throwable $e) {
    db()->rollBack();
    http_response_code(500);
    exit(json_encode(['ok' => false]));
}

$pindah = null;
// Sesi disimak tidak mengubah tingkat: teksnya tampil penuh untuk penyimak.
if ($wajar && $mode === 'sendiri') {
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
    'mode'    => $mode,
    'salah'   => array_sum(array_map('count', $salah_ayat)),
], JSON_UNESCAPED_UNICODE);
