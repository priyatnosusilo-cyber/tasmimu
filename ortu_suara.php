<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/adab.php';

$rumah = wajib_ortu();
$rid   = (int)$rumah['id'];
$pesan = $galat = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'saklar') {
        $n = isset($_POST['suara_adab']) ? 1 : 0;
        jalan('UPDATE rumah SET suara_adab = ? WHERE id = ?', [$n, $rid]);
        $rumah['suara_adab'] = $n;
        $pesan = $n ? 'Suara adab dinyalakan.' : 'Suara adab dimatikan.';

    } elseif ($aksi === 'hapus') {
        $jenis = jenis_adab_sah((string)($_POST['jenis'] ?? ''));
        if ($jenis !== null) {
            $s = ambil1('SELECT berkas FROM suara WHERE rumah_id = ? AND jenis = ?', [$rid, $jenis]);
            if ($s) {
                $f = folder_suara() . '/' . basename((string)$s['berkas']);
                if (is_file($f)) {
                    @unlink($f);
                }
                jalan('DELETE FROM suara WHERE rumah_id = ? AND jenis = ?', [$rid, $jenis]);
                $pesan = 'Rekaman ' . ADAB[$jenis]['nama'] . ' dihapus.';
            }
        }
    }
}

$punya = suara_rumah($rid);

kepala('Suara adab', null, 'rekam sendiri, sekali saja');
?>
<div class="body">
  <?php if ($pesan): ?><div class="kabar ok"><?= h($pesan) ?></div><?php endif; ?>
  <?php if ($galat): ?><div class="kabar bad"><?= h($galat) ?></div><?php endif; ?>

  <div class="kabar">Rekam sendiri, satu kali, dipakai seterusnya. Yang terdengar anak jadi
  suara ayah atau ibunya, bukan suara orang yang tidak dikenal. Satu rekaman cukup dua sampai
  tiga detik. Berkasnya disimpan di luar folder web, sama seperti bukti suara, dan tidak pernah
  dikirim ke mana pun.</div>

  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <input type="hidden" name="aksi" value="saklar">
    <label class="saklar">
      <input type="checkbox" name="suara_adab" value="1" onchange="this.form.submit()"
             <?= (int)$rumah['suara_adab'] === 1 ? 'checked' : '' ?>>
      <span><b>Bunyikan suara adab</b><small>Kalau dimatikan, tidak ada suara adab sama sekali
      walau rekamannya sudah ada.</small></span>
    </label>
  </form>

  <div class="sechead"><h2>Lima rekaman</h2><span><?= count($punya) ?> dari <?= count(ADAB) ?></span></div>

  <?php foreach (ADAB as $jenis => $a): $ada = $punya[$jenis] ?? null; ?>
    <div class="rekam" data-jenis="<?= h($jenis) ?>">
      <div class="rekam-kep">
        <div>
          <div class="t"><?= h($a['nama']) ?></div>
          <div class="m"><?= h($a['tulis']) ?></div>
        </div>
        <span class="pill <?= $ada ? 'g' : 'w' ?>" data-status><?= $ada ? 'sudah ada' : 'belum' ?></span>
      </div>
      <div class="m" style="margin:2px 0 8px"><?= h($a['kapan']) ?><?= $a['dalil'] ? ' · ' . h($a['dalil']) : '' ?></div>

      <div class="btnrow" style="margin:0">
        <button class="btn pri sm" type="button" data-rekam>Rekam</button>
        <button class="btn sm" type="button" data-stop hidden>Berhenti</button>
        <audio data-putar controls preload="none"
               <?= $ada ? 'src="api/adab.php?jenis=' . h($jenis) . '&v=' . (int)$ada['id'] . '"' : '' ?>
               <?= $ada ? '' : 'hidden' ?>></audio>
        <?php if ($ada): ?>
          <form method="post" style="margin:0">
            <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
            <input type="hidden" name="aksi" value="hapus">
            <input type="hidden" name="jenis" value="<?= h($jenis) ?>">
            <button class="btn sm" type="submit">Hapus</button>
          </form>
        <?php endif; ?>
      </div>
      <p class="hint" data-pesan></p>
    </div>
  <?php endforeach; ?>

  <div class="btnrow" style="margin-top:18px">
    <a class="btn sm" href="ortu.php">Kembali</a>
    <a class="btn sm" href="ortu_motivasi.php">Kutipan motivasi</a>
  </div>
</div>
<script>window.TM_CSRF = <?= json_encode(token_csrf(), JSON_UNESCAPED_UNICODE) ?>;</script>
<script src="<?= aset('assets/suara.js') ?>"></script>
<?php kaki();
