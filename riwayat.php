<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/motivasi.php';
require_once __DIR__ . '/inc/tingkat.php';

// Dipakai dua pihak: anak melihat riwayatnya sendiri, orang tua melihat
// riwayat anaknya lewat ?anak=N setelah PIN terbuka.
$minta = (int)($_GET['anak'] ?? 0);
if ($minta > 0) {
    $rumah = wajib_ortu();
    $a = ambil1("SELECT * FROM profil WHERE id = ? AND rumah_id = ?",
                [$minta, (int)$rumah['id']]);
    if (!$a) { http_response_code(404); exit('Profil tidak ditemukan.'); }
    $pid = $minta; $punya_sendiri = false; $judul = 'Riwayat ' . $a['nama']; $profil = null;
} else {
    $p = wajib_profil();
    $pid = (int)$p['id']; $punya_sendiri = true; $judul = 'Riwayat murajaah'; $profil = $p;
}

$hal   = max(1, (int)($_GET['hal'] ?? 1));
$per   = 20;
$lewat = ($hal - 1) * $per;
$f_surah = (int)($_GET['surah'] ?? 0);
$f_asal  = in_array($_GET['asal'] ?? '', ['bebas','target','antrean'], true) ? $_GET['asal'] : '';

$syarat = ["s.profil_id = ?", "s.status = 'selesai'"];
$arg = [$pid];
if ($f_surah) { $syarat[] = 's.surah_id = ?'; $arg[] = $f_surah; }
if ($f_asal)  { $syarat[] = 's.asal = ?';     $arg[] = $f_asal; }
$where = implode(' AND ', $syarat);

