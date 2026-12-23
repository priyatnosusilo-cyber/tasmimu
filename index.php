<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/avatar.php';

if (!sudah_dipasang()) {
    header('Location: pasang.php');
    exit;
}
$rumah = rumah_kini();
if (!$rumah) {
    header('Location: sambung.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $id = (int)($_POST['profil'] ?? 0);
    $p  = ambil1('SELECT * FROM profil WHERE id = ? AND rumah_id = ? AND aktif = 1',
                 [$id, (int)$rumah['id']]);
    if ($p) {
        pakai_profil($id);
        // Semua profil, termasuk ayah dan ibu, membuka beranda murajaahnya
        // sendiri. Area orang tua punya tombolnya sendiri di bawah.
        header('Location: anak.php');
        exit;
    }
}

$profil = daftar_profil((int)$rumah['id']);

// Keluarga tetangga yang baru tersambung belum punya profil sama sekali.
// Arahkan ke persetujuan dulu, lalu ke Setelan untuk menambah anak.
if (!$profil) {
    $setuju = (int)$rumah['admin'] === 1
        || ambil1('SELECT id FROM persetujuan WHERE rumah_id = ? LIMIT 1', [(int)$rumah['id']]);
    header('Location: ' . ($setuju ? 'ortu_setelan.php?mulai=1#tambah' : 'persetujuan.php'));
    exit;
}
$hari_ini = date('Y-m-d');

// Rentetan hari dan sesi hari ini, supaya pemilih profil langsung bercerita.
$info = [];
foreach ($profil as $p) {
    $info[(int)$p['id']] = [
        'hari_ini' => (int)(ambil1(
            "SELECT COUNT(*) AS n FROM sesi WHERE profil_id = ? AND status = 'selesai' AND DATE(mulai) = ?",
            [(int)$p['id'], $hari_ini])['n'] ?? 0),
        'antre' => (int)(ambil1(
            'SELECT COUNT(*) AS n FROM antrean_ulang WHERE profil_id = ? AND jatuh_tempo <= CURDATE()',
            [(int)$p['id']])['n'] ?? 0),
    ];
}
// Sesi dan token dibuat sebelum satu bita pun keluar. Kalau baru dibuat
// di tengah form, halaman yang panjang sudah terkirim duluan, cookie sesi
// tidak bisa dipasang, dan setiap kiriman form ditolak "Token tidak sah".
token_csrf();
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>Siapa yang murajaah? — TasmiMu</title>
<?php tautan_ikon(); ?>
<link rel="stylesheet" href="<?= aset('assets/app.css') ?>">
</head>
<body>
<div class="app">
  <div class="pilih-kepala">
    <img class="logo-besar" src="assets/ikon.svg" alt="TasmiMu" width="72" height="72">
    <h1>Siapa yang murajaah?</h1>
    <p><?= h($rumah['nama']) ?></p>
  </div>

  <form method="post" class="pilih-grid">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <?php foreach ($profil as $p):
      $i = $info[(int)$p['id']] ?? null; ?>
      <button class="kartu" type="submit" name="profil" value="<?= (int)$p['id'] ?>"
              style="--w:<?= h($p['warna']) ?>">
        <span class="kartu-ava"><?= avatar_svg((string)$p['avatar'], (int)$p['kulit'], 72, (string)$p['warna']) ?></span>
        <span class="kartu-nama"><?= h($p['nama']) ?></span>
        <?php if ($i): ?>
          <span class="kartu-ket">
            <?= $i['hari_ini'] > 0 ? $i['hari_ini'] . ' sesi hari ini' : 'belum murajaah hari ini' ?>
            <?= $i['antre'] > 0 ? ' · ' . $i['antre'] . ' ayat menunggu' : '' ?>
          </span>
        <?php endif; ?>
      </button>
    <?php endforeach; ?>
  </form>

  <div class="aksi-bawah">
    <a class="btn" href="ortu.php">&#128274; Area orang tua</a>
    <a class="btn" href="ortu_setelan.php#tambah">+ Tambah profil</a>
  </div>

  <p class="hint" style="text-align:center;padding:0 20px 24px">
    Perangkat ini sudah diingat, jadi tidak perlu masuk lagi tiap kali membuka.
    <br><a href="panduan.php">Baca panduan</a>
  </p>
</div>
</body>
</html>
