<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/tingkat.php';
require_once __DIR__ . '/inc/antrean.php';
require_once __DIR__ . '/inc/pilih_surah.php';
require_once __DIR__ . '/inc/target.php';
require_once __DIR__ . '/inc/hafalan.php';

$rumah = wajib_ortu();
$rid   = (int)$rumah['id'];
$id    = (int)($_GET['id'] ?? 0);

$a = ambil1("SELECT * FROM profil WHERE id = ? AND rumah_id = ?", [$id, $rid]);
if (!$a) {
    http_response_code(404);
    exit('Anak tidak ditemukan.');
}
$ortu = daftar_profil($rid, 'ortu');
$pesan = $galat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'simakan') {
        $surah_id = (int)($_POST['surah'] ?? 0);
        $aw = max(1, (int)($_POST['awal'] ?? 1));
        $ak = max($aw, (int)($_POST['akhir'] ?? $aw));
        $hasil = in_array($_POST['hasil'] ?? '', ['lancar','kurang','mengulang'], true) ? $_POST['hasil'] : 'kurang';
        $oleh = (int)($_POST['oleh'] ?? ($ortu[0]['id'] ?? 0));
        $catatan = trim((string)($_POST['catatan'] ?? ''));

        if ($surah_id && $oleh) {
            db()->beginTransaction();
            try {
                jalan('INSERT INTO simakan (profil_id, oleh, tanggal, surah_id, ayat_awal, ayat_akhir, hasil, catatan)
                       VALUES (?,?,CURDATE(),?,?,?,?,?)',
                      [$id, $oleh, $surah_id, $aw, $ak, $hasil, $catatan !== '' ? $catatan : null]);
                $sid = (int)db()->lastInsertId();
                $nomor = (array)($_POST['salah_nomor'] ?? []);
                $jenis = (array)($_POST['salah_jenis'] ?? []);
                foreach ($nomor as $i => $n) {
                    $n = (int)$n;
                    $j = (string)($jenis[$i] ?? '');
                    if ($n < 1 || !in_array($j, ['lupa','tertukar','makhraj','tajwid','waqaf'], true)) continue;
                    $ay = ambil1('SELECT id FROM ayat WHERE surah_id = ? AND nomor = ?', [$surah_id, $n]);
                    if ($ay) {
                        jalan('INSERT INTO kesalahan_simakan (simakan_id, ayat_id, jenis) VALUES (?,?,?)',
                              [$sid, (int)$ay['id'], $j]);
                        // Kesalahan dari simakan ikut menjadwalkan ulang ayatnya.
                        antrean_catat_macet($id, (int)$ay['id']);
                    }
                }
                db()->commit();
                $pesan = 'Simakan tersimpan.';
            } catch (Throwable $e) {
                db()->rollBack();
                $galat = 'Gagal menyimpan simakan.';
            }
        }
    } elseif ($aksi === 'target') {
        $surah_id = (int)($_POST['surah'] ?? 0);
        $aw = max(1, (int)($_POST['awal'] ?? 1));
        $ak = max($aw, (int)($_POST['akhir'] ?? $aw));
        $tm = tingkat_sah((int)($_POST['tingkat'] ?? TINGKAT_BAWAAN));
        $tg = trim((string)($_POST['tenggat'] ?? '')) ?: null;
        if ($surah_id) {
            jalan('INSERT INTO target (rumah_id, profil_id, surah_id, ayat_awal, ayat_akhir, tingkat_min, tenggat)
                   VALUES (?,?,?,?,?,?,?)', [$rid, $id, $surah_id, $aw, $ak, $tm, $tg]);
            $pesan = 'Target dibuat.';
        }
    } elseif ($aksi === 'matikan_target') {
        jalan('UPDATE target SET aktif = 0 WHERE id = ? AND profil_id = ?',
              [(int)($_POST['tid'] ?? 0), $id]);
        $pesan = 'Target dinonaktifkan.';
    } elseif ($aksi === 'target_sesi') {
        $n = max(1, min(TARGET_KALI_MAKS, (int)($_POST['jumlah'] ?? 6)));
        jalan('UPDATE profil SET target_sesi = ? WHERE id = ?', [$n, $id]);
        $a['target_sesi'] = $n;
        $pesan = 'Target harian diubah.';
    }
}

$pekan = ambil1(
    "SELECT COUNT(*) AS sesi, COALESCE(SUM(jumlah_kata),0) AS kata,
            COALESCE(SUM(jumlah_bantuan),0) AS bantuan, COALESCE(SUM(detik),0) AS detik
       FROM sesi WHERE profil_id = ? AND status = 'selesai' AND laju_wajar = 1
        AND mulai >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)", [$id])
  ?: ['sesi'=>0,'kata'=>0,'bantuan'=>0,'detik'=>0];
