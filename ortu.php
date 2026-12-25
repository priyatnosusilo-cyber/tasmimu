<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/avatar.php';
require_once __DIR__ . '/inc/tingkat.php';
require_once __DIR__ . '/inc/antrean.php';
require_once __DIR__ . '/inc/adab.php';
require_once __DIR__ . '/inc/motivasi.php';
require_once __DIR__ . '/inc/dasbor.php';
require_once __DIR__ . '/inc/hafalan.php';

/**
 * Dashboard orang tua. Urutannya menjawab satu pertanyaan dulu: apa yang
 * perlu saya lakukan hari ini. Baru sesudah itu keadaan tiap anggota
 * keluarga, ayat yang macet, dan menu. Kutipan di paling bawah.
 */

$rumah = wajib_ortu();
$rid   = (int)$rumah['id'];
$admin = (int)$rumah['admin'] === 1;

$profil  = ringkasan_profil($rid);
$perlu   = perlu_perhatian($rumah, $profil);
// Hafalan per orang: komitmen dan terverifikasi, plus pengingat verifikasi ulang.
$sat   = satuan_kini();
$hafal = [];
foreach ($profil as $a) {
    $hafal[(int)$a['id']] = hafalan_ringkas((int)$a['id']);
    $hr = $hafal[(int)$a['id']];
    if ($hr['perlu_ulang']['juz'] > 0) {
        $perlu[] = ['jenis' => 'w', 'teks' => $a['nama'] . ': ' . angka_juz($hr['perlu_ulang']['juz'])
                    . ' juz terakhir diverifikasi lebih dari ' . VERIFIKASI_BERLAKU_BULAN . ' bulan lalu',
                    'link' => 'ortu_hafalan.php?profil=' . (int)$a['id']];
    }
    if ($hr['rawan_ayat'] >= 3) {
        $perlu[] = ['jenis' => 'w', 'teks' => $a['nama'] . ': ' . $hr['rawan_ayat'] . ' ayat dalam komitmen sering macet bulan ini, layak disimak ulang',
                    'link' => 'ortu_hafalan.php?profil=' . (int)$a['id']];
    }
}

$macet_bersama = ambil(
    "SELECT sr.nama_latin, a.nomor, COUNT(*) AS kali, COUNT(DISTINCT s.profil_id) AS orang
       FROM sesi_ayat sa
       JOIN sesi s   ON s.id = sa.sesi_id
       JOIN profil p ON p.id = s.profil_id
       JOIN ayat a   ON a.id = sa.ayat_id
       JOIN surah sr ON sr.id = a.surah_id
      WHERE p.rumah_id = ? AND sa.macet = 1 AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      GROUP BY sr.nama_latin, a.nomor
      ORDER BY kali DESC, orang DESC LIMIT 8",
    [$rid]
);

$menunggu  = $admin ? motivasi_menunggu($rid) : 0;
$suara_ada = count(suara_rumah($rid));
$m_ortu    = motivasi_hari('ortu', $rid);
$jml_kel   = $admin ? (int)(ambil1('SELECT COUNT(*) AS n FROM rumah WHERE admin = 0')['n'] ?? 0) : 0;

$jml_target = (int)(ambil1('SELECT COUNT(*) AS n FROM target WHERE rumah_id = ? AND aktif = 1', [(int)$rumah['id']])['n'] ?? 0);

$hari_nama = ['Ahad', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];

/** Ikon garis kecil untuk menu. */
function ikon_menu(string $nama): string
{
    $jalur = [
        'setelan' => '<circle cx="12" cy="12" r="3.2"/><path d="M12 2.8v2.4M12 18.8v2.4M4.2 7.5l2 1.2M17.8 15.3l2 1.2M4.2 16.5l2-1.2M17.8 8.7l2-1.2"/>',
        'keluarga'=> '<circle cx="8.5" cy="8" r="3"/><circle cx="16.5" cy="9.5" r="2.4"/><path d="M3 19c.6-3.2 2.8-5 5.5-5s4.9 1.8 5.5 5M14.5 14.6c2.6-.5 5.2.9 6 4.4"/>',
        'kutipan' => '<path d="M5 6h14v10H9l-4 3.5z"/><path d="M9 10h6M9 13h4"/>',
        'suara'   => '<rect x="9" y="3.5" width="6" height="10" rx="3"/><path d="M5.5 11a6.5 6.5 0 0 0 13 0M12 17.5v3"/>',
        'profil'  => '<circle cx="12" cy="8.5" r="3.5"/><path d="M5 20c.8-3.8 3.6-6 7-6s6.2 2.2 7 6"/>',
        'hafalan' => '<path d="M4.5 5.5c2.6-1 5.1-.8 7.5.8v13c-2.4-1.6-4.9-1.8-7.5-.8z"/><path d="M19.5 5.5c-2.6-1-5.1-.8-7.5.8v13c2.4-1.6 4.9-1.8 7.5-.8z"/><path d="M15 10.5l1.4 1.4 2.4-2.6"/>',
        'target'  => '<circle cx="12" cy="12" r="8.5"/><circle cx="12" cy="12" r="4.8"/><circle cx="12" cy="12" r="1.3"/>',
        'panduan' => '<path d="M5 4.5h9a3 3 0 0 1 3 3V20H8a3 3 0 0 1-3-3z"/><path d="M17 20h2V7"/><path d="M8.5 9h5M8.5 12.5h5"/>',
    ];
    return '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" '
         . 'stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . ($jalur[$nama] ?? '') . '</svg>';
}

