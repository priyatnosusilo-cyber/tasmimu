<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/keluarga.php';
require_once __DIR__ . '/inc/avatar.php';

// Pemasangan sekali jalan untuk satu rumah. Setelah ini perangkat diingat,
// dan aplikasi tidak pernah menanyakan apa pun lagi ke anak.
if (sudah_dipasang() && rumah_kini()) {
    header('Location: index.php');
    exit;
}
if (sudah_dipasang() && !rumah_kini()) {
    header('Location: sambung.php');
    exit;
}

$galat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $nama_rumah = trim((string)($_POST['rumah'] ?? '')) ?: 'Rumah kami';
    $nama_ortu  = trim((string)($_POST['ortu'] ?? ''));
    $nama_anak  = trim((string)($_POST['anak'] ?? ''));
    $bentuk     = bentuk_sah((string)($_POST['bentuk'] ?? 'putra'));
    $kulit      = kulit_sah((int)($_POST['kulit'] ?? 3));
    $pin        = preg_replace('/\D/', '', (string)($_POST['pin'] ?? ''));
    $pin2       = preg_replace('/\D/', '', (string)($_POST['pin2'] ?? ''));

    if ($nama_ortu === '' || $nama_anak === '') {
        $galat = 'Nama orang tua dan nama anak wajib diisi.';
    } elseif (strlen($pin) < 6) {
        $galat = 'PIN minimal 6 angka.';
    } elseif ($pin !== $pin2) {
        $galat = 'Dua PIN tidak sama.';
    } else {
        db()->beginTransaction();
        try {
            jalan('INSERT INTO rumah (nama, admin, pin_hash) VALUES (?, 1, ?)',
                  [$nama_rumah, password_hash($pin, PASSWORD_DEFAULT)]);
            $rid = (int)db()->lastInsertId();
            jalan('UPDATE rumah SET pin_cari = ? WHERE id = ?', [sidik_pin($pin), $rid]);

            jalan('INSERT INTO profil (rumah_id, nama, jenis, avatar, kulit, warna, urutan) VALUES (?,?,?,?,?,?,1)',
                  [$rid, $nama_ortu, 'ortu', 'putra', 3, '#1C6B45']);
            jalan('INSERT INTO profil (rumah_id, nama, jenis, avatar, kulit, warna, urutan) VALUES (?,?,?,?,?,?,10)',
                  [$rid, $nama_anak, 'anak', $bentuk, $kulit, WARNA[0]]);
            $anak_id = (int)db()->lastInsertId();

            db()->commit();
            buat_perangkat($rid, 'Perangkat pertama');
            pakai_profil($anak_id);
            buka_pin();
            header('Location: index.php');
            exit;
        } catch (Throwable $e) {
            db()->rollBack();
            $galat = 'Gagal memasang: ' . $e->getMessage();
        }
    }
}
// Sesi dan token dibuat sebelum satu bita pun keluar. Kalau baru dibuat
// di tengah form, halaman yang panjang sudah terkirim duluan, cookie sesi
// tidak bisa dipasang, dan setiap kiriman form ditolak "Token tidak sah".
token_csrf();
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Pasang TasmiMu</title>
<?php tautan_ikon(); ?>
<link rel="stylesheet" href="<?= aset('assets/app.css') ?>">
</head>
<body>
<div class="app">
  <div class="hero">
    <div class="ku"><img class="logo-hero" src="assets/ikon.svg" alt="" width="36" height="36"> TasmiMu</div>
    <p>Murajaah yang tercatat, hafalan yang terjaga.</p>
  </div>
  <div class="card">
    <h2>Pasang untuk rumah Anda</h2>
    <p class="lead">Sekali saja. Setelah ini anak tinggal mengetuk wajahnya, tanpa kata sandi.</p>
    <?php if ($galat): ?><div class="galat"><?= h($galat) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
      <div class="field"><span class="lbl">Nama rumah</span><input name="rumah" placeholder="Rumah kami"></div>
      <div class="field"><span class="lbl">Nama ayah atau ibu</span><input name="ortu" required></div>
      <div class="field"><span class="lbl">Nama anak pertama</span><input name="anak" required></div>
      <div class="field"><span class="lbl">Avatar anak</span>
        <select name="bentuk"><?php foreach (BENTUK as $b => $ket): ?><option value="<?= h($b) ?>"><?= h($ket) ?></option><?php endforeach; ?></select></div>
      <div class="field"><span class="lbl">Warna kulit, 1 paling gelap sampai 5 paling terang</span>
        <select name="kulit"><?php foreach (array_keys(KULIT) as $k): ?><option value="<?= $k ?>"<?= $k===3?' selected':'' ?>><?= $k ?></option><?php endforeach; ?></select></div>
      <div class="rupa" style="margin-bottom:12px">
        <?php foreach (pilihan_avatar() as $o): ?><span class="rupa-p"><?= avatar_svg($o['bentuk'], $o['kulit'], 38, '#0E7180') ?></span><?php endforeach; ?>
      </div>
      <div class="field"><span class="lbl">PIN orang tua, 6 angka</span>
        <input name="pin" inputmode="numeric" pattern="[0-9]*" maxlength="10" required></div>
      <div class="field"><span class="lbl">Ulangi PIN</span>
        <input name="pin2" inputmode="numeric" pattern="[0-9]*" maxlength="10" required></div>
      <button class="btn pri" type="submit">Pasang</button>
      <p class="hint">PIN hanya untuk membuka area orang tua: rekap, target, setelan, dan hapus data.
      Anak tidak pernah diminta PIN.</p>
    </form>
  </div>
</div>
</body>
</html>