$rasio = (int)$pekan['kata'] > 0 ? round((int)$pekan['bantuan'] / (int)$pekan['kata'] * 100) : 0;

$tingkat = ambil('SELECT juz, tingkat FROM tingkat_anak WHERE profil_id = ? ORDER BY juz', [$id]);
$antre   = ambil('SELECT q.*, a.nomor, sr.nama_latin FROM antrean_ulang q
                    JOIN ayat a ON a.id = q.ayat_id JOIN surah sr ON sr.id = a.surah_id
                   WHERE q.profil_id = ? ORDER BY q.jatuh_tempo LIMIT 20', [$id]);
$target  = target_aktif($id);
$simakan = ambil('SELECT sm.*, sr.nama_latin, o.nama AS oleh_nama,
                         (SELECT COUNT(*) FROM kesalahan_simakan k WHERE k.simakan_id = sm.id) AS salah
                    FROM simakan sm JOIN surah sr ON sr.id = sm.surah_id
                    JOIN profil o ON o.id = sm.oleh
                   WHERE sm.profil_id = ? ORDER BY sm.tanggal DESC, sm.id DESC LIMIT 8', [$id]);

kepala($a['nama'], null, 'anak · ' . $rumah['nama']);
?>
<div class="stats">
  <div class="stat"><span class="lbl">Sesi 7 hari</span><div class="val"><?= (int)$pekan['sesi'] ?></div>
    <div class="sub">Target <?= (int)$a['target_sesi'] ?> per hari</div></div>
  <div class="stat"><span class="lbl">Rasio bantuan</span><div class="val"><?= $rasio ?><small>%</small></div>
    <div class="sub"><?= (int)$pekan['bantuan'] ?> dari <?= (int)$pekan['kata'] ?> kata</div></div>
  <div class="stat"><span class="lbl">Total waktu</span><div class="val"><?= round(((int)$pekan['detik'])/60) ?><small> mnt</small></div>
    <div class="sub">7 hari terakhir</div></div>
  <div class="stat"><span class="lbl">Rentetan</span><div class="val"><?= rentetan_hari($id) ?><small> hari</small></div>
    <div class="sub">Berturut-turut</div></div>
</div>

<div class="body">
  <?php if ($pesan): ?><div class="kabar"><?= h($pesan) ?></div><?php endif; ?>
  <?php if ($galat): ?><div class="galat"><?= h($galat) ?></div><?php endif; ?>

  <div class="btnrow">
    <a class="btn sm" href="riwayat.php?anak=<?= $id ?>">Riwayat lengkap</a>
    <a class="btn sm" href="ortu.php">Kembali</a>
  </div>

  <div class="sechead"><h2>Tingkat per juz</h2></div>
  <?php if (!$tingkat): ?>
    <div class="row"><div class="t" style="font-weight:400;color:var(--muted)">Belum terbentuk.</div></div>
  <?php else: ?>
    <table class="tbl"><tr><th>Juz</th><th>Tingkat</th><th>Mode</th></tr>
    <?php foreach ($tingkat as $t): ?>
      <tr><td class="n">juz <?= (int)$t['juz'] ?></td><td class="n"><?= peringkat_tingkat((int)$t['tingkat']) + 1 ?> dari <?= count(URUT_TINGKAT) ?></td>
          <td><?= h(nama_tingkat(tingkat_sah((int)$t['tingkat']))) ?></td></tr>
    <?php endforeach; ?></table>
  <?php endif; ?>

  <div class="sechead"><h2>Antrean ulang</h2><span><?= count($antre) ?> ayat</span></div>
  <?php if (!$antre): ?>
    <div class="row"><div class="t" style="font-weight:400;color:var(--muted)">Kosong.</div></div>
  <?php else: ?>
    <table class="tbl"><tr><th>Ayat</th><th>Tahap</th><th>Jatuh tempo</th><th>Macet</th></tr>
    <?php foreach ($antre as $q): ?>
      <tr><td><?= h($q['nama_latin']) ?> <?= (int)$q['nomor'] ?></td>
          <td class="n"><?= (int)$q['tahap'] ?></td>
          <td class="n"><?= h(date('d M', strtotime($q['jatuh_tempo']))) ?></td>
          <td class="n"><?= (int)$q['jumlah_macet'] ?>x</td></tr>
    <?php endforeach; ?></table>
  <?php endif; ?>

  <div class="sechead"><h2>Catat simakan</h2><span>hitungan kesalahan, bukan nilai angka</span></div>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <input type="hidden" name="aksi" value="simakan">
    <div class="field"><span class="lbl">Disimak oleh</span>
      <select name="oleh"><?php foreach ($ortu as $o): ?><option value="<?= (int)$o['id'] ?>"><?= h($o['nama']) ?></option><?php endforeach; ?></select></div>
    <div class="field"><span class="lbl">Surah</span><select name="surah" required><?php opsi_surah(112); ?></select></div>
    <div class="btnrow">
      <div class="field" style="flex:1 1 110px;margin:0"><span class="lbl">Ayat awal</span><input type="number" name="awal" value="1" min="1" required></div>
      <div class="field" style="flex:1 1 110px;margin:0"><span class="lbl">Ayat akhir</span><input type="number" name="akhir" value="1" min="1" required></div>
    </div>
    <div class="field" style="margin-top:12px"><span class="lbl">Hasil</span>
      <select name="hasil"><option value="lancar">Lancar</option><option value="kurang" selected>Kurang lancar</option><option value="mengulang">Mengulang</option></select></div>
    <div class="field"><span class="lbl">Catatan</span><input name="catatan" maxlength="500" placeholder="opsional"></div>
    <div class="sechead" style="margin-top:12px"><h2>Kesalahan per ayat</h2><span>isi seperlunya</span></div>
    <?php for ($i = 0; $i < 4; $i++): ?>
      <div class="btnrow" style="margin:0 0 8px">
        <div class="field" style="flex:1 1 90px;margin:0"><span class="lbl">Ayat</span>
          <input type="number" name="salah_nomor[]" min="1" placeholder="-"></div>
        <div class="field" style="flex:2 1 150px;margin:0"><span class="lbl">Jenis</span>
          <select name="salah_jenis[]">
            <option value="">— tidak ada —</option>
            <option value="lupa">Lupa ayat</option>
            <option value="tertukar">Tertukar dengan ayat lain</option>
            <option value="makhraj">Makhraj</option>
            <option value="tajwid">Tajwid</option>
            <option value="waqaf">Waqaf</option>
          </select></div>
      </div>
    <?php endfor; ?>
    <div class="btnrow"><button class="btn pri" type="submit">Simpan simakan</button></div>
    <p class="hint">Ayat yang Anda tandai salah otomatis masuk antrean ulang anak.</p>
  </form>

  <?php if ($simakan): ?>
  <div class="sechead"><h2>Simakan terakhir</h2></div>
  <?php foreach ($simakan as $s): ?>
    <div class="row">
      <div class="t"><?= h($s['nama_latin']) ?> <?= (int)$s['ayat_awal'] ?> sampai <?= (int)$s['ayat_akhir'] ?>
        <span class="pill<?= $s['hasil']==='lancar'?' g':($s['hasil']==='mengulang'?' w':'') ?>"><?= h($s['hasil']) ?></span></div>
      <div class="m"><?= h(date('d M Y', strtotime($s['tanggal']))) ?> · disimak <?= h($s['oleh_nama']) ?> · <?= (int)$s['salah'] ?> kesalahan</div>
      <?php if ($s['catatan']): ?><div class="sub"><?= h($s['catatan']) ?></div><?php endif; ?>
    </div>
  <?php endforeach; endif; ?>

  <?php $hr = hafalan_ringkas($id); $sat = satuan_kini(); ?>
  <div class="sechead"><h2>Hafalan</h2><span><?= $hr['komitmen'] ? 'komitmen per ' . h(date('d M Y', strtotime($hr['komitmen']['tanggal']))) : 'belum ada komitmen' ?></span></div>
  <div class="hr-angka kecil">
    <div><b><?= angka_satuan($hr['k'], $sat) ?></b><span><?= h(strtolower(SATUAN_HAFALAN[$sat]['nama'])) ?> komitmen, <?= persen_satuan($hr['k'], $sat) ?></span></div>
    <div class="v"><b><?= angka_satuan($hr['aktual'], $sat) ?></b><span><?= h(strtolower(SATUAN_HAFALAN[$sat]['nama'])) ?> aktual, <?= persen_satuan($hr['aktual'], $sat) ?></span></div>
  </div>
  <div class="btnrow"><a class="btn sm pri" href="ortu_hafalan.php?profil=<?= $id ?>">Komitmen dan verifikasi</a></div>

  <div class="sechead"><h2>Target hafalan</h2><span><?= count($target) ?> aktif</span></div>
  <?php foreach ($target as $t): target_kartu($t, target_keadaan($t, $id), false); endforeach; ?>
  <div class="btnrow"><a class="btn sm pri" href="ortu_target.php?profil=<?= $id ?>#buat">Atur target hafalan</a></div>

  <div class="sechead"><h2>Target harian</h2></div>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <input type="hidden" name="aksi" value="target_sesi">
    <div class="btnrow">
      <div class="field" style="flex:1 1 120px;margin:0"><span class="lbl">Sesi per hari</span>
        <input type="number" name="jumlah" value="<?= (int)$a['target_sesi'] ?>" min="1" max="<?= TARGET_KALI_MAKS ?>"></div>
      <button class="btn sm pri" type="submit" style="flex:0 0 auto;align-self:flex-end">Simpan</button>
    </div>
  </form>
</div>
<?php kaki();
