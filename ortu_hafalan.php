<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/pilih_surah.php';
require_once __DIR__ . '/inc/hafalan.php';

$rumah = wajib_ortu();
$rid   = (int)$rumah['id'];
$semua = daftar_profil($rid);
$ids   = array_map(fn($a) => (int)$a['id'], $semua);
$ortu  = daftar_profil($rid, 'ortu');
$pid   = (int)($_GET['profil'] ?? ($_POST['profil'] ?? ($semua[0]['id'] ?? 0)));
if (!in_array($pid, $ids, true)) {
    $pid = (int)($semua[0]['id'] ?? 0);
}
$pesan = $galat = '';

/** Rentang dari isian berganda rentang[n][...] */
function rentang_dari_post(): array
{
    $out = [];
    foreach ((array)($_POST['rentang'] ?? []) as $r) {
        if (!is_array($r) || ($r['jenis'] ?? '') === '') {
            continue;
        }
        $x = hafalan_rentang_isian($r);
        if ($x) {
            $out[] = $x;
        }
    }
    return $out;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $aksi = (string)($_POST['aksi'] ?? '');
    $tgl  = (string)($_POST['tanggal'] ?? '');
    $tgl  = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl) && $tgl <= date('Y-m-d') ? $tgl : date('Y-m-d');

    if ($aksi === 'komitmen') {
        $rentang = rentang_dari_post();
        $ukur = hafalan_ukur(hafalan_himpunan(array_map(fn($r) => [$r['ayat_id_awal'], $r['ayat_id_akhir']], $rentang)));
        db()->beginTransaction();
        jalan('INSERT INTO komitmen (rumah_id, profil_id, tanggal, catatan, halaman, juz) VALUES (?,?,?,?,?,?)',
              [$rid, $pid, $tgl, mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 500), $ukur['halaman'], $ukur['juz']]);
        $kid = (int)db()->lastInsertId();
        foreach ($rentang as $r) {
            jalan('INSERT INTO komitmen_rentang (komitmen_id, jenis, juz_awal, juz_akhir, surah_id, ayat_awal, ayat_akhir, ayat_id_awal, ayat_id_akhir)
                   VALUES (?,?,?,?,?,?,?,?,?)',
                  [$kid, $r['jenis'], $r['juz_awal'], $r['juz_akhir'], $r['surah_id'], $r['ayat_awal'], $r['ayat_akhir'], $r['ayat_id_awal'], $r['ayat_id_akhir']]);
        }
        db()->commit();
        $pesan = 'Komitmen diperbarui: ' . angka_juz($ukur['juz']) . ' juz (' . angka_hal($ukur['halaman']) . ' halaman).';
    } elseif ($aksi === 'verifikasi') {
        $r = hafalan_rentang_isian((array)($_POST['v'] ?? []));
        $hasil = array_key_exists($_POST['hasil'] ?? '', HASIL_VERIFIKASI) ? $_POST['hasil'] : '';
        $peny = (int)($_POST['penyimak'] ?? 0);
        if (!$r || $hasil === '' || !in_array($peny, array_map(fn($o) => (int)$o['id'], $ortu), true)) {
            $galat = 'Lengkapi bagian yang diuji, hasil, dan penyimaknya.';
        } else {
            jalan('INSERT INTO verifikasi (rumah_id, profil_id, penyimak_id, tanggal, hasil, catatan, jenis, juz_awal, juz_akhir,
                                           surah_id, ayat_awal, ayat_akhir, ayat_id_awal, ayat_id_akhir)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
                  [$rid, $pid, $peny, $tgl, $hasil, mb_substr(trim((string)($_POST['catatan'] ?? '')), 0, 1000), $r['jenis'],
                   $r['juz_awal'], $r['juz_akhir'], $r['surah_id'], $r['ayat_awal'], $r['ayat_akhir'], $r['ayat_id_awal'], $r['ayat_id_akhir']]);
            $pesan = 'Verifikasi ' . hafalan_nama_rentang($r) . ' tercatat: ' . HASIL_VERIFIKASI[$hasil] . '.';
        }
    } elseif ($aksi === 'hapus_verifikasi') {
        jalan('DELETE FROM verifikasi WHERE id = ? AND profil_id = ? AND rumah_id = ?', [(int)($_POST['vid'] ?? 0), $pid, $rid]);
        $pesan = 'Catatan verifikasi dihapus.';
    }
}

