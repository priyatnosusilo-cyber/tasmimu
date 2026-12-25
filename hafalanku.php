<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/pilih_surah.php';
require_once __DIR__ . '/inc/hafalan.php';

// Halaman Hafalanku: komitmen dan aktual milik profil yang sedang masuk, dan
// penilaian sendiri (self assessment). Tidak perlu PIN: yang dicatat hanya
// penilaian diri sendiri, dan selalu ditulis terpisah dari simakan orang tua.
$p   = wajib_profil();
$pid = (int)$p['id'];
$rid = (int)$p['rumah']['id'];
$pesan = $galat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $aksi = (string)($_POST['aksi'] ?? '');
    if ($aksi === 'nilai') {
        $r = hafalan_rentang_isian((array)($_POST['v'] ?? []));
        $hasil = array_key_exists($_POST['hasil'] ?? '', HASIL_MANDIRI) ? $_POST['hasil'] : '';
        if (!$r || $hasil === '') {
            $galat = 'Pilih bagiannya dan bagaimana hafalanmu.';
        } else {
            jalan('INSERT INTO verifikasi (rumah_id, profil_id, penyimak_id, sumber, tanggal, hasil, catatan, jenis, juz_awal, juz_akhir,
                                           surah_id, ayat_awal, ayat_akhir, ayat_id_awal, ayat_id_akhir)
                   VALUES (?,?,?,?,CURDATE(),?,?,?,?,?,?,?,?,?,?)',
                  [$rid, $pid, $pid, 'mandiri', $hasil, mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 1000), $r['jenis'],
                   $r['juz_awal'], $r['juz_akhir'], $r['surah_id'], $r['ayat_awal'], $r['ayat_akhir'], $r['ayat_id_awal'], $r['ayat_id_akhir']]);
            $pesan = 'Penilaianmu untuk ' . hafalan_nama_rentang($r) . ' tersimpan: ' . HASIL_MANDIRI[$hasil] . '.';
        }
    } elseif ($aksi === 'hapus_verifikasi') {
        // Hanya penilaian sendiri yang boleh dihapus dari sini, bukan simakan orang tua.
        jalan("DELETE FROM verifikasi WHERE id = ? AND profil_id = ? AND sumber = 'mandiri'", [(int)($_POST['vid'] ?? 0), $pid]);
        $pesan = 'Penilaian dihapus.';
    }
}

