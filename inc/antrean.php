<?php
declare(strict_types=1);
require_once __DIR__ . '/tingkat.php';
/**
 * Pengulangan berjarak yang sederhana, tanpa algoritma rumit.
 *
 * Ayat yang macet muncul lagi besok. Kalau lancar, jaraknya melebar. Kalau
 * macet lagi, jaraknya mundur satu tahap, tidak langsung kembali ke nol,
 * supaya anak tidak terjebak mengulang ayat yang sama terus menerus.
 */
require_once __DIR__ . '/db.php';

// Tahap 1 sampai 5, dalam hari.
const JARAK_TAHAP = [1 => 1, 2 => 3, 3 => 7, 4 => 14, 5 => 30];
const TAHAP_LULUS = 5;     // lewat ini ayat keluar dari antrean
const AMBANG_MACET = 3;    // bantuan sebanyak ini atau lebih dihitung macet

function antrean_catat_macet(int $profil_id, int $ayat_id): void
{
    $a = ambil1('SELECT * FROM antrean_ulang WHERE profil_id = ? AND ayat_id = ?',
                [$profil_id, $ayat_id]);
    if (!$a) {
        jalan(
            'INSERT INTO antrean_ulang (profil_id, ayat_id, tahap, jatuh_tempo, terakhir_macet)
             VALUES (?,?,1,DATE_ADD(CURDATE(), INTERVAL ? DAY),CURDATE())',
            [$profil_id, $ayat_id, JARAK_TAHAP[1]]
        );
        return;
    }
    // Macet lagi: mundur satu tahap, paling rendah tahap 1.
    $tahap = max(1, (int)$a['tahap'] - 1);
    jalan(
        'UPDATE antrean_ulang
            SET tahap = ?, jatuh_tempo = DATE_ADD(CURDATE(), INTERVAL ? DAY),
                terakhir_macet = CURDATE(), jumlah_macet = jumlah_macet + 1
          WHERE id = ?',
        [$tahap, JARAK_TAHAP[$tahap], (int)$a['id']]
    );
}

function antrean_catat_lancar(int $profil_id, int $ayat_id): void
{
    $a = ambil1('SELECT * FROM antrean_ulang WHERE profil_id = ? AND ayat_id = ?',
                [$profil_id, $ayat_id]);
    if (!$a) {
        return;   // tidak pernah macet, tidak perlu masuk antrean
    }
    $tahap = (int)$a['tahap'] + 1;
    if ($tahap > TAHAP_LULUS) {
        jalan('DELETE FROM antrean_ulang WHERE id = ?', [(int)$a['id']]);
        return;
    }
    jalan(
        'UPDATE antrean_ulang
            SET tahap = ?, jatuh_tempo = DATE_ADD(CURDATE(), INTERVAL ? DAY)
          WHERE id = ?',
        [$tahap, JARAK_TAHAP[$tahap], (int)$a['id']]
    );
}

/** Ayat yang jatuh tempo hari ini atau sudah lewat. */
function antrean_jatuh_tempo(int $profil_id, int $batas = 20): array
{
    return ambil(
        'SELECT q.*, a.surah_id, a.nomor, a.jumlah_kata, s.nama_latin
           FROM antrean_ulang q
           JOIN ayat a  ON a.id = q.ayat_id
           JOIN surah s ON s.id = a.surah_id
          WHERE q.profil_id = ? AND q.jatuh_tempo <= CURDATE()
          ORDER BY q.jatuh_tempo, q.jumlah_macet DESC
          LIMIT ' . (int)$batas,
        [$profil_id]
    );
}

function antrean_jumlah(int $profil_id): int
{
    return (int)(ambil1(
        'SELECT COUNT(*) AS n FROM antrean_ulang WHERE profil_id = ? AND jatuh_tempo <= CURDATE()',
        [$profil_id]
    )['n'] ?? 0);
}

/**
 * Aturan naik turun tingkat, per juz.
 * Naik satu tingkat kalau tiga sesi berturut-turut di juz itu rasio bantuannya
 * tidak lebih dari lima persen. Turun satu tingkat kalau dua sesi berturut-turut
 * lewat dua puluh persen. Angkanya sengaja ditaruh di sini, bukan tersebar di
 * banyak berkas, supaya gampang diubah per rumah nanti.
 */
const NAIK_AMBANG   = 5;
const NAIK_BERTURUT = 3;
const TURUN_AMBANG   = 20;
const TURUN_BERTURUT = 2;