kepala('Orang tua', null, $rumah['nama']);
?>
<div class="body dasbor">

  <section class="perlu" aria-labelledby="judul-perlu">
    <h2 id="judul-perlu">Perlu perhatian hari ini</h2>
    <?php if (!$perlu): ?>
      <p class="perlu-beres">Semua beres hari ini. Tidak ada ayat yang menunggu dan semua sudah murajaah.</p>
    <?php else: ?>
      <ul>
        <?php foreach ($perlu as $x): ?>
          <li class="perlu-<?= h($x['jenis']) ?>"><a href="<?= h($x['link']) ?>"><?= h($x['teks']) ?></a></li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <div class="sechead"><h2>Keluarga</h2><span>7 hari terakhir</span></div>
  <?php if (!$profil): ?>
    <div class="row"><div class="t" style="font-weight:400;color:var(--muted)">Belum ada profil.
      <a href="ortu_setelan.php#tambah">Tambah profil</a>.</div></div>
  <?php endif; ?>
  <div class="kartu-anak-daftar">
  <?php foreach ($profil as $a):
      $target = max(1, (int)$a['target_sesi']);
      $persen = min(100, (int)round((int)$a['hari_ini'] / $target * 100));
      $sejak  = hari_sejak($a['terakhir']); ?>
    <a class="kartu-anak" href="ortu_anak.php?id=<?= (int)$a['id'] ?>" style="--w:<?= h($a['warna']) ?>">
      <div class="ka-kepala">
        <span class="ka-ava"><?= avatar_svg((string)$a['avatar'], (int)$a['kulit'], 40, (string)$a['warna']) ?></span>
        <span class="ka-nama"><?= h($a['nama']) ?>
          <small><?= $sejak === null ? 'belum pernah murajaah'
                   : ($sejak === 0 ? 'murajaah hari ini' : ($sejak === 1 ? 'terakhir kemarin' : 'terakhir ' . $sejak . ' hari lalu')) ?></small></span>
        <span class="cincin kecil" style="--p:<?= $persen ?>;--w:<?= h($a['warna']) ?>" title="Sesi hari ini">
          <span><?= (int)$a['hari_ini'] ?><small>/<?= $target ?></small></span></span>
      </div>

      <?php $hr = $hafal[(int)$a['id']] ?? null; if ($hr && ($hr['k']['ayat'] > 0 || $hr['aktual']['ayat'] > 0)):
          $po = $hr['k']['ayat'] > 0 ? min(100, (int)round($hr['aktual_ortu']['ayat'] / $hr['k']['ayat'] * 100)) : 0;
          $pm = $hr['k']['ayat'] > 0 ? min(100 - $po, (int)round($hr['aktual_mandiri']['ayat'] / $hr['k']['ayat'] * 100)) : 0; ?>
      <div class="ka-hafalan">
        <span>Komitmen <b><?= angka_satuan($hr['k'], $sat) ?> <?= h(strtolower(SATUAN_HAFALAN[$sat]['nama'])) ?></b> <small><?= persen_satuan($hr['k'], $sat) ?></small></span>
        <span>aktual <b><?= angka_satuan($hr['aktual'], $sat) ?></b> <small><?= persen_satuan($hr['aktual'], $sat) ?></small><?php if ($hr['aktual_mandiri']['ayat'] > 0): ?>
          <small>(<?= angka_satuan($hr['aktual_mandiri'], $sat) ?> nilai sendiri)</small><?php endif; ?></span>
        <span class="ka-hbar" aria-hidden="true"><i style="width:<?= $po ?>%"></i><i class="m" style="width:<?= $pm ?>%"></i></span>
      </div>
      <?php endif; ?>

      <div class="ka-angka">
        <span><b><?= (int)$a['rentetan'] ?></b> hari beruntun</span>
        <span><b><?= (int)$a['sesi7'] ?></b> sesi</span>
        <span><b><?= $a['rasio7'] === null ? '-' : $a['rasio7'] . '%' ?></b> bantuan</span>
        <span><b><?= (int)$a['antre'] ?></b> ulang hari ini</span>
      </div>

      <div class="kotak30" role="img"
           aria-label="Kegiatan 30 hari: <?= (int)$a['aktif30'] ?> hari ada murajaah">
        <?php foreach ($a['kotak'] as $k):
            $lv = $k['n'] === 0 ? 0 : ($k['n'] === 1 ? 1 : ($k['n'] <= 3 ? 2 : 3));
            $hn = $hari_nama[(int)date('w', strtotime($k['tgl']))]; ?>
          <i class="k<?= $lv ?><?= $k['simak'] ? ' s' : '' ?>"
             title="<?= h($hn . ' ' . date('d M', strtotime($k['tgl']))) ?>: <?= $k['n'] ?> sesi<?= $k['simak'] ? ', disimak' : '' ?>"></i>
        <?php endforeach; ?>
      </div>
      <div class="kotak30-ket"><span>30 hari lalu</span><span><?= (int)$a['aktif30'] ?> hari aktif</span><span>hari ini</span></div>

      <?php if ($a['tingkat']): ?>
      <div class="ka-tingkat">
        <?php foreach (array_slice($a['tingkat'], 0, 3, true) as $juz => $t):
            $pk = peringkat_tingkat($t); ?>
          <span class="ka-juz">Juz <?= (int)$juz ?>
            <span class="tangga-mini" aria-hidden="true"><?php for ($i = 0; $i < count(URUT_TINGKAT); $i++): ?><i class="<?= $i <= $pk ? 'isi' : '' ?>"></i><?php endfor; ?></span>
            <?= h(nama_tingkat($t)) ?></span>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </a>
  <?php endforeach; ?>
  </div>
  <div class="btnrow" style="margin:6px 0 0"><a class="btn sm" href="ortu_setelan.php#tambah">+ Tambah profil</a></div>

  <div class="sechead"><h2>Ayat yang sering macet</h2><span>30 hari, sekeluarga</span></div>
  <?php if (!$macet_bersama): ?>
    <div class="row"><div class="t" style="font-weight:400;color:var(--muted)">Belum ada ayat yang tercatat macet.</div></div>
  <?php else: ?>
  <table class="tbl">
    <tr><th>Ayat</th><th>Macet</th><th>Orang</th></tr>
    <?php foreach ($macet_bersama as $m): ?>
      <tr><td><?= h($m['nama_latin']) ?> <?= (int)$m['nomor'] ?></td>
          <td class="n"><?= (int)$m['kali'] ?> kali</td>
          <td class="n"><?= (int)$m['orang'] ?></td></tr>
    <?php endforeach; ?>
  </table>
  <p class="hint">Kalau satu ayat macet pada beberapa orang sekaligus, biasanya bukan orangnya,
  tapi cara mengajarkannya yang perlu diubah.</p>
  <?php endif; ?>

  <nav class="menu-ikon" aria-label="Menu orang tua">
    <a href="ortu_hafalan.php"><?= ikon_menu('hafalan') ?><span>Hafalan</span></a>
    <a href="ortu_target.php"><?= ikon_menu('target') ?><span>Target hafalan</span>
      <?php if ($jml_target > 0): ?><em><?= $jml_target ?></em><?php endif; ?></a>
    <a href="ortu_setelan.php"><?= ikon_menu('setelan') ?><span>Setelan</span></a>
    <?php if ($admin): ?>
      <a href="ortu_keluarga.php"><?= ikon_menu('keluarga') ?><span>Pengguna</span><em><?= $jml_kel ?></em></a>
    <?php endif; ?>
    <a href="ortu_motivasi.php"><?= ikon_menu('kutipan') ?><span>Kutipan</span>
      <?php if ($menunggu > 0): ?><em class="perlu-tanda" title="<?= $menunggu ?> menunggu diperiksa"><?= $menunggu ?></em><?php endif; ?></a>
    <a href="ortu_suara.php"><?= ikon_menu('suara') ?><span>Suara adab</span>
      <?php if ($suara_ada < 5): ?><em class="perlu-tanda" title="<?= $suara_ada ?> dari 5 sudah direkam"><?= $suara_ada ?>/5</em><?php endif; ?></a>
    <a href="index.php"><?= ikon_menu('profil') ?><span>Ganti profil</span></a>
    <a href="panduan.php"><?= ikon_menu('panduan') ?><span>Panduan</span></a>
  </nav>

  <?php if ($menunggu > 0 || $suara_ada === 0): ?>
    <p class="hint">
      <?php if ($menunggu > 0): ?><?= $menunggu ?> kutipan hadits menunggu diperiksa sebelum tampil ke anak. <?php endif; ?>
      <?php if ($suara_ada === 0): ?>Suara adab belum direkam.<?php endif; ?>
    </p>
  <?php endif; ?>

  <p class="hint">Rasio bantuan mengukur keraguan yang diakui sendiri, bukan kebenaran bacaan.
  Yang membuktikan benar salahnya tetap simakan: pilih <b>Disimak</b> di layar murajaah.</p>

  <?php if ($m_ortu): ?>
    <div class="dasbor-kutipan"><?php motivasi_kartu($m_ortu); ?></div>
  <?php endif; ?>
</div>
<?php kaki();
