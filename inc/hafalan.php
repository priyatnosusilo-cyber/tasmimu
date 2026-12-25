<?php
declare(strict_types=1);
/**
 * Komitmen dan verifikasi hafalan.
 *
 * Komitmen: hafalan yang dinyatakan dipegang. Aktual: hasil simakan orang tua
 * ditambah penilaian sendiri (self assessment), masing-masing tetap dipisah.
 *
 * Hafalan disimpan sebagai rentang id ayat global (ayat.id urut sesuai mushaf).
 * Ukurannya dihitung dari jumlah kata:
 *   halaman = jumlah (kata ayat / kata halaman itu) atas semua ayat
 *   juz     = jumlah (kata ayat / kata juz itu)     atas semua ayat
 * jadi satu juz penuh selalu 1,00 juz dan setengah halaman terhitung 0,5.
 *
 * Verifikasi: untuk tiap ayat yang dipakai adalah verifikasi terakhir yang
 * mencakupnya. Lulus (mutqin atau dengan catatan) dan belum lewat
 * VERIFIKASI_BERLAKU_BULAN dihitung terverifikasi. Lulus tapi sudah lama
 * dihitung "perlu diulang". Hasil "belum" membatalkan lulus sebelumnya.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/target.php';

const VERIFIKASI_BERLAKU_BULAN = 3;
const HASIL_MANDIRI = [
    'mutqin'  => 'Lancar',
    'catatan' => 'Masih ragu',
    'belum'   => 'Belum hafal',
];
const HASIL_VERIFIKASI = [
    'mutqin'  => 'Mutqin',
    'catatan' => 'Lulus dengan catatan',
    'belum'   => 'Belum lulus',
];

/** Data ayat untuk mengukur: kata per ayat, kata per halaman, kata per juz. */
function hafalan_data(): array
{
    static $d = null;
    if ($d !== null) {
        return $d;
    }
    $d = ['ayat' => [], 'kata_hal' => [], 'kata_juz' => []];
    foreach (ambil('SELECT id, juz, halaman, jumlah_kata FROM ayat ORDER BY id') as $a) {
        $k = max(1, (int)$a['jumlah_kata']);
        $h = (int)$a['halaman'];
        $j = (int)$a['juz'];
        $d['ayat'][(int)$a['id']] = [$h, $j, $k];
        $d['kata_hal'][$h] = ($d['kata_hal'][$h] ?? 0) + $k;
        $d['kata_juz'][$j] = ($d['kata_juz'][$j] ?? 0) + $k;
    }
    return $d;
}

/**
 * Gabungan rentang menjadi himpunan id ayat.
 * @param array<int,array{0:int,1:int}> $rentang
 * @return array<int,bool>
 */
function hafalan_himpunan(array $rentang): array
{
    $set = [];
    foreach ($rentang as [$a, $b]) {
        for ($i = (int)$a; $i <= (int)$b; $i++) {
            $set[$i] = true;
        }
    }
    return $set;
}

/** @param array<int,bool> $set @return array{halaman:float,juz:float} */
function hafalan_ukur(array $set): array
{
    $d = hafalan_data();
    $hal = 0.0;
    $juz = 0.0;
    foreach ($set as $id => $_) {
        if (!isset($d['ayat'][$id])) {
            continue;
        }
        [$h, $j, $k] = $d['ayat'][$id];
        $hal += $k / $d['kata_hal'][$h];
        $juz += $k / $d['kata_juz'][$j];
    }
    return ['halaman' => round($hal, 2), 'juz' => round($juz, 2)];
}

/** Angka juz untuk ditampilkan: 5, 1,5, 0,25. */
function angka_juz(float $x): string
{
    $x = round($x, 2);
    if (abs($x - round($x)) < 0.005) {
        return (string)(int)round($x);
    }
    return rtrim(rtrim(number_format($x, 2, ',', ''), '0'), ',');
}

/** Angka halaman untuk ditampilkan, satu desimal: 43, 102,6. */
function angka_hal(float $x): string
{
    $x = round($x, 1);
    return abs($x - round($x)) < 0.05 ? (string)(int)round($x) : number_format($x, 1, ',', '');
}