$profil = null;
foreach ($semua as $a) {
    if ((int)$a['id'] === $pid) {
        $profil = $a;
    }
}
$ring = $pid ? hafalan_ringkas($pid) : null;
$riwayat = $pid ? hafalan_riwayat($pid) : [];
$daftar_v = $pid ? ambil(
    'SELECT v.*, s.nama_latin, p.nama AS penyimak FROM verifikasi v LEFT JOIN surah s ON s.id = v.surah_id
       JOIN profil p ON p.id = v.penyimak_id
      WHERE v.profil_id = ? ORDER BY v.tanggal DESC, v.id DESC LIMIT 30', [$pid]) : [];
$daftar_k = $pid ? ambil('SELECT * FROM komitmen WHERE profil_id = ? ORDER BY tanggal DESC, id DESC LIMIT 12', [$pid]) : [];
$batas_lama = date('Y-m-d', strtotime('-' . VERIFIKASI_BERLAKU_BULAN . ' months'));
$isi_awal = $ring && $ring['komitmen'] ? $ring['komitmen']['rentang'] : [];
$csrf = token_csrf();

kepala('Hafalan', null, $rumah['nama']);
?>
<div class="body">
  <?php if ($pesan): ?><div class="ok"><?= h($pesan) ?></div><?php endif; ?>
  <?php if ($galat): ?><div class="err"><?= h($galat) ?></div><?php endif; ?>

  <nav class="pilih-orang" aria-label="Pilih orang">
    <?php foreach ($semua as $a): ?>
      <a href="ortu_hafalan.php?profil=<?= (int)$a['id'] ?>"<?= (int)$a['id'] === $pid ? ' aria-current="page"' : '' ?>><?= h($a['nama']) ?></a>
    <?php endforeach; ?>
  </nav>

  <?php if ($profil && $ring): ?>
  <section class="hafalan-ringkas" aria-label="Ringkasan hafalan <?= h($profil['nama']) ?>">
    <div class="hr-angka">
      <div><b><?= angka_juz($ring['k']['juz']) ?></b><span>juz komitmen</span><small><?= angka_hal($ring['k']['halaman']) ?> halaman</small></div>
      <div class="v"><b><?= angka_juz($ring['terverifikasi']['juz']) ?></b><span>juz terverifikasi</span><small><?= angka_hal($ring['terverifikasi']['halaman']) ?> halaman</small></div>
    </div>
    <?= hafalan_grafik($riwayat) ?>
    <p class="gh-legenda"><i class="gh-lk"></i>komitmen <i class="gh-lv"></i>terverifikasi, dalam juz, akhir tiap bulan</p>
    <ul class="hr-rinci">
      <?php if ($ring['belum_diuji']['juz'] > 0): ?><li>Belum diverifikasi: <b><?= angka_juz($ring['belum_diuji']['juz']) ?> juz</b> dari komitmen</li><?php endif; ?>
      <?php if ($ring['perlu_ulang']['juz'] > 0): ?><li class="w">Perlu diverifikasi ulang (lebih dari <?= VERIFIKASI_BERLAKU_BULAN ?> bulan): <b><?= angka_juz($ring['perlu_ulang']['juz']) ?> juz</b></li><?php endif; ?>
      <?php if ($ring['belum_lulus']['juz'] > 0): ?><li class="w">Belum lulus di verifikasi terakhir: <b><?= angka_juz($ring['belum_lulus']['juz']) ?> juz</b></li><?php endif; ?>
      <?php if ($ring['rawan_ayat'] > 0): ?><li class="w">Rawan lupa: <b><?= $ring['rawan_ayat'] ?> ayat</b> dalam komitmen macet 2 kali atau lebih bulan ini</li><?php endif; ?>
    </ul>
  </section>

  <div class="sechead"><h2>Komitmen sekarang</h2>
    <span><?= $ring['komitmen'] ? 'sejak ' . h(date('d M Y', strtotime($ring['komitmen']['tanggal']))) : 'belum ada' ?></span></div>
  <?php if ($ring['komitmen']): ?>
    <div class="pil-rentang">
      <?php foreach ($ring['komitmen']['rentang'] as $r): ?><span class="pill"><?= h(hafalan_nama_rentang($r)) ?></span><?php endforeach; ?>
    </div>
    <?php if ($ring['komitmen']['catatan'] !== ''): ?><p class="hint"><?= h($ring['komitmen']['catatan']) ?></p><?php endif; ?>
  <?php endif; ?>

  <details class="atur kotak-form" id="form-komitmen"<?= $ring['komitmen'] ? '' : ' open' ?>>
    <summary><span>Perbarui komitmen</span><b>hafalan yang dipegang saat ini</b><i class="atur-panah" aria-hidden="true"></i></summary>
    <form method="post" id="f-komitmen">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="aksi" value="komitmen">
      <input type="hidden" name="profil" value="<?= $pid ?>">
      <p class="hint">Tulis semua yang dipegang sekarang, bukan tambahannya saja. Kalau ada yang lupa, hapus barisnya.
      Catatan lama tetap tersimpan di riwayat.</p>
      <div id="baris-rentang"></div>
      <button class="btn sm" type="button" id="tambah-baris">+ Tambah bagian</button>
      <div class="field" style="margin-top:12px"><span class="lbl">Per tanggal</span><input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
      <div class="field"><span class="lbl">Catatan (boleh kosong)</span><input type="text" name="catatan" maxlength="500" placeholder="misal: juz 29 mulai goyah setelah libur"></div>
      <div class="btnrow"><button class="btn pri" type="submit">Simpan komitmen</button></div>
    </form>
  </details>

  <details class="atur kotak-form" id="form-verifikasi">
    <summary><span>Catat verifikasi</span><b>hasil simakan</b><i class="atur-panah" aria-hidden="true"></i></summary>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="aksi" value="verifikasi">
      <input type="hidden" name="profil" value="<?= $pid ?>">
      <div class="baris-r" data-awalan="v"></div>
      <div class="field"><span class="lbl">Hasil</span>
        <div class="pilih-hasil" role="radiogroup" aria-label="Hasil verifikasi">
          <?php foreach (HASIL_VERIFIKASI as $k => $n): ?>
            <label class="h-<?= $k ?>"><input type="radio" name="hasil" value="<?= $k ?>" required><span><?= h($n) ?></span></label>
          <?php endforeach; ?>
        </div></div>
      <div class="btnrow" style="margin-top:0">
        <div class="field" style="flex:1 1 140px;margin:0"><span class="lbl">Disimak oleh</span>
          <select name="penyimak"><?php foreach ($ortu as $o): ?><option value="<?= (int)$o['id'] ?>"><?= h($o['nama']) ?></option><?php endforeach; ?></select></div>
        <div class="field" style="flex:1 1 140px;margin:0"><span class="lbl">Tanggal</span><input type="date" name="tanggal" value="<?= date('Y-m-d') ?>" max="<?= date('Y-m-d') ?>"></div>
      </div>
      <div class="field" style="margin-top:12px"><span class="lbl">Catatan</span>
        <textarea name="catatan" rows="3" maxlength="1000" placeholder="misal: tertukar di ayat 12, mad thobi'i belum rapi"></textarea></div>
      <div class="btnrow"><button class="btn pri" type="submit">Simpan verifikasi</button></div>
    </form>
  </details>

  <div class="sechead"><h2>Riwayat verifikasi</h2><span><?= count($daftar_v) ?></span></div>
  <?php if (!$daftar_v): ?><p class="hint">Belum ada verifikasi.</p><?php endif; ?>
  <?php foreach ($daftar_v as $v): ?>
    <div class="riwayat-v h-<?= h($v['hasil']) ?><?= $v['hasil'] !== 'belum' && $v['tanggal'] < $batas_lama ? ' lama' : '' ?>">
      <div class="rv-atas"><b><?= h(hafalan_nama_rentang($v)) ?></b><span class="rv-hasil"><?= h(HASIL_VERIFIKASI[$v['hasil']]) ?></span></div>
      <div class="rv-ket"><?= h(date('d M Y', strtotime($v['tanggal']))) ?>, disimak <?= h($v['penyimak']) ?><?= $v['hasil'] !== 'belum' && $v['tanggal'] < $batas_lama ? ', perlu diulang' : '' ?></div>
      <?php if ($v['catatan'] !== ''): ?><p class="rv-catatan"><?= nl2br(h($v['catatan'])) ?></p><?php endif; ?>
      <form method="post" class="rv-hapus" onsubmit="return confirm('Hapus catatan verifikasi ini?')">
        <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
        <input type="hidden" name="aksi" value="hapus_verifikasi">
        <input type="hidden" name="profil" value="<?= $pid ?>">
        <input type="hidden" name="vid" value="<?= (int)$v['id'] ?>">
        <button type="submit" class="tautan-kecil">hapus</button>
      </form>
    </div>
  <?php endforeach; ?>

  <div class="sechead"><h2>Riwayat komitmen</h2></div>
  <?php if (!$daftar_k): ?><p class="hint">Belum ada komitmen.</p><?php endif; ?>
  <table class="tabel-k">
    <?php $lalu = null; foreach (array_reverse($daftar_k) as $k) { $k['selisih'] = $lalu === null ? null : (float)$k['juz'] - $lalu; $lalu = (float)$k['juz']; $baris[] = $k; }
          foreach (array_reverse($baris ?? []) as $k): ?>
      <tr><td><?= h(date('d M Y', strtotime($k['tanggal']))) ?></td>
        <td><b><?= angka_juz((float)$k['juz']) ?> juz</b>
          <?php if ($k['selisih'] !== null && abs($k['selisih']) >= 0.005): ?>
            <span class="<?= $k['selisih'] > 0 ? 'naik' : 'turun' ?>"><?= $k['selisih'] > 0 ? '+' : '−' ?><?= angka_juz(abs($k['selisih'])) ?></span>
          <?php endif; ?></td>
        <td><?= h($k['catatan']) ?></td></tr>
    <?php endforeach; ?>
  </table>
  <?php endif; ?>

  <p class="hint">Hafalan dihitung dalam halaman mushaf Madinah (604 halaman) dan juz, dari jumlah kata, jadi
  setengah halaman terhitung 0,5 halaman. Verifikasi berlaku <?= VERIFIKASI_BERLAKU_BULAN ?> bulan, setelah itu diberi
  tanda perlu diulang. Hasil "belum lulus" membatalkan kelulusan sebelumnya untuk bagian itu.</p>
  <div class="btnrow"><a class="btn sm" href="ortu.php">Kembali</a></div>
</div>

<template id="tpl-rentang">
  <div class="rentang-baris">
    <select data-n="jenis" aria-label="Jenis bagian"><option value="juz">Juz</option><option value="surah">Surah</option></select>
    <span class="rb-juz">
      <select data-n="juz_awal" aria-label="Dari juz"><?php for ($j = 1; $j <= 30; $j++): ?><option value="<?= $j ?>"><?= $j ?></option><?php endfor; ?></select>
      <span>sampai</span>
      <select data-n="juz_akhir" aria-label="Sampai juz"><?php for ($j = 1; $j <= 30; $j++): ?><option value="<?= $j ?>"><?= $j ?></option><?php endfor; ?></select>
    </span>
    <span class="rb-surah" hidden>
      <select data-n="surah" aria-label="Surah"><?php opsi_surah(1); ?></select>
      <input type="number" data-n="awal" min="1" value="1" aria-label="Ayat awal">
      <span>sampai</span>
      <input type="number" data-n="akhir" min="1" value="7" aria-label="Ayat akhir">
    </span>
    <button type="button" class="rb-hapus" aria-label="Hapus bagian ini">×</button>
  </div>
</template>
<script>
(function () {
  var AWAL = <?= json_encode(array_map(fn($r) => [
      'jenis' => $r['jenis'], 'juz_awal' => (int)$r['juz_awal'], 'juz_akhir' => (int)$r['juz_akhir'],
      'surah' => (int)$r['surah_id'], 'awal' => (int)$r['ayat_awal'], 'akhir' => (int)$r['ayat_akhir']], $isi_awal)) ?>;
  var JML = <?= json_encode(array_column(ambil('SELECT id, jumlah_ayat FROM surah'), 'jumlah_ayat', 'id')) ?>;
  var tpl = document.getElementById('tpl-rentang');
  var no = 0;
  function baris(wadah, awalan, isi, bolehHapus) {
    var el = tpl.content.firstElementChild.cloneNode(true);
    var nama = awalan === 'v' ? 'v' : 'rentang[' + (no++) + ']';
    el.querySelectorAll('[data-n]').forEach(function (x) { x.name = nama + '[' + x.dataset.n + ']'; });
    function ganti() {
      var surah = el.querySelector('[data-n=jenis]').value === 'surah';
      el.querySelector('.rb-juz').hidden = surah;
      el.querySelector('.rb-surah').hidden = !surah;
    }
    el.querySelector('[data-n=jenis]').addEventListener('change', ganti);
    el.querySelector('[data-n=surah]').addEventListener('change', function () {
      var n = Number(JML[this.value] || 1);
      el.querySelector('[data-n=awal]').value = 1;
      el.querySelector('[data-n=akhir]').value = n;
      el.querySelector('[data-n=awal]').max = n; el.querySelector('[data-n=akhir]').max = n;
    });
    el.querySelector('[data-n=juz_awal]').addEventListener('change', function () {
      var b = el.querySelector('[data-n=juz_akhir]');
      if (Number(b.value) < Number(this.value)) b.value = this.value;
    });
    if (isi) {
      el.querySelector('[data-n=jenis]').value = isi.jenis;
      if (isi.jenis === 'juz') {
        el.querySelector('[data-n=juz_awal]').value = isi.juz_awal;
        el.querySelector('[data-n=juz_akhir]').value = isi.juz_akhir;
      } else {
        el.querySelector('[data-n=surah]').value = isi.surah;
        el.querySelector('[data-n=awal]').value = isi.awal;
        el.querySelector('[data-n=akhir]').value = isi.akhir;
      }
    } else {
      el.querySelector('[data-n=juz_awal]').value = 30;
      el.querySelector('[data-n=juz_akhir]').value = 30;
    }
    var hapus = el.querySelector('.rb-hapus');
    if (bolehHapus) hapus.addEventListener('click', function () { el.remove(); });
    else hapus.remove();
    ganti();
    wadah.appendChild(el);
  }
  var w = document.getElementById('baris-rentang');
  if (w) {
    if (AWAL.length) AWAL.forEach(function (r) { baris(w, 'rentang', r, true); });
    else baris(w, 'rentang', null, true);
    document.getElementById('tambah-baris').addEventListener('click', function () { baris(w, 'rentang', null, true); });
  }
  var v = document.querySelector('.baris-r[data-awalan=v]');
  if (v) baris(v, 'v', null, false);
})();
</script>
<?php kaki();
