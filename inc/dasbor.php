<?php
declare(strict_types=1);
require_once __DIR__ . '/tingkat.php';
require_once __DIR__ . '/antrean.php';

/**
 * Bahan dashboard orang tua: ringkasan per profil, kegiatan 30 hari, dan
 * daftar "perlu perhatian hari ini". Semua hitungan di sini, supaya halaman
 * hanya menampilkan.
 */

const DIAM_HARI = 3;   // belum murajaah sekian hari dianggap perlu disapa

/** Ringkasan semua profil aktif di rumah ini. */
function ringkasan_profil(int $rumah_id): array
{
    $daftar = ambil(
        "SELECT p.id, p.nama, p.jenis, p.avatar, p.warna, p.kulit, p.target_sesi, p.dibuat,
                (SELECT COUNT(*) FROM sesi s WHERE s.profil_id = p.id AND s.status = 'selesai'
                  AND DATE(s.mulai) = CURDATE())                                          AS hari_ini,
                (SELECT COUNT(*) FROM sesi s WHERE s.profil_id = p.id AND s.status = 'selesai'
                  AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 6 DAY))                     AS sesi7,
                (SELECT COALESCE(SUM(s.jumlah_kata),0) FROM sesi s WHERE s.profil_id = p.id
                  AND s.status = 'selesai' AND s.laju_wajar = 1 AND s.mode = 'sendiri'
                  AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 6 DAY))                     AS kata7,
                (SELECT COALESCE(SUM(s.jumlah_bantuan),0) FROM sesi s WHERE s.profil_id = p.id
                  AND s.status = 'selesai' AND s.laju_wajar = 1 AND s.mode = 'sendiri'
                  AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 6 DAY))                     AS bantuan7,
                (SELECT COUNT(*) FROM sesi s WHERE s.profil_id = p.id AND s.status = 'selesai'
                  AND s.laju_wajar = 0 AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)) AS cepat7,
                (SELECT COUNT(*) FROM antrean_ulang q WHERE q.profil_id = p.id
                  AND q.jatuh_tempo <= CURDATE())                                         AS antre,
                (SELECT MAX(s.selesai) FROM sesi s WHERE s.profil_id = p.id AND s.status = 'selesai') AS terakhir,
                (SELECT MAX(m.dibuat) FROM simakan m WHERE m.profil_id = p.id)            AS simak_terakhir
           FROM profil p
          WHERE p.rumah_id = ? AND p.aktif = 1
          ORDER BY p.jenis = 'ortu', p.urutan, p.nama",
        [$rumah_id]
    );
    if (!$daftar) {
        return [];
    }
    $ids = array_map(fn($r) => (int)$r['id'], $daftar);
    $tanda = implode(',', array_fill(0, count($ids), '?'));

    // Tingkat per juz.
    $tingkat = [];
    foreach (ambil("SELECT profil_id, juz, tingkat FROM tingkat_anak WHERE profil_id IN ($tanda) ORDER BY juz DESC", $ids) as $t) {
        $tingkat[(int)$t['profil_id']][(int)$t['juz']] = tingkat_sah((int)$t['tingkat']);
    }

    // Kegiatan 30 hari: jumlah sesi selesai per hari, dan apakah ada yang disimak.
    $hari = [];
    foreach (ambil(
        "SELECT profil_id, DATE(mulai) AS h, COUNT(*) AS n, MAX(mode = 'simak') AS simak
           FROM sesi WHERE profil_id IN ($tanda) AND status = 'selesai'
            AND mulai >= DATE_SUB(CURDATE(), INTERVAL 29 DAY)
          GROUP BY profil_id, DATE(mulai)", $ids) as $r) {
        $hari[(int)$r['profil_id']][$r['h']] = ['n' => (int)$r['n'], 'simak' => (int)$r['simak'] === 1];
    }

    foreach ($daftar as &$p) {
        $pid = (int)$p['id'];
        $p['rasio7']   = (int)$p['kata7'] > 0 ? (int)round((int)$p['bantuan7'] / (int)$p['kata7'] * 100) : null;
        $p['tingkat']  = $tingkat[$pid] ?? [];
        $p['rentetan'] = rentetan_hari($pid);
        $p['kotak']    = kotak_30_hari($hari[$pid] ?? []);
        $p['aktif30']  = count($hari[$pid] ?? []);
    }
    unset($p);
    return $daftar;
}

