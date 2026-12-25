<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/simak.php';
require_once __DIR__ . '/inc/tingkat.php';

$id    = (int)($_GET['id'] ?? 0);
$minta = (int)($_GET['anak'] ?? 0);

if ($minta > 0) {
    $rumah = wajib_ortu();
    $pid = $minta; $punya_sendiri = false; $profil = null;
    $cek = ambil1("SELECT id FROM profil WHERE id = ? AND rumah_id = ?",
                  [$pid, (int)$rumah['id']]);
    if (!$cek) { http_response_code(404); exit('Profil tidak ditemukan.'); }
} else {
    $p = wajib_profil();
    $pid = (int)$p['id']; $punya_sendiri = true; $profil = $p;
}

$s = ambil1(
    'SELECT s.*, sr.nama_latin, pr.nama AS anak_nama
       FROM sesi s JOIN surah sr ON sr.id = s.surah_id JOIN profil pr ON pr.id = s.profil_id
      WHERE s.id = ? AND s.profil_id = ?',
    [$id, $pid]
);
if (!$s) { http_response_code(404); exit('Sesi tidak ditemukan.'); }

$rinci = ambil(
    'SELECT sa.*, a.nomor, a.jumlah_kata FROM sesi_ayat sa JOIN ayat a ON a.id = sa.ayat_id
      WHERE sa.sesi_id = ? ORDER BY a.nomor', [$id]);
$kata_dibuka = ambil(
    'SELECT a.nomor, k.teks FROM bantuan b JOIN kata k ON k.id = b.kata_id
       JOIN ayat a ON a.id = b.ayat_id WHERE b.sesi_id = ? ORDER BY a.nomor, k.urutan', [$id]);
$per_ayat = [];
foreach ($kata_dibuka as $k) { $per_ayat[(int)$k['nomor']][] = $k['teks']; }
$bukti = ambil('SELECT * FROM bukti WHERE sesi_id = ? ORDER BY id', [$id]);

$rasio = (int)$s['jumlah_kata'] > 0 ? round((int)$s['jumlah_bantuan']/(int)$s['jumlah_kata']*100) : 0;
$menit = max(0, (int)round(((int)$s['detik'])/60));
$rasa  = ['lancar' => 0, 'ragu' => 0, 'ulangi' => 0];
foreach ($rinci as $r) { if ($r['aku_rasa'] && isset($rasa[$r['aku_rasa']])) { $rasa[$r['aku_rasa']]++; } }

kepala('Rincian sesi', $profil, $s['anak_nama']);
?>
<div class="datebar" style="border-top:0">
  <?= h($s['nama_latin']) ?> <?= (int)$s['ayat_awal'] ?> sampai <?= (int)$s['ayat_akhir'] ?>
  — <?= h(date('d M Y H:i', strtotime($s['mulai']))) ?>
</div>
<div class="stats">
  <div class="stat"><span class="lbl">Rasio bantuan</span><div class="val"><?= $rasio ?><small>%</small></div>
    <div class="sub"><?= (int)$s['jumlah_bantuan'] ?> dari <?= (int)$s['jumlah_kata'] ?> kata</div></div>
  <div class="stat"><span class="lbl">Lama sesi</span><div class="val"><?= $menit ?><small> mnt</small></div>
    <div class="sub"><?= h($s['asal']) ?><?= (int)$s['laju_wajar'] === 0 ? ' · terlalu cepat' : '' ?></div></div>
  <div class="stat"><span class="lbl">Tingkat</span><div class="val"><?= h(nama_tingkat((int)$s['tingkat'])) ?></div>
    <div class="sub"><?= peringkat_tingkat((int)$s['tingkat']) + 1 ?> dari <?= count(URUT_TINGKAT) ?></div></div>
  <?php $sm = ringkas_simak($s); ?>
  <div class="stat"><span class="lbl"><?= $sm ? 'Disimak' : 'Ayat lancar' ?></span>
    <div class="val"><?= $sm ? count($sm['salah']) . '<small> salah</small>' : $rasa['lancar'] . '<small>/' . count($rinci) . '</small>' ?></div>
    <div class="sub"><?= $sm ? 'oleh ' . h($sm['penyimak']) : 'menurut anak sendiri' ?></div></div>
</div>

<div class="body">
  <?php if ((int)$s['laju_wajar'] === 0): ?>
    <div class="kabar">Sesi ini lajunya di bawah ambang wajar, jadi tidak dihitung sebagai bukti
    lancar dan tidak menaikkan tingkat. Mungkin anak menekan tombol tanpa membaca, atau memang
    sudah sangat hafal. Simakan langsung yang bisa memastikan.</div>
  <?php endif; ?>

  <div class="sechead"><h2>Per ayat</h2><span><?= count($rinci) ?> ayat</span></div>
  <table class="tbl">
    <tr><th>Ayat</th><th>Kata dibuka</th><th>Waktu</th><th>Kata anak</th></tr>
    <?php foreach ($rinci as $r): ?>
      <tr>
        <td><?= (int)$r['nomor'] ?></td>
        <td class="n"><?= (int)$r['jumlah_bantuan'] ?> dari <?= (int)$r['jumlah_kata'] ?></td>
        <td class="n"><?= (int)$r['detik_terukur'] === 1 ? (int)$r['detik'] . ' dtk' : '-' ?></td>
        <td><?php if ($r['aku_rasa'] === 'lancar'): ?><span class="pill g">lancar</span>
            <?php elseif ($r['aku_rasa'] === 'ragu'): ?><span class="pill w">ragu</span>
            <?php elseif ($r['aku_rasa'] === 'ulangi'): ?><span class="pill w">ulangi</span>
            <?php else: ?><span class="pill">tidak dijawab</span><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
  </table>
  <p class="hint">Kolom waktu hanya terisi kalau anak menekan salah satu tombol jawaban, karena
  dari situlah batas antar ayat diketahui. Yang kosong berarti ayat itu dilewati tanpa dijawab.</p>

  <?php if ($per_ayat): ?>
  <div class="sechead"><h2>Kata yang dibuka</h2><span>letak macetnya</span></div>
  <?php foreach ($per_ayat as $nomor => $daftar): ?>
    <div class="row">
      <div class="t">Ayat <?= (int)$nomor ?> <span class="pill w"><?= count($daftar) ?> kata</span></div>
      <div class="ar" style="font-size:20px;line-height:1.9;direction:rtl;text-align:right;margin-top:6px">
        <?= h(implode('  ', $daftar)) ?></div>
    </div>
  <?php endforeach; endif; ?>

  <div class="sechead"><h2>Bukti suara</h2><span><?= count($bukti) ?> rekaman</span></div>
  <?php if (!$bukti): ?>
    <div class="row"><div class="t" style="font-weight:400;color:var(--muted)">Tidak ada rekaman untuk sesi ini.</div>
      <div class="m">Rekaman hanya diambil kalau orang tua menyalakannya di setelan</div></div>
  <?php else: foreach ($bukti as $b): ?>
    <div class="row">
      <div class="t"><?= (int)$b['detik'] ?> detik <span class="pill"><?= round(((int)$b['ukuran'])/1024) ?> KB</span></div>
      <div class="m">Direkam <?= h(date('d M Y H:i', strtotime($b['dibuat']))) ?>
        · dihapus otomatis <?= h(date('d M Y', strtotime($b['kedaluwarsa']))) ?></div>
      <audio controls preload="none" style="width:100%;margin-top:8px" src="api/bukti.php?id=<?= (int)$b['id'] ?>"></audio>
    </div>
  <?php endforeach; endif; ?>

  <div class="btnrow">
    <a class="btn sm" href="riwayat.php<?= $punya_sendiri ? '' : '?anak=' . $pid ?>">Kembali ke riwayat</a>
  </div>
</div>
<?php kaki();
