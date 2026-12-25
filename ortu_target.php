<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/tingkat.php';
require_once __DIR__ . '/inc/pilih_surah.php';
require_once __DIR__ . '/inc/target.php';

$rumah = wajib_ortu();
$rid   = (int)$rumah['id'];
$anak  = daftar_profil($rid);
$ids   = array_map(fn($a) => (int)$a['id'], $anak);
$pesan = $galat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $aksi = (string)($_POST['aksi'] ?? '');
    $pid  = (int)($_POST['profil'] ?? 0);

    if (!in_array($pid, $ids, true)) {
        $galat = 'Pilih dulu untuk siapa targetnya.';
    } elseif ($aksi === 'buat') {
        $jenis = ($_POST['jenis'] ?? '') === 'surah' ? 'surah' : 'juz';
        $kali  = max(1, min(TARGET_KALI_MAKS, (int)($_POST['kali'] ?? 1)));
        $pot   = (int)($_POST['potongan'] ?? 5);
        $pot   = in_array($pot, TARGET_POTONGAN, true) ? $pot : 5;
        $urut  = ($_POST['urutan'] ?? '') === 'acak' ? 'acak' : 'urut';
        $tm    = tingkat_sah((int)($_POST['tingkat'] ?? TINGKAT_BAWAAN));
        $tg    = trim((string)($_POST['tenggat'] ?? ''));
        $tg    = preg_match('/^\d{4}-\d{2}-\d{2}$/', $tg) ? $tg : null;

        if ($jenis === 'juz') {
            $ja = max(1, min(30, (int)($_POST['juz_awal'] ?? 30)));
            $jb = max($ja, min(30, (int)($_POST['juz_akhir'] ?? $ja)));
            $r  = target_rentang_juz($ja, $jb);
            if ($r) {
                jalan('INSERT INTO target (rumah_id, profil_id, jenis, juz_awal, juz_akhir, ayat_id_awal, ayat_id_akhir,
                                           kali_sehari, potongan, urutan, tingkat_min, tenggat)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?)',
                      [$rid, $pid, 'juz', $ja, $jb, $r[0], $r[1], $kali, $pot, $urut, $tm, $tg]);
                $pesan = 'Target dibuat.';
            }
        } else {
            $s  = ambil1('SELECT id, jumlah_ayat FROM surah WHERE id = ?', [(int)($_POST['surah'] ?? 0)]);
            $aw = max(1, (int)($_POST['awal'] ?? 1));
            $ak = $s ? max($aw, min((int)$s['jumlah_ayat'], (int)($_POST['akhir'] ?? $aw))) : 0;
            $r  = $s ? target_rentang_surah((int)$s['id'], $aw, $ak) : null;
            if ($r) {
                jalan('INSERT INTO target (rumah_id, profil_id, jenis, surah_id, ayat_awal, ayat_akhir, ayat_id_awal, ayat_id_akhir,
                                           kali_sehari, potongan, urutan, tingkat_min, tenggat)
                       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?)',
                      [$rid, $pid, 'surah', (int)$s['id'], $aw, $ak, $r[0], $r[1], $kali, $pot, $urut, $tm, $tg]);
                $pesan = 'Target dibuat.';
            } else {
                $galat = 'Surah atau rentang ayatnya tidak sah.';
            }
        }
    } elseif ($aksi === 'ubah_kali') {
        $kali = max(1, min(TARGET_KALI_MAKS, (int)($_POST['kali'] ?? 1)));
        jalan('UPDATE target SET kali_sehari = ? WHERE id = ? AND profil_id = ? AND rumah_id = ?',
              [$kali, (int)($_POST['tid'] ?? 0), $pid, $rid]);
        $pesan = 'Jumlah per hari diubah.';
    } elseif ($aksi === 'ubah_urutan') {
        $urut = ($_POST['urutan'] ?? '') === 'acak' ? 'acak' : 'urut';
        jalan('UPDATE target SET urutan = ? WHERE id = ? AND profil_id = ? AND rumah_id = ?',
              [$urut, (int)($_POST['tid'] ?? 0), $pid, $rid]);
        $pesan = $urut === 'acak' ? 'Target sekarang acak.' : 'Target sekarang urut.';
    } elseif ($aksi === 'matikan') {
        jalan('UPDATE target SET aktif = 0 WHERE id = ? AND profil_id = ? AND rumah_id = ?',
              [(int)($_POST['tid'] ?? 0), $pid, $rid]);
        $pesan = 'Target dinonaktifkan.';
    } elseif ($aksi === 'sesi_harian') {
        $n = max(1, min(TARGET_KALI_MAKS, (int)($_POST['jumlah'] ?? 6)));
        jalan('UPDATE profil SET target_sesi = ? WHERE id = ? AND rumah_id = ?', [$n, $pid, $rid]);
        $pesan = 'Target harian diubah.';
        $anak = daftar_profil($rid);
    }
}