/** Rentang dari isian formulir (juz atau surah). @return array<string,mixed>|null */
function hafalan_rentang_isian(array $r): ?array
{
    if (($r['jenis'] ?? '') === 'surah') {
        $s = ambil1('SELECT id, nama_latin, jumlah_ayat FROM surah WHERE id = ?', [(int)($r['surah'] ?? 0)]);
        if (!$s) {
            return null;
        }
        $aw = max(1, min((int)$s['jumlah_ayat'], (int)($r['awal'] ?? 1)));
        $ak = max($aw, min((int)$s['jumlah_ayat'], (int)($r['akhir'] ?? $s['jumlah_ayat'])));
        $id = target_rentang_surah((int)$s['id'], $aw, $ak);
        return $id ? ['jenis' => 'surah', 'surah_id' => (int)$s['id'], 'ayat_awal' => $aw, 'ayat_akhir' => $ak,
                      'juz_awal' => null, 'juz_akhir' => null, 'ayat_id_awal' => $id[0], 'ayat_id_akhir' => $id[1]] : null;
    }
    $ja = max(1, min(30, (int)($r['juz_awal'] ?? 30)));
    $jb = max($ja, min(30, (int)($r['juz_akhir'] ?? $ja)));
    $id = target_rentang_juz($ja, $jb);
    return $id ? ['jenis' => 'juz', 'juz_awal' => $ja, 'juz_akhir' => $jb, 'surah_id' => null, 'ayat_awal' => null,
                  'ayat_akhir' => null, 'ayat_id_awal' => $id[0], 'ayat_id_akhir' => $id[1]] : null;
}

/** Nama rentang: "Juz 30", "Juz 1 sampai 3", "Al-Baqarah 1 sampai 50". */
function hafalan_nama_rentang(array $r): string
{
    if ($r['jenis'] === 'juz') {
        return (int)$r['juz_awal'] === (int)$r['juz_akhir']
            ? 'Juz ' . (int)$r['juz_awal'] : 'Juz ' . (int)$r['juz_awal'] . ' sampai ' . (int)$r['juz_akhir'];
    }
    $n = $r['nama_latin'] ?? (ambil1('SELECT nama_latin FROM surah WHERE id = ?', [(int)$r['surah_id']])['nama_latin'] ?? '');
    $s = ambil1('SELECT jumlah_ayat FROM surah WHERE id = ?', [(int)$r['surah_id']]);
    if ($s && (int)$r['ayat_awal'] === 1 && (int)$r['ayat_akhir'] === (int)$s['jumlah_ayat']) {
        return (string)$n;
    }
    return $n . ' ' . (int)$r['ayat_awal'] . ' sampai ' . (int)$r['ayat_akhir'];
}

