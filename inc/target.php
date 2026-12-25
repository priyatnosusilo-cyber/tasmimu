<?php
declare(strict_types=1);
/**
 * Target hafalan: satu rentang surah atau beberapa juz, dimurajaah per
 * potongan, dengan jumlah murajaah per hari.
 *
 * Rentangnya disimpan sebagai id ayat global (ayat.id urut sesuai mushaf).
 * Potongan berikutnya selalu melanjutkan potongan terakhir yang selesai,
 * tidak melewati akhir surah, dan kembali ke awal target setelah ujungnya
 * tercapai (satu putaran).
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/tingkat.php';

const TARGET_KALI_MAKS = 100;
const TARGET_POTONGAN  = [3, 5, 10, 20, 0];   // 0 = satu surah penuh

/** @return array{0:int,1:int}|null id ayat pertama dan terakhir rentang juz */
function target_rentang_juz(int $juz_awal, int $juz_akhir): ?array
{
    $r = ambil1('SELECT MIN(id) AS a, MAX(id) AS b FROM ayat WHERE juz BETWEEN ? AND ?', [$juz_awal, $juz_akhir]);
    return ($r && $r['a'] !== null) ? [(int)$r['a'], (int)$r['b']] : null;
}

/** @return array{0:int,1:int}|null id ayat pertama dan terakhir rentang satu surah */
function target_rentang_surah(int $surah, int $awal, int $akhir): ?array
{
    $r = ambil1(
        'SELECT MIN(id) AS a, MAX(id) AS b FROM ayat WHERE surah_id = ? AND nomor BETWEEN ? AND ?',
        [$surah, $awal, $akhir]
    );
    return ($r && $r['a'] !== null) ? [(int)$r['a'], (int)$r['b']] : null;
}

/** Nama target untuk ditampilkan: "Juz 29 sampai 30", "Juz 30", "An-Naba 1 sampai 40". */
function target_nama(array $t): string
{
    if (($t['jenis'] ?? 'surah') === 'juz') {
        $a = (int)$t['juz_awal'];
        $b = (int)$t['juz_akhir'];
        return $a === $b ? 'Juz ' . $a : 'Juz ' . $a . ' sampai ' . $b;
    }
    $nama = (string)($t['nama_latin'] ?? '');
    if ($nama === '' && !empty($t['surah_id'])) {
        $nama = (string)(ambil1('SELECT nama_latin FROM surah WHERE id = ?', [(int)$t['surah_id']])['nama_latin'] ?? '');
    }
    return $nama . ' ' . (int)$t['ayat_awal'] . ' sampai ' . (int)$t['ayat_akhir'];
}

function target_potongan_nama(int $p): string
{
    return $p === 0 ? 'satu surah penuh' : $p . ' ayat';
}

/**
 * Keadaan satu target untuk satu profil: hari ini, cakupan, putaran,
 * dan potongan berikutnya beserta tautannya.
 *
 * @return array<string,mixed>
 */