// Nama surah di awal dan akhir tiap juz, untuk keterangan pilihan juz.
$juz_ket = [];
foreach (ambil('SELECT a.juz, MIN(a.id) AS a1, MAX(a.id) AS a2 FROM ayat a WHERE a.juz IS NOT NULL GROUP BY a.juz ORDER BY a.juz') as $j) {
    $s1 = ambil1('SELECT s.nama_latin FROM ayat a JOIN surah s ON s.id = a.surah_id WHERE a.id = ?', [(int)$j['a1']]);
    $s2 = ambil1('SELECT s.nama_latin FROM ayat a JOIN surah s ON s.id = a.surah_id WHERE a.id = ?', [(int)$j['a2']]);
    $juz_ket[(int)$j['juz']] = ['ayat' => (int)$j['a2'] - (int)$j['a1'] + 1,
                                'dari' => (string)($s1['nama_latin'] ?? ''), 'sampai' => (string)($s2['nama_latin'] ?? '')];
}
$pilih_profil = (int)($_GET['profil'] ?? ($_POST['profil'] ?? ($anak[0]['id'] ?? 0)));
$csrf = token_csrf();

kepala('Target hafalan', null, $rumah['nama']);
?>
<div class="body">
  <?php if ($pesan): ?><div class="kabar ok"><?= h($pesan) ?></div><?php endif; ?>
  <?php if ($galat): ?><div class="kabar bad"><?= h($galat) ?></div><?php endif; ?>

  <?php foreach ($anak as $a):
      $daftar = target_aktif((int)$a['id']); ?>
    <div class="sechead"><h2><?= h($a['nama']) ?></h2>
      <span><?= count($daftar) ?> target, <?= (int)$a['target_sesi'] ?> sesi per hari</span></div>
    <?php foreach ($daftar as $t): $k = target_keadaan($t, (int)$a['id']); ?>
      <div class="target-ortu">
        <?php target_kartu($t, $k, false); ?>
        <div class="target-alat">
          <span class="pill"><?= h(nama_tingkat(tingkat_sah((int)$t['tingkat_min']))) ?> ke atas</span>
          <span class="pill">per <?= h(target_potongan_nama((int)$t['potongan'])) ?></span>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="aksi" value="ubah_urutan">
            <input type="hidden" name="profil" value="<?= (int)$a['id'] ?>">
            <input type="hidden" name="tid" value="<?= (int)$t['id'] ?>">
            <input type="hidden" name="urutan" value="<?= $t['urutan'] === 'acak' ? 'urut' : 'acak' ?>">
            <button class="btn sm" type="submit"><?= $t['urutan'] === 'acak' ? 'Acak, ganti ke urut' : 'Urut, ganti ke acak' ?></button>
          </form>
          <form method="post" class="ubah-kali">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="aksi" value="ubah_kali">
            <input type="hidden" name="profil" value="<?= (int)$a['id'] ?>">
            <input type="hidden" name="tid" value="<?= (int)$t['id'] ?>">
            <input type="number" name="kali" value="<?= (int)$t['kali_sehari'] ?>" min="1" max="<?= TARGET_KALI_MAKS ?>" aria-label="Kali per hari">
            <button class="btn sm" type="submit">Ubah per hari</button>
          </form>
          <form method="post">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="aksi" value="matikan">
            <input type="hidden" name="profil" value="<?= (int)$a['id'] ?>">
            <input type="hidden" name="tid" value="<?= (int)$t['id'] ?>">
            <button class="btn sm" type="submit">Nonaktifkan</button>
          </form>
        </div>
      </div>
    <?php endforeach; ?>
    <?php if (!$daftar): ?><p class="hint">Belum ada target.</p><?php endif; ?>
  <?php endforeach; ?>

  <div class="sechead" id="buat"><h2>Buat target</h2></div>
  <form method="post" class="form-target" id="form-target">
    <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
    <input type="hidden" name="aksi" value="buat">

    <div class="field"><span class="lbl">Untuk</span>
      <select name="profil" required>
        <?php foreach ($anak as $a): ?>
          <option value="<?= (int)$a['id'] ?>"<?= (int)$a['id'] === $pilih_profil ? ' selected' : '' ?>><?= h($a['nama']) ?></option>
        <?php endforeach; ?>
      </select></div>

    <div class="pilih-jenis" role="radiogroup" aria-label="Jenis target">
      <label><input type="radio" name="jenis" value="juz" checked><span>Per juz</span></label>
      <label><input type="radio" name="jenis" value="surah"><span>Per surah</span></label>
    </div>

    <div class="panel-jenis" data-jenis="juz">
      <div class="btnrow" style="margin-top:0">
        <div class="field" style="flex:1 1 140px;margin:0"><span class="lbl">Dari juz</span>
          <select name="juz_awal" id="juz-awal">
            <?php foreach ($juz_ket as $j => $x): ?><option value="<?= $j ?>"<?= $j === 30 ? ' selected' : '' ?>>Juz <?= $j ?></option><?php endforeach; ?>
          </select></div>
        <div class="field" style="flex:1 1 140px;margin:0"><span class="lbl">Sampai juz</span>
          <select name="juz_akhir" id="juz-akhir">
            <?php foreach ($juz_ket as $j => $x): ?><option value="<?= $j ?>"<?= $j === 30 ? ' selected' : '' ?>>Juz <?= $j ?></option><?php endforeach; ?>
          </select></div>
      </div>
      <p class="hint" id="ket-juz"></p>
    </div>

    <div class="panel-jenis" data-jenis="surah" hidden>
      <div class="field"><span class="lbl">Surah</span><select name="surah" id="t-surah"><?php opsi_surah(78); ?></select></div>
      <div class="btnrow" style="margin-top:0">
        <div class="field" style="flex:1 1 110px;margin:0"><span class="lbl">Ayat awal</span><input type="number" name="awal" value="1" min="1"></div>
        <div class="field" style="flex:1 1 110px;margin:0"><span class="lbl">Ayat akhir</span><input type="number" name="akhir" value="40" min="1"></div>
      </div>
    </div>

    <div class="field" style="margin-top:14px"><span class="lbl">Murajaah per hari</span>
      <div class="kali-baris">
        <input type="number" name="kali" id="t-kali" value="10" min="1" max="<?= TARGET_KALI_MAKS ?>" required>
        <span>kali</span>
      </div>
      <div class="kali-cepat" aria-label="Pilihan cepat">
        <?php foreach ([1, 5, 10, 20, 30, 50] as $n): ?><button type="button" class="btn sm" data-kali="<?= $n ?>"><?= $n ?></button><?php endforeach; ?>
      </div>
    </div>

    <div class="field"><span class="lbl">Sekali murajaah</span>
      <select name="potongan" id="t-potongan">
        <?php foreach (TARGET_POTONGAN as $n): ?><option value="<?= $n ?>"<?= $n === 5 ? ' selected' : '' ?>><?= h(target_potongan_nama($n)) ?></option><?php endforeach; ?>
      </select></div>
    <p class="hint" id="ket-hitung"></p>

    <div class="field"><span class="lbl">Urutan potongan</span></div>
    <div class="pilih-jenis" role="radiogroup" aria-label="Urutan potongan" style="margin-top:-6px">
      <label><input type="radio" name="urutan" value="urut" checked><span>Urut</span></label>
      <label><input type="radio" name="urutan" value="acak"><span>Acak</span></label>
    </div>
    <p class="hint" id="ket-urutan">Urut: melanjutkan dari potongan terakhir sampai ujung target.</p>

    <div class="field"><span class="lbl">Tingkat paling mudah</span>
      <select name="tingkat"><?php foreach (URUT_TINGKAT as $i => $n): ?>
        <option value="<?= $n ?>"<?= $n === TINGKAT_BAWAAN ? ' selected' : '' ?>><?= $i + 1 ?>. <?= h(TINGKAT[$n]['nama']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><span class="lbl">Tenggat (boleh kosong)</span><input type="date" name="tenggat"></div>
    <div class="btnrow"><button class="btn pri besar" type="submit">Buat target</button></div>
  </form>

  <div class="sechead"><h2>Sesi per hari</h2><span>semua murajaah, termasuk di luar target</span></div>
  <?php foreach ($anak as $a): ?>
    <form method="post" class="btnrow sesi-harian">
      <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
      <input type="hidden" name="aksi" value="sesi_harian">
      <input type="hidden" name="profil" value="<?= (int)$a['id'] ?>">
      <span class="nama"><?= h($a['nama']) ?></span>
      <input type="number" name="jumlah" value="<?= (int)$a['target_sesi'] ?>" min="1" max="<?= TARGET_KALI_MAKS ?>" aria-label="Sesi per hari untuk <?= h($a['nama']) ?>">
      <button class="btn sm" type="submit">Simpan</button>
    </form>
  <?php endforeach; ?>

  <p class="hint">Target dimurajaah per potongan. Tiap kali selesai, potongan berikutnya melanjutkan
  dari ayat terakhir, sampai ujung target, lalu mulai lagi dari awal sebagai putaran baru.</p>
  <div class="btnrow"><a class="btn sm" href="ortu.php">Kembali</a></div>
</div>
<script>
(function () {
  var JUZ = <?= json_encode($juz_ket) ?>;
  var f = document.getElementById('form-target');
  var ja = document.getElementById('juz-awal'), jb = document.getElementById('juz-akhir');
  var kali = document.getElementById('t-kali'), pot = document.getElementById('t-potongan');
  var ketJuz = document.getElementById('ket-juz'), ketHit = document.getElementById('ket-hitung');
  function jenis() { return f.querySelector('input[name=jenis]:checked').value; }
  function ayatJuz() {
    var n = 0;
    for (var j = Number(ja.value); j <= Number(jb.value); j++) n += (JUZ[j] || {}).ayat || 0;
    return n;
  }
  function tulis() {
    if (Number(jb.value) < Number(ja.value)) jb.value = ja.value;
    var a = JUZ[ja.value] || {}, b = JUZ[jb.value] || {};
    ketJuz.textContent = 'Mulai ' + a.dari + ', sampai ' + b.sampai + '. Jumlah ' + ayatJuz() + ' ayat.';
    var p = Number(pot.value), k = Number(kali.value) || 1;
    if (jenis() === 'juz' && p > 0) {
      var sehari = p * k, hari = Math.ceil(ayatJuz() / sehari);
      ketHit.textContent = 'Kira-kira ' + sehari + ' ayat sehari. Satu putaran selesai dalam sekitar ' + hari + ' hari.';
    } else {
      ketHit.textContent = '';
    }
  }
  f.addEventListener('change', function (e) {
    if (e.target.name === 'urutan') {
      document.getElementById('ket-urutan').textContent = e.target.value === 'acak'
        ? 'Acak: potongan dipilih acak, yang paling jarang dimurajaah lebih dulu, jadi seluruh target tetap kebagian merata.'
        : 'Urut: melanjutkan dari potongan terakhir sampai ujung target.';
    }
    if (e.target.name === 'jenis') {
      [].forEach.call(f.querySelectorAll('.panel-jenis'), function (p) { p.hidden = p.dataset.jenis !== jenis(); });
    }
    tulis();
  });
  kali.addEventListener('input', tulis);
  [].forEach.call(f.querySelectorAll('[data-kali]'), function (b) {
    b.addEventListener('click', function () { kali.value = b.dataset.kali; tulis(); });
  });
  tulis();
})();
</script>
<?php kaki();