/** Komitmen terakhir sampai tanggal tertentu, beserta rentangnya. */
function komitmen_pada(int $profil_id, ?string $tanggal = null): ?array
{
    $k = ambil1(
        'SELECT * FROM komitmen WHERE profil_id = ? AND tanggal <= ? ORDER BY tanggal DESC, id DESC LIMIT 1',
        [$profil_id, $tanggal ?? date('Y-m-d')]);
    if (!$k) {
        return null;
    }
    $k['rentang'] = ambil(
        'SELECT kr.*, s.nama_latin FROM komitmen_rentang kr LEFT JOIN surah s ON s.id = kr.surah_id
          WHERE kr.komitmen_id = ? ORDER BY kr.ayat_id_awal', [(int)$k['id']]);
    return $k;
}

/**
 * Keadaan verifikasi per ayat pada satu tanggal.
 *
 * lulus/lama/belum : hanya verifikasi orang tua (sumber ortu), catatan terakhir per ayat
 * aktual           : catatan terakhir per ayat dari sumber mana pun (orang tua atau
 *                    penilaian sendiri) yang lulus dan masih berlaku
 * aktual_mandiri   : bagian dari aktual yang catatan terakhirnya penilaian sendiri
 *
 * @return array<string,array<int,bool>>
 */
function verifikasi_pada(int $profil_id, ?string $tanggal = null): array
{
    $tgl = $tanggal ?? date('Y-m-d');
    $batas = date('Y-m-d', strtotime($tgl . ' -' . VERIFIKASI_BERLAKU_BULAN . ' months'));
    $ortu = [];    // id ayat => [tanggal, hasil]
    $semua = [];   // id ayat => [tanggal, hasil, sumber]
    foreach (ambil(
        'SELECT tanggal, hasil, sumber, ayat_id_awal, ayat_id_akhir FROM verifikasi
          WHERE profil_id = ? AND tanggal <= ? ORDER BY tanggal, id', [$profil_id, $tgl]) as $v) {
        for ($i = (int)$v['ayat_id_awal']; $i <= (int)$v['ayat_id_akhir']; $i++) {
            $semua[$i] = [(string)$v['tanggal'], (string)$v['hasil'], (string)$v['sumber']];
            if ($v['sumber'] === 'ortu') {
                $ortu[$i] = [(string)$v['tanggal'], (string)$v['hasil']];
            }
        }
    }
    $out = ['lulus' => [], 'lama' => [], 'belum' => [], 'aktual' => [], 'aktual_mandiri' => []];
    foreach ($ortu as $id => [$t, $h]) {
        if ($h === 'belum') {
            $out['belum'][$id] = true;
        } elseif ($t >= $batas) {
            $out['lulus'][$id] = true;
        } else {
            $out['lama'][$id] = true;
        }
    }
    foreach ($semua as $id => [$t, $h, $sb]) {
        if ($h !== 'belum' && $t >= $batas) {
            $out['aktual'][$id] = true;
            if ($sb === 'mandiri') {
                $out['aktual_mandiri'][$id] = true;
            }
        }
    }
    return $out;
}

/**
 * Ringkasan hafalan satu profil hari ini.
 * @return array<string,mixed>
 */
function hafalan_ringkas(int $profil_id): array
{
    $k = komitmen_pada($profil_id);
    $set_k = $k ? hafalan_himpunan(array_map(fn($r) => [(int)$r['ayat_id_awal'], (int)$r['ayat_id_akhir']], $k['rentang'])) : [];
    $v = verifikasi_pada($profil_id);
    $belum_v = array_diff_key($set_k, $v['lulus'], $v['lama'], $v['belum']);

    // Rawan lupa: ayat di dalam komitmen yang macet 2 kali atau lebih dalam 30 hari.
    $rawan = 0;
    if ($set_k) {
        foreach (ambil(
            "SELECT sa.ayat_id, COUNT(*) AS n FROM sesi_ayat sa JOIN sesi s ON s.id = sa.sesi_id
              WHERE s.profil_id = ? AND s.status = 'selesai' AND sa.macet = 1
                AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
              GROUP BY sa.ayat_id HAVING n >= 2", [$profil_id]) as $r) {
            if (isset($set_k[(int)$r['ayat_id']])) {
                $rawan++;
            }
        }
    }

    return [
        'komitmen'     => $k,
        'k'            => hafalan_ukur($set_k),
        'terverifikasi'=> hafalan_ukur($v['lulus']),
        'aktual'       => hafalan_ukur($v['aktual']),
        'aktual_ortu'  => hafalan_ukur(array_diff_key($v['aktual'], $v['aktual_mandiri'])),
        'aktual_mandiri' => hafalan_ukur($v['aktual_mandiri']),
        'perlu_ulang'  => hafalan_ukur($v['lama']),
        'belum_lulus'  => hafalan_ukur($v['belum']),
        'belum_diuji'  => hafalan_ukur($belum_v),
        'rawan_ayat'   => $rawan,
    ];
}

/**
 * Riwayat bulanan untuk grafik: akhir tiap bulan, 12 bulan terakhir.
 * @return array<int,array{bulan:string,komitmen:float,terverifikasi:float}>
 */
function hafalan_riwayat(int $profil_id, int $bulan = 12): array
{
    $nama = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    $out = [];
    for ($i = $bulan - 1; $i >= 0; $i--) {
        $awal_bulan = strtotime(date('Y-m-01') . " -$i months");
        $tgl = $i === 0 ? date('Y-m-d') : date('Y-m-t', $awal_bulan);
        $k = komitmen_pada($profil_id, $tgl);
        $set_k = $k ? hafalan_himpunan(array_map(fn($r) => [(int)$r['ayat_id_awal'], (int)$r['ayat_id_akhir']], $k['rentang'])) : [];
        $v = verifikasi_pada($profil_id, $tgl);
        $out[] = [
            'bulan'         => $nama[(int)date('n', $awal_bulan) - 1],
            'komitmen'      => hafalan_ukur($set_k)['juz'],
            'terverifikasi' => hafalan_ukur($v['lulus'])['juz'],
            'aktual'        => hafalan_ukur($v['aktual'])['juz'],
        ];
    }
    return $out;
}

/** Grafik garis kecil dua seri (komitmen dan terverifikasi), SVG tanpa pustaka. */
function hafalan_grafik(array $riwayat): string
{
    $w = 320; $h = 120; $kiri = 26; $bawah = 18; $atas = 8;
    $maks = 1.0;
    foreach ($riwayat as $r) {
        $maks = max($maks, $r['komitmen'], $r['aktual']);
    }
    $maks = ceil($maks);
    $n = max(1, count($riwayat) - 1);
    $x = fn($i) => $kiri + ($w - $kiri - 6) * $i / $n;
    $y = fn($v) => $atas + ($h - $atas - $bawah) * (1 - $v / $maks);
    $garis = function (string $kunci) use ($riwayat, $x, $y): string {
        $p = [];
        foreach ($riwayat as $i => $r) {
            $p[] = round($x($i), 1) . ',' . round($y($r[$kunci]), 1);
        }
        return implode(' ', $p);
    };
    $svg = '<svg class="grafik-hafalan" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="Komitmen dan aktual hafalan per bulan dalam juz">';
    foreach ([0, $maks / 2, $maks] as $g) {
        $yy = round($y($g), 1);
        $svg .= '<line x1="' . $kiri . '" x2="' . ($w - 6) . '" y1="' . $yy . '" y2="' . $yy . '" class="gh-garis"/>'
              . '<text x="' . ($kiri - 5) . '" y="' . ($yy + 3.5) . '" class="gh-angka" text-anchor="end">' . h(angka_juz((float)$g)) . '</text>';
    }
    foreach ($riwayat as $i => $r) {
        if ($i % 2 === (count($riwayat) - 1) % 2) {
            $ujung = $i === count($riwayat) - 1;
            $svg .= '<text x="' . round($x($i) + ($ujung ? 4 : 0), 1) . '" y="' . ($h - 4) . '" class="gh-bulan" text-anchor="'
                  . ($ujung ? 'end' : 'middle') . '">' . h($r['bulan']) . '</text>';
        }
    }
    $svg .= '<polyline points="' . $garis('komitmen') . '" class="gh-komitmen"/>'
          . '<polyline points="' . $garis('aktual') . '" class="gh-verifikasi"/>';
    $akhir = end($riwayat);
    $svg .= '<circle cx="' . round($x($n), 1) . '" cy="' . round($y($akhir['komitmen']), 1) . '" r="3.2" class="gh-titik-k"/>'
          . '<circle cx="' . round($x($n), 1) . '" cy="' . round($y($akhir['aktual']), 1) . '" r="3.2" class="gh-titik-v"/>';
    return $svg . '</svg>';
}

/** Panel komitmen dan aktual, dipakai di halaman orang tua dan halaman Hafalanku. */
function hafalan_panel(array $ring, array $riwayat, string $label = ''): void
{
    $m = $ring['aktual_mandiri']['juz'];
    $o = $ring['aktual_ortu']['juz'];
    ?>
    <section class="hafalan-ringkas"<?= $label !== '' ? ' aria-label="' . h($label) . '"' : '' ?>>
      <div class="hr-angka">
        <div><b><?= angka_juz($ring['k']['juz']) ?></b><span>juz komitmen</span><small><?= angka_hal($ring['k']['halaman']) ?> halaman</small></div>
        <div class="v"><b><?= angka_juz($ring['aktual']['juz']) ?></b><span>juz aktual</span>
          <small><?= angka_juz($o) ?> disimak orang tua<?= $m > 0 ? ', ' . angka_juz($m) . ' penilaian sendiri' : '' ?></small></div>
      </div>
      <?= hafalan_grafik($riwayat) ?>
      <p class="gh-legenda"><i class="gh-lk"></i>komitmen <i class="gh-lv"></i>aktual, dalam juz, akhir tiap bulan</p>
    </section>
    <?php
}

/** Riwayat simakan dan penilaian sendiri. $boleh_hapus: fungsi(baris) => bool */
function hafalan_riwayat_v(array $daftar, string $csrf, int $pid, callable $boleh_hapus): void
{
    $batas = date('Y-m-d', strtotime('-' . VERIFIKASI_BERLAKU_BULAN . ' months'));
    foreach ($daftar as $v) {
        $mandiri = $v['sumber'] === 'mandiri';
        $nama_hasil = ($mandiri ? HASIL_MANDIRI : HASIL_VERIFIKASI)[$v['hasil']] ?? '';
        $lama = $v['hasil'] !== 'belum' && $v['tanggal'] < $batas;
        ?>
        <div class="riwayat-v h-<?= h($v['hasil']) ?><?= $mandiri ? ' mandiri' : '' ?><?= $lama ? ' lama' : '' ?>">
          <div class="rv-atas"><b><?= h(hafalan_nama_rentang($v)) ?></b><span class="rv-hasil"><?= h($nama_hasil) ?></span></div>
          <div class="rv-ket"><?= h(date('d M Y', strtotime($v['tanggal']))) ?>, <?= $mandiri ? 'penilaian sendiri' : 'disimak ' . h($v['penyimak']) ?><?= $lama ? ', perlu diulang' : '' ?></div>
          <?php if ($v['catatan'] !== ''): ?><p class="rv-catatan"><?= nl2br(h($v['catatan'])) ?></p><?php endif; ?>
          <?php if ($boleh_hapus($v)): ?>
          <form method="post" class="rv-hapus" onsubmit="return confirm('Hapus catatan ini?')">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="aksi" value="hapus_verifikasi">
            <input type="hidden" name="profil" value="<?= $pid ?>">
            <input type="hidden" name="vid" value="<?= (int)$v['id'] ?>">
            <button type="submit" class="tautan-kecil">hapus</button>
          </form>
          <?php endif; ?>
        </div>
        <?php
    }
}
