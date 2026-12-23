<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/gembok.php';

$rumah = rumah_kini();
if (!$rumah) {
    header('Location: ' . (sudah_dipasang() ? 'sambung.php' : 'pasang.php'));
    exit;
}
$ke = (string)($_GET['ke'] ?? 'ortu.php');
if (!preg_match('#^[a-z0-9_]+\.php(\?[^"\']*)?$#i', $ke)) {
    $ke = 'ortu.php';
}
if (pin_terbuka()) {
    header('Location: ' . $ke);
    exit;
}

$galat = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $pin = preg_replace('/\D/', '', (string)($_POST['pin'] ?? ''));
    if (periksa_pin($pin)) {
        header('Location: ' . $ke);
        exit;
    }
    $sisa = gembok_sisa('pin');
    $galat = $sisa > 0 ? gembok_pesan($sisa) : 'PIN salah.';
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
<title>PIN orang tua — TasmiMu</title>
<?php tautan_ikon(); ?>
<link rel="stylesheet" href="<?= aset('assets/app.css') ?>">
</head>
<body>
<div class="app">
  <div class="appbar"><a class="mark" href="index.php"><img src="assets/ikon.svg" alt="TasmiMu" width="30" height="30"></a><h1>Area orang tua</h1></div>
  <div class="body">
    <?php if ($galat): ?><div class="galat"><?= h($galat) ?></div><?php endif; ?>
    <p class="hint">Masukkan PIN untuk membuka rekap, target, dan setelan.
    Terbuka lima belas menit, lalu terkunci lagi sendiri.</p>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
      <div class="field">
        <span class="lbl">PIN</span>
        <input name="pin" inputmode="numeric" pattern="[0-9]*" maxlength="10" autofocus required
               style="font-size:22px;letter-spacing:.3em;text-align:center">
      </div>
      <div class="btnrow"><button class="btn pri" type="submit">Buka</button>
        <a class="btn sm" href="index.php">Kembali</a></div>
    </form>
  </div>
</div>
</body>
</html>