/** 30 kotak, dari 29 hari lalu sampai hari ini. */
function kotak_30_hari(array $per_hari): array
{
    $hasil = [];
    for ($i = 29; $i >= 0; $i--) {
        $tgl = date('Y-m-d', strtotime("-$i day"));
        $x = $per_hari[$tgl] ?? null;
        $hasil[] = ['tgl' => $tgl, 'n' => $x['n'] ?? 0, 'simak' => $x['simak'] ?? false];
    }
    return $hasil;
}

/** Berapa hari sejak sesi terakhir; null kalau belum pernah. */
function hari_sejak(?string $waktu): ?int
{
    if (!$waktu) {
        return null;
    }
    return (int)floor((strtotime(date('Y-m-d')) - strtotime(date('Y-m-d', strtotime($waktu)))) / 86400);
}

/**
 * Daftar yang perlu perhatian hari ini, paling penting di atas.
 * Setiap butir: ['jenis' => kelas warna, 'teks' => ..., 'link' => ...].
 */
function perlu_perhatian(array $rumah, array $profil): array
{
    $hasil = [];
    $rid = (int)$rumah['id'];

    foreach ($profil as $p) {
        $pid  = (int)$p['id'];
        $nama = (string)$p['nama'];
        $link = 'ortu_anak.php?id=' . $pid;
        $sejak = hari_sejak($p['terakhir']);
        $umur  = hari_sejak($p['dibuat']);

        if ($sejak === null && $umur !== null && $umur >= 1) {
            $hasil[] = ['jenis' => 'w', 'teks' => $nama . ' belum pernah murajaah', 'link' => $link];
        } elseif ($sejak !== null && $sejak >= DIAM_HARI) {
            $hasil[] = ['jenis' => 'w', 'teks' => $nama . ' belum murajaah ' . $sejak . ' hari', 'link' => $link];
        }
        if ((int)$p['antre'] > 0) {
            $hasil[] = ['jenis' => 'i', 'teks' => $nama . ': ' . (int)$p['antre'] . ' ayat menunggu diulang', 'link' => $link];
        }
        if ((int)$p['cepat7'] > 0) {
            $hasil[] = ['jenis' => 'w', 'teks' => $nama . ': ' . (int)$p['cepat7'] . ' sesi terlalu cepat pekan ini', 'link' => 'riwayat.php?anak=' . $pid];
        }
    }

    // Ayat yang macet berulang (3 kali atau lebih dalam 30 hari) pada satu profil.
    foreach (ambil(
        "SELECT p.id, p.nama, sr.nama_latin, a.nomor, COUNT(*) AS kali
           FROM sesi_ayat sa
           JOIN sesi s   ON s.id = sa.sesi_id
           JOIN profil p ON p.id = s.profil_id
           JOIN ayat a   ON a.id = sa.ayat_id
           JOIN surah sr ON sr.id = a.surah_id
          WHERE p.rumah_id = ? AND p.aktif = 1 AND sa.macet = 1
            AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
          GROUP BY p.id, p.nama, sr.nama_latin, a.nomor
         HAVING kali >= 3
          ORDER BY kali DESC LIMIT 3", [$rid]) as $m) {
        $hasil[] = ['jenis' => 'w',
                    'teks' => $m['nama'] . ': ' . $m['nama_latin'] . ' ' . (int)$m['nomor'] . ' macet ' . (int)$m['kali'] . ' kali bulan ini',
                    'link' => 'ortu_anak.php?id=' . (int)$m['id']];
    }

    // Target yang lewat tenggat.
    foreach (ambil(
        "SELECT t.profil_id, p.nama, sr.nama_latin, t.ayat_awal, t.ayat_akhir, t.tenggat
           FROM target t JOIN profil p ON p.id = t.profil_id JOIN surah sr ON sr.id = t.surah_id
          WHERE t.rumah_id = ? AND t.aktif = 1 AND t.tenggat IS NOT NULL AND t.tenggat < CURDATE()
          ORDER BY t.tenggat LIMIT 3", [$rid]) as $t) {
        $hasil[] = ['jenis' => 'w',
                    'teks' => 'Target ' . $t['nama'] . ', ' . $t['nama_latin'] . ' ' . (int)$t['ayat_awal'] . ' sampai '
                            . (int)$t['ayat_akhir'] . ', lewat tenggat ' . date('d M', strtotime($t['tenggat'])),
                    'link' => 'ortu_anak.php?id=' . (int)$t['profil_id']];
    }

    return $hasil;
}