$jumlah = (int)(ambil1("SELECT COUNT(*) AS n FROM sesi s WHERE $where", $arg)['n'] ?? 0);
$sesi = ambil(
    "SELECT s.*, sr.nama_latin,
            (SELECT COUNT(*) FROM sesi_ayat x WHERE x.sesi_id = s.id AND x.macet = 1) AS macet,
            (SELECT COUNT(*) FROM bukti b WHERE b.sesi_id = s.id) AS rekaman,
            (SELECT COUNT(*) FROM kesalahan_simakan k JOIN simakan m ON m.id = k.simakan_id
              WHERE m.sesi_id = s.id) AS n_salah,
            (SELECT nama FROM profil py WHERE py.id = s.penyimak_id) AS penyimak
       FROM sesi s JOIN surah sr ON sr.id = s.surah_id
      WHERE $where ORDER BY s.selesai DESC LIMIT $per OFFSET $lewat", $arg);
$rekap = ambil1(
    "SELECT COUNT(*) AS sesi, COALESCE(SUM(jumlah_kata),0) AS kata,
            COALESCE(SUM(jumlah_bantuan),0) AS bantuan, COALESCE(SUM(detik),0) AS detik
       FROM sesi s WHERE $where", $arg) ?: ['sesi'=>0,'kata'=>0,'bantuan'=>0,'detik'=>0];
$rasio = (int)$rekap['kata'] > 0 ? round((int)$rekap['bantuan'] / (int)$rekap['kata'] * 100) : 0;
$surah_dipakai = ambil(
    "SELECT DISTINCT s.surah_id, sr.nama_latin FROM sesi s JOIN surah sr ON sr.id = s.surah_id
      WHERE s.profil_id = ? AND s.status = 'selesai' ORDER BY s.surah_id", [$pid]);

$rumah_ini = rumah_kini();
$m_pekan = $rumah_ini ? motivasi_hari('pekan', (int)$rumah_ini['id']) : null;

kepala($judul, $profil, $jumlah . ' sesi selesai');
?>
<div class="stats">
  <div class="stat"><span class="lbl">Sesi</span><div class="val"><?= (int)$rekap['sesi'] ?></div><div class="sub">Sesuai saringan</div></div>
  <div class="stat"><span class="lbl">Rasio bantuan</span><div class="val"><?= $rasio ?><small>%</small></div>
    <div class="sub"><?= (int)$rekap['bantuan'] ?> dari <?= (int)$rekap['kata'] ?> kata</div></div>
  <div class="stat"><span class="lbl">Total waktu</span><div class="val"><?= round(((int)$rekap['detik'])/60) ?><small> mnt</small></div><div class="sub">Seluruh sesi</div></div>
  <div class="stat"><span class="lbl">Halaman</span><div class="val"><?= $hal ?></div><div class="sub">dari <?= max(1,(int)ceil($jumlah/$per)) ?></div></div>
</div>

<div class="body">
<?php motivasi_kartu($m_pekan, 'tenang'); ?>
  <form method="get">
    <?php if (!$punya_sendiri): ?><input type="hidden" name="anak" value="<?= $pid ?>"><?php endif; ?>
    <div class="btnrow">
      <div class="field" style="flex:2 1 160px;margin:0"><span class="lbl">Surah</span>
        <select name="surah"><option value="0">Semua surah</option>
          <?php foreach ($surah_dipakai as $x): ?>
            <option value="<?= (int)$x['surah_id'] ?>"<?= (int)$x['surah_id']===$f_surah?' selected':'' ?>><?= h($x['nama_latin']) ?></option>
          <?php endforeach; ?></select></div>
      <div class="field" style="flex:1 1 130px;margin:0"><span class="lbl">Asal</span>
        <select name="asal"><option value="">Semua</option>
          <?php foreach (['bebas'=>'Bebas','target'=>'Target','antrean'=>'Antrean'] as $k=>$v): ?>
            <option value="<?= $k ?>"<?= $k===$f_asal?' selected':'' ?>><?= $v ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="btnrow"><button class="btn sm pri" type="submit">Saring</button>
      <a class="btn sm" href="<?= $punya_sendiri ? 'anak.php' : 'ortu_anak.php?id=' . $pid ?>">Kembali</a></div>
  </form>

  <div class="sechead"><h2>Daftar sesi</h2><span><?= $jumlah ?> sesi</span></div>
  <?php if (!$sesi): ?>
    <div class="row"><div class="t" style="font-weight:400;color:var(--muted)">Belum ada sesi yang cocok.</div></div>
  <?php else: foreach ($sesi as $s):
      $r = (int)$s['jumlah_kata'] > 0 ? round((int)$s['jumlah_bantuan']/(int)$s['jumlah_kata']*100) : 0; ?>
    <div class="row">
      <div class="t">
        <a href="sesi.php?id=<?= (int)$s['id'] ?><?= $punya_sendiri ? '' : '&anak=' . $pid ?>"><?= h($s['nama_latin']) ?> <?= (int)$s['ayat_awal'] ?> sampai <?= (int)$s['ayat_akhir'] ?></a>
        <span class="pill<?= $r > 15 ? ' w' : ($r === 0 ? ' g' : '') ?>"><?= $r ?>%</span>
        <?php if ((int)$s['macet'] > 0): ?><span class="pill w"><?= (int)$s['macet'] ?> macet</span><?php endif; ?>
        <?php if ((int)$s['laju_wajar'] === 0): ?><span class="pill w">terlalu cepat</span><?php endif; ?>
        <?php if ((int)$s['rekaman'] > 0): ?><span class="pill">rekaman</span><?php endif; ?>
        <?php if (($s['mode'] ?? '') === 'simak'): ?><span class="pill g">disimak <?= h((string)$s['penyimak']) ?>, <?= (int)$s['n_salah'] ?> kesalahan</span><?php endif; ?>
      </div>
      <div class="m"><?= h(date('d M Y H:i', strtotime($s['mulai']))) ?>
        <?php $ta = (int)($s['tingkat_awal'] ?? $s['tingkat']); $tt = (int)$s['tingkat'];
              $tr = (int)($s['tingkat_terendah'] ?? $tt);
              $tk = 'tingkat ' . nama_tingkat($ta);
              if ($tt !== $ta || $tr !== $ta) {
                  $tk .= ', pindah ke ' . nama_tingkat($tt);
                  if (peringkat_tingkat($tr) < peringkat_tingkat(tingkat_termudah($ta, $tt))) {
                      $tk .= ' (sempat ' . nama_tingkat($tr) . ')';
                  }
              } ?>
        · <?= h($tk) ?>
        · <?= h($s['asal']) ?> · <?= round(((int)$s['detik'])/60) ?> mnt</div>
    </div>
  <?php endforeach; endif; ?>

  <?php $maks = max(1,(int)ceil($jumlah/$per)); if ($maks > 1):
    $dasar = 'riwayat.php?' . http_build_query(array_filter([
      'anak' => $punya_sendiri ? null : $pid, 'surah' => $f_surah ?: null, 'asal' => $f_asal ?: null]));
    $sb = str_contains($dasar, '=') ? '&' : ''; ?>
  <div class="btnrow">
    <?php if ($hal > 1): ?><a class="btn sm" href="<?= h($dasar.$sb.'hal='.($hal-1)) ?>">Sebelumnya</a><?php endif; ?>
    <?php if ($hal < $maks): ?><a class="btn sm pri" href="<?= h($dasar.$sb.'hal='.($hal+1)) ?>">Berikutnya</a><?php endif; ?>
  </div>
  <?php endif; ?>
</div>
<?php kaki();
