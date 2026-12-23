<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/avatar.php';
require_once __DIR__ . '/inc/tingkat.php';
require_once __DIR__ . '/inc/antrean.php';
require_once __DIR__ . '/inc/adab.php';
require_once __DIR__ . '/inc/motivasi.php';

$rumah = wajib_ortu();
$rid   = (int)$rumah['id'];

$anak = ambil(
    "SELECT p.id, p.nama, p.avatar, p.warna, p.target_sesi,
            (SELECT COUNT(*) FROM sesi s WHERE s.profil_id = p.id AND s.status = 'selesai'
              AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 7 DAY))                      AS sesi7,
            (SELECT COALESCE(SUM(s.jumlah_kata),0) FROM sesi s WHERE s.profil_id = p.id
              AND s.status = 'selesai' AND s.laju_wajar = 1
              AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 7 DAY))                      AS kata7,
            (SELECT COALESCE(SUM(s.jumlah_bantuan),0) FROM sesi s WHERE s.profil_id = p.id
              AND s.status = 'selesai' AND s.laju_wajar = 1
              AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 7 DAY))                      AS bantuan7,
            (SELECT COUNT(*) FROM sesi s WHERE s.profil_id = p.id AND s.status = 'selesai'
              AND s.laju_wajar = 0
              AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 7 DAY))                      AS cepat7,
            (SELECT COUNT(*) FROM antrean_ulang q WHERE q.profil_id = p.id
              AND q.jatuh_tempo <= CURDATE())                                          AS antre,
            (SELECT MAX(s.selesai) FROM sesi s WHERE s.profil_id = p.id AND s.status = 'selesai') AS terakhir,
            p.kulit
       FROM profil p
      WHERE p.rumah_id = ? AND p.aktif = 1
      ORDER BY p.jenis = 'ortu', p.urutan, p.nama",
    [$rid]
);

$macet_bersama = ambil(
    "SELECT sr.nama_latin, a.nomor, COUNT(DISTINCT s.profil_id) AS anak,
            ROUND(AVG(sa.jumlah_bantuan),1) AS rata
       FROM sesi_ayat sa
       JOIN sesi s   ON s.id = sa.sesi_id
       JOIN profil p ON p.id = s.profil_id
       JOIN ayat a   ON a.id = sa.ayat_id
       JOIN surah sr ON sr.id = a.surah_id
      WHERE p.rumah_id = ? AND sa.macet = 1 AND s.mulai >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
      GROUP BY sr.nama_latin, a.nomor
      ORDER BY anak DESC, rata DESC LIMIT 8",
    [$rid]
);

$menunggu  = (int)$rumah['admin'] === 1 ? motivasi_menunggu($rid) : 0;
$m_ortu    = motivasi_hari('ortu', $rid);
$suara_ada = count(suara_rumah($rid));