satuan_kini();
$ring = hafalan_ringkas($pid);
$riwayat = hafalan_riwayat($pid);
$daftar_v = ambil(
    'SELECT v.*, s.nama_latin, pp.nama AS penyimak FROM verifikasi v LEFT JOIN surah s ON s.id = v.surah_id
       JOIN profil pp ON pp.id = v.penyimak_id
      WHERE v.profil_id = ? ORDER BY v.tanggal DESC, v.id DESC LIMIT 30', [$pid]);
$csrf = token_csrf();

kepala('Hafalanku', $p);
?>
<div class="body">
  <?php if ($pesan): ?><div class="kabar ok"><?= h($pesan) ?></div><?php endif; ?>
  <?php if ($galat): ?><div class="kabar bad"><?= h($galat) ?></div><?php endif; ?>

  <?php hafalan_panel($ring, $riwayat, 'Hafalanku', 'hafalanku.php'); ?>

  <div class="sechead"><h2>Komitmen</h2><span><?= $ring['komitmen'] ? 'per ' . h(date('d M Y', strtotime($ring['komitmen']['tanggal']))) : 'belum diisi orang tua' ?></span></div>
  <?php if ($ring['komitmen']): ?>
    <div class="pil-rentang">
      <?php foreach ($ring['komitmen']['rentang'] as $r): ?><span class="pill"><?= h(hafalan_nama_rentang($r)) ?></span><?php endforeach; ?>
    </div>
  <?php else: ?>
    <p class="hint">Komitmen hafalan diisi orang tua di menu Hafalan.</p>
  <?php endif; ?>

  <div class="sechead" id="nilai"><h2>Nilai hafalanku</h2><span>jujur saja, ini untuk dirimu</span></div>
  <form method="post" class="kotak-form-polos">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <input type="hidden" name="aksi" value="nilai">
    <div class="baris-r" data-awalan="v"></div>
    <div class="field" style="margin-top:10px"><span class="lbl">Bagaimana hafalanmu?</span>
      <div class="pilih-hasil" role="radiogroup" aria-label="Penilaian sendiri">
        <?php foreach (HASIL_MANDIRI as $k => $n): ?>
          <label class="h-<?= $k ?>"><input type="radio" name="hasil" value="<?= $k ?>" required><span><?= h($n) ?></span></label>
        <?php endforeach; ?>
      </div></div>
    <div class="field"><span class="lbl">Catatan (boleh kosong)</span>
      <textarea name="catatan" rows="2" maxlength="1000" placeholder="misal: sering tertukar di ayat 12"></textarea></div>
    <div class="btnrow"><button class="btn pri besar" type="submit">Simpan penilaian</button></div>
  </form>

  <div class="sechead"><h2>Riwayat</h2><span><?= count($daftar_v) ?></span></div>
  <?php if (!$daftar_v): ?><p class="hint">Belum ada simakan atau penilaian.</p><?php endif; ?>
  <?php hafalan_riwayat_v($daftar_v, $csrf, $pid, fn($v) => $v['sumber'] === 'mandiri'); ?>

  <p class="hint">Aktual = simakan orang tua ditambah penilaianmu sendiri, keduanya tetap ditulis terpisah.
  Penilaian berlaku <?= VERIFIKASI_BERLAKU_BULAN ?> bulan. Kalau satu bagian dinilai lagi, yang dipakai yang terbaru.</p>
  <div class="btnrow"><a class="btn sm" href="anak.php">Kembali ke beranda</a></div>
</div>

<template id="tpl-rentang">
  <div class="rentang-baris">
    <select data-n="jenis" aria-label="Jenis bagian"><option value="juz">Juz</option><option value="surah">Surah</option></select>
    <span class="rb-juz">
      <select data-n="juz_awal" aria-label="Dari juz"><?php for ($j = 1; $j <= 30; $j++): ?><option value="<?= $j ?>"<?= $j === 30 ? ' selected' : '' ?>><?= $j ?></option><?php endfor; ?></select>
      <span>sampai</span>
      <select data-n="juz_akhir" aria-label="Sampai juz"><?php for ($j = 1; $j <= 30; $j++): ?><option value="<?= $j ?>"<?= $j === 30 ? ' selected' : '' ?>><?= $j ?></option><?php endfor; ?></select>
    </span>
    <span class="rb-surah" hidden>
      <select data-n="surah" aria-label="Surah"><?php opsi_surah(78); ?></select>
      <input type="number" data-n="awal" min="1" value="1" aria-label="Ayat awal">
      <span>sampai</span>
      <input type="number" data-n="akhir" min="1" value="40" aria-label="Ayat akhir">
    </span>
  </div>
</template>
<script>
(function () {
  var JML = <?= json_encode(array_column(ambil('SELECT id, jumlah_ayat FROM surah'), 'jumlah_ayat', 'id')) ?>;
  var el = document.getElementById('tpl-rentang').content.firstElementChild.cloneNode(true);
  el.querySelectorAll('[data-n]').forEach(function (x) { x.name = 'v[' + x.dataset.n + ']'; });
  function ganti() {
    var surah = el.querySelector('[data-n=jenis]').value === 'surah';
    el.querySelector('.rb-juz').hidden = surah;
    el.querySelector('.rb-surah').hidden = !surah;
  }
  el.querySelector('[data-n=jenis]').addEventListener('change', ganti);
  el.querySelector('[data-n=juz_awal]').addEventListener('change', function () {
    var b = el.querySelector('[data-n=juz_akhir]');
    if (Number(b.value) < Number(this.value)) b.value = this.value;
  });
  el.querySelector('[data-n=surah]').addEventListener('change', function () {
    var n = Number(JML[this.value] || 1);
    el.querySelector('[data-n=awal]').value = 1;
    el.querySelector('[data-n=akhir]').value = n;
  });
  ganti();
  document.querySelector('.baris-r[data-awalan=v]').appendChild(el);
})();
</script>
<?php kaki();