function target_keadaan(array $t, int $profil_id): array
{
    $tid = (int)$t['id'];
    $id_a = (int)$t['ayat_id_awal'];
    $id_b = (int)$t['ayat_id_akhir'];
    $total = max(1, $id_b - $id_a + 1);
    $kali = max(1, (int)$t['kali_sehari']);

    $hari_ini = (int)(ambil1(
        "SELECT COUNT(*) AS n FROM sesi WHERE profil_id = ? AND target_id = ? AND status = 'selesai'
            AND DATE(selesai) = CURDATE()", [$profil_id, $tid])['n'] ?? 0);

    $tercakup = (int)(ambil1(
        "SELECT COUNT(DISTINCT sa.ayat_id) AS n FROM sesi_ayat sa JOIN sesi s ON s.id = sa.sesi_id
          WHERE s.profil_id = ? AND s.target_id = ? AND s.status = 'selesai'
            AND sa.ayat_id BETWEEN ? AND ?", [$profil_id, $tid, $id_a, $id_b])['n'] ?? 0);

    // Ujung potongan terakhir yang selesai, sebagai id ayat global.
    $akhir = ambil1(
        "SELECT a.id FROM sesi s JOIN ayat a ON a.surah_id = s.surah_id AND a.nomor = s.ayat_akhir
          WHERE s.profil_id = ? AND s.target_id = ? AND s.status = 'selesai'
          ORDER BY s.selesai DESC, s.id DESC LIMIT 1", [$profil_id, $tid]);
    $putaran = (int)(ambil1(
        "SELECT COUNT(*) AS n FROM sesi s JOIN ayat a ON a.surah_id = s.surah_id AND a.nomor = s.ayat_akhir
          WHERE s.profil_id = ? AND s.target_id = ? AND s.status = 'selesai' AND a.id = ?",
        [$profil_id, $tid, $id_b])['n'] ?? 0);

    $mulai = $akhir ? (int)$akhir['id'] + 1 : $id_a;
    if ($mulai < $id_a || $mulai > $id_b) {
        $mulai = $id_a;
    }

    $lanjut = target_potongan($t, $mulai, $profil_id);

    return [
        'nama'     => target_nama($t),
        'hari_ini' => $hari_ini,
        'kali'     => $kali,
        'tercapai' => $hari_ini >= $kali,
        'persen'   => (int)min(100, floor($tercakup / $total * 100)),
        'tercakup' => $tercakup,
        'total'    => $total,
        'putaran'  => $putaran,
        'lanjut'   => $lanjut,
    ];
}

/**
 * Potongan yang dimulai dari id ayat $mulai: paling banyak `potongan` ayat,
 * berhenti di akhir surah dan di akhir target.
 *
 * @return array<string,mixed>|null
 */
function target_potongan(array $t, int $mulai, int $profil_id): ?array
{
    $a = ambil1(
        'SELECT a.id, a.surah_id, a.nomor, a.juz, s.nama_latin, s.jumlah_ayat
           FROM ayat a JOIN surah s ON s.id = a.surah_id WHERE a.id = ?', [$mulai]);
    if (!$a) {
        return null;
    }
    $id_b = (int)$t['ayat_id_akhir'];
    $ujung_surah = (int)$a['jumlah_ayat'];
    $b = ambil1('SELECT surah_id, nomor FROM ayat WHERE id = ?', [$id_b]);
    if ($b && (int)$b['surah_id'] === (int)$a['surah_id']) {
        $ujung_surah = min($ujung_surah, (int)$b['nomor']);
    }
    $p = (int)$t['potongan'];
    $awal = (int)$a['nomor'];
    $akhir = $p > 0 ? min($ujung_surah, $awal + $p - 1) : $ujung_surah;

    // Tingkat: tingkat anak di juz itu, tapi tidak lebih mudah dari tingkat minimum target.
    $tk = ambil1('SELECT tingkat FROM tingkat_anak WHERE profil_id = ? AND juz = ?', [$profil_id, (int)$a['juz']]);
    $tingkat = tingkat_sah($tk ? (int)$tk['tingkat'] : TINGKAT_BAWAAN);
    $min = tingkat_sah((int)$t['tingkat_min']);
    if (peringkat_tingkat($tingkat) < peringkat_tingkat($min)) {
        $tingkat = $min;
    }

    return [
        'surah'   => (int)$a['surah_id'],
        'nama'    => (string)$a['nama_latin'],
        'awal'    => $awal,
        'akhir'   => $akhir,
        'tingkat' => $tingkat,
        'teks'    => $a['nama_latin'] . ' ' . ($awal === $akhir ? $awal : $awal . ' sampai ' . $akhir),
        'url'     => 'murajaah.php?surah=' . (int)$a['surah_id'] . '&awal=' . $awal . '&akhir=' . $akhir
                   . '&tingkat=' . $tingkat . '&asal=target&target=' . (int)$t['id'],
    ];
}

/** Target aktif satu profil, yang bertenggat lebih dulu. @return array<int,array<string,mixed>> */
function target_aktif(int $profil_id): array
{
    return ambil(
        'SELECT t.*, s.nama_latin FROM target t LEFT JOIN surah s ON s.id = t.surah_id
          WHERE t.profil_id = ? AND t.aktif = 1 AND t.ayat_id_awal IS NOT NULL
          ORDER BY t.tenggat IS NULL, t.tenggat, t.dibuat', [$profil_id]);
}

/** Kartu target di beranda anak dan di halaman orang tua. */
function target_kartu(array $t, array $k, bool $untuk_anak = true): void
{
    $persen_hari = (int)min(100, round($k['hari_ini'] / max(1, $k['kali']) * 100));
    ?>
    <<?= $untuk_anak && $k['lanjut'] ? 'a href="' . h($k['lanjut']['url']) . '"' : 'div' ?> class="kartu-target<?= $k['tercapai'] ? ' beres' : '' ?>">
      <div class="kt-atas">
        <span class="kt-nama"><?= h($k['nama']) ?></span>
        <span class="kt-hari"><b><?= $k['hari_ini'] ?></b>/<?= $k['kali'] ?> hari ini</span>
      </div>
      <div class="kt-bar" role="img" aria-label="Hari ini <?= $k['hari_ini'] ?> dari <?= $k['kali'] ?>"><i style="width:<?= $persen_hari ?>%"></i></div>
      <div class="kt-ket">
        <span><?= $k['persen'] ?>% ayat sudah dimurajaah<?= $k['putaran'] > 0 ? ', ' . $k['putaran'] . ' putaran' : '' ?></span>
        <?php if (!empty($t['tenggat'])): ?><span>sampai <?= h(date('d M', strtotime((string)$t['tenggat']))) ?></span><?php endif; ?>
      </div>
      <?php if ($k['lanjut']): ?>
        <div class="kt-lanjut">
          <span><?= $k['tercapai'] ? 'Target hari ini tercapai. Tambah lagi:' : 'Berikutnya:' ?></span>
          <b><?= h($k['lanjut']['teks']) ?></b>
          <?php if ($untuk_anak): ?><em aria-hidden="true">Mulai</em><?php endif; ?>
        </div>
      <?php endif; ?>
    </<?= $untuk_anak && $k['lanjut'] ? 'a' : 'div' ?>>
    <?php
}