kepala('Orang tua', null, $rumah['nama']);
?>
<div class="body">
  <div class="btnrow">
    <a class="btn pri sm" href="ortu_setelan.php">Setelan dan profil</a>
    <?php if ((int)$rumah['admin'] === 1):
      $jml_kel = (int)(ambil1('SELECT COUNT(*) AS n FROM rumah WHERE admin = 0')['n'] ?? 0); ?>
    <a class="btn sm" href="ortu_keluarga.php">Pengguna dan keluarga (<?= $jml_kel ?>)</a>
    <?php endif; ?>
    <a class="btn sm" href="ortu_motivasi.php">Kutipan<?= $menunggu > 0 ? ' (' . $menunggu . ')' : '' ?></a>
    <a class="btn sm" href="ortu_suara.php">Suara adab<?= $suara_ada < 5 ? ' (' . $suara_ada . '/5)' : '' ?></a>
    <a class="btn sm" href="index.php">Ganti profil</a>
  </div>

  <?php if ($menunggu > 0): ?>
    <div class="kabar"><b><?= $menunggu ?> kutipan hadits menunggu diperiksa.</b>
    Nomor dan lafalnya tidak ditulis dari ingatan, jadi belum satu pun yang sampai ke layar anak.
    <a href="ortu_motivasi.php">Periksa sekarang</a>.</div>
  <?php endif; ?>

  <?php if ($suara_ada === 0): ?>
    <div class="kabar">Suara adab belum direkam. Lima rekaman pendek, suara Anda sendiri, sekali
    saja lalu dipakai seterusnya. <a href="ortu_suara.php">Rekam sekarang</a>.</div>
  <?php endif; ?>

  <?php motivasi_kartu($m_ortu); ?>

  <div class="sechead"><h2>Murajaah keluarga</h2><span>7 hari terakhir</span></div>
  <div class="btnrow" style="margin:0 0 8px"><a class="btn pri sm" href="ortu_setelan.php#tambah">+ Tambah anak</a></div>
  <?php if (!$anak): ?>
    <div class="row"><div class="t" style="font-weight:400;color:var(--muted)">Belum ada profil.
      Ketuk Tambah anak di atas.</div></div>
  <?php else: foreach ($anak as $a):
      $r = (int)$a['kata7'] > 0 ? round((int)$a['bantuan7'] / (int)$a['kata7'] * 100) : null;
      $diam = $a['terakhir'] === null || strtotime($a['terakhir']) < strtotime('-3 days'); ?>
    <a class="kartu-aksi" href="ortu_anak.php?id=<?= (int)$a['id'] ?>">
      <span class="kartu-aksi-ikon"><?= avatar_svg((string)$a['avatar'], (int)$a['kulit'], 38, (string)$a['warna']) ?></span>
      <span style="flex:1">
        <span class="t"><?= h($a['nama']) ?>
          <?php if ($diam): ?><span class="pill w">belum setor</span>
          <?php elseif ((int)$a['antre'] > 0): ?><span class="pill w"><?= (int)$a['antre'] ?> antre</span>
          <?php elseif ($r !== null && $r <= 5): ?><span class="pill g">lancar</span><?php endif; ?>
          <?php if ((int)$a['cepat7'] > 0): ?><span class="pill w"><?= (int)$a['cepat7'] ?> sesi terlalu cepat</span><?php endif; ?>
        </span>
        <span class="m"><?= (int)$a['sesi7'] ?> sesi
          · rasio <?= $r === null ? '-' : $r . '%' ?>
          · <?= $a['terakhir'] ? 'terakhir ' . h(date('d M', strtotime($a['terakhir']))) : 'belum pernah' ?></span>
      </span>
    </a>
  <?php endforeach; endif; ?>

  <div class="sechead"><h2>Ayat yang macet</h2><span>30 hari, sekeluarga</span></div>
  <?php if (!$macet_bersama): ?>
    <div class="row"><div class="t" style="font-weight:400;color:var(--muted)">Belum ada ayat yang tercatat macet.</div></div>
  <?php else: ?>
  <table class="tbl">
    <tr><th>Ayat</th><th>Profil</th><th>Rata kata dibuka</th></tr>
    <?php foreach ($macet_bersama as $m): ?>
      <tr><td><?= h($m['nama_latin']) ?> <?= (int)$m['nomor'] ?></td>
          <td class="n"><?= (int)$m['anak'] ?></td>
          <td class="n"><?= $m['rata'] ?></td></tr>
    <?php endforeach; ?>
  </table>
  <p class="hint">Kalau satu ayat macet pada beberapa anak sekaligus, biasanya bukan anaknya,
  tapi cara mengajarkannya yang perlu diubah.</p>
  <?php endif; ?>

  <div class="kabar" style="margin-top:18px">
    Rasio bantuan mengukur keraguan yang diakui anak sendiri, bukan kebenaran bacaan.
    Yang membuktikan benar salahnya tetap simakan Anda. Sesi yang lajunya tidak wajar
    ditandai dan tidak ikut menaikkan tingkat.
  </div>
  <p class="hint" style="text-align:center;margin-top:16px"><a href="panduan.php">Baca panduan TasmiMu</a></p>
</div>
<?php kaki();