function tingkat_sesuaikan(int $profil_id, int $juz): ?array
{
    // Sesi yang lajunya tidak wajar tidak ikut menentukan kenaikan tingkat.
    $sesi = ambil(
        "SELECT s.jumlah_kata, s.jumlah_bantuan,
                COALESCE(s.tingkat_terendah, s.tingkat) AS terendah
           FROM sesi s
           JOIN ayat a ON a.surah_id = s.surah_id AND a.nomor = s.ayat_awal
          WHERE s.profil_id = ? AND s.status = 'selesai' AND s.laju_wajar = 1 AND a.juz = ?
          ORDER BY s.selesai DESC
          LIMIT ?",
        [$profil_id, $juz, max(NAIK_BERTURUT, TURUN_BERTURUT)]
    );
    if (!$sesi) {
        return null;
    }

    $rasio = [];
    $terendah = [];
    foreach ($sesi as $s) {
        $terendah[] = (int)$s['terendah'];
        $rasio[] = (int)$s['jumlah_kata'] > 0
            ? (int)$s['jumlah_bantuan'] / (int)$s['jumlah_kata'] * 100
            : 0;
    }

    $t = ambil1('SELECT tingkat FROM tingkat_anak WHERE profil_id = ? AND juz = ?', [$profil_id, $juz]);
    $kini = tingkat_sah((int)($t['tingkat'] ?? TINGKAT_BAWAAN));
    $pk   = peringkat_tingkat($kini);

    $naik = count($rasio) >= NAIK_BERTURUT;
    for ($i = 0; $i < NAIK_BERTURUT && $naik; $i++) {
        // Sesi yang sempat turun ke tingkat lebih mudah tidak menaikkan tingkat.
        if (!isset($rasio[$i]) || $rasio[$i] > NAIK_AMBANG || peringkat_tingkat($terendah[$i]) < $pk) {
            $naik = false;
        }
    }
    $turun = count($rasio) >= TURUN_BERTURUT;
    for ($i = 0; $i < TURUN_BERTURUT && $turun; $i++) {
        if (!isset($rasio[$i]) || $rasio[$i] <= TURUN_AMBANG) {
            $turun = false;
        }
    }

    // Naik dan turun mengikuti URUT_TINGKAT, bukan nomor tingkat.
    $baru = $kini;
    if ($naik && ($n = tingkat_geser($kini, 1)) !== null) {
        $baru = $n;
    } elseif ($turun && ($n = tingkat_geser($kini, -1)) !== null) {
        $baru = $n;
    }
    if ($baru === $kini) {
        return null;
    }

    jalan(
        'INSERT INTO tingkat_anak (profil_id, juz, tingkat) VALUES (?,?,?)
         ON DUPLICATE KEY UPDATE tingkat = VALUES(tingkat)',
        [$profil_id, $juz, $baru]
    );
    return ['dari' => $kini, 'ke' => $baru, 'juz' => $juz];
}

/**
 * Pemeriksaan kecepatan. Rasio bantuan mengukur keraguan yang diakui sendiri,
 * bukan kebenaran bacaan, jadi anak yang diam saja lalu menekan Selesai akan
 * terlihat sempurna. Ini menutup celah itu tanpa menambah beban ke anak:
 * kalau lajunya di bawah ambang wajar, sesi ditandai dan tidak ikut menaikkan
 * tingkat. Sesinya tetap dicatat, cuma tidak dihitung sebagai bukti lancar.
 */
const DETIK_PER_KATA_MIN = 0.35;

function laju_wajar(int $detik, int $jumlah_kata): bool
{
    if ($jumlah_kata <= 0) {
        return true;
    }
    return ($detik / $jumlah_kata) >= DETIK_PER_KATA_MIN;
}

/** Rentetan hari berturut-turut anak menyelesaikan minimal satu sesi. */
function rentetan_hari(int $profil_id): int
{
    $hari = ambil(
        "SELECT DISTINCT DATE(mulai) AS h FROM sesi
          WHERE profil_id = ? AND status = 'selesai'
          ORDER BY h DESC LIMIT 400",
        [$profil_id]
    );
    if (!$hari) {
        return 0;
    }
    $set = [];
    foreach ($hari as $x) {
        $set[$x['h']] = true;
    }
    $n = 0;
    $t = time();
    if (!isset($set[date('Y-m-d', $t)])) {
        $t -= 86400;   // belum murajaah hari ini, hitung dari kemarin
        if (!isset($set[date('Y-m-d', $t)])) {
            return 0;
        }
    }
    while (isset($set[date('Y-m-d', $t)])) {
        $n++;
        $t -= 86400;
    }
    return $n;
}
