<?php
declare(strict_types=1);
require_once __DIR__ . '/rumah.php';
require_once __DIR__ . '/avatar.php';

/**
 * Tautan ikon dan PWA untuk <head>. Dipakai kepala() dan halaman yang menulis
 * <head> sendiri (index, pasang, sambung, pin), supaya ikon tab dan ikon
 * layar HP sama di semua halaman.
 */
/**
 * Alamat berkas di assets/ dengan penanda versi dari waktu ubahnya.
 * Nginx menyuruh peramban menyimpan css dan js 7 hari; tanpa penanda ini,
 * setelah pembaruan HP masih memakai berkas lama dan halaman tampil rusak.
 */
function aset(string $jalur): string
{
    $f = __DIR__ . '/../' . $jalur;
    $v = is_file($f) ? (string)filemtime($f) : '0';
    return h($jalur) . '?v=' . $v;
}

function tautan_ikon(): void
{
    ?>
<meta name="theme-color" content="#0E7180">
<link rel="manifest" href="manifest.json">
<link rel="icon" href="assets/ikon.svg" type="image/svg+xml">
<link rel="icon" href="assets/favicon-32.png" type="image/png" sizes="32x32">
<link rel="apple-touch-icon" href="assets/apple-touch-icon.png">
<?php
}

/**
 * Pilihan font Arab dipasang sebelum halaman tergambar, supaya tidak berkedip.
 * Disimpan di peramban: per profil kalau profilnya diketahui, dan pilihan
 * terakhir di perangkat ini sebagai cadangan.
 */
function pasang_font(?int $profil_id): void
{
    $k = $profil_id ? "'tasmimu-font-" . $profil_id . "'" : 'null';
    echo "<script>try{var f=(" . $k . "&&localStorage.getItem(" . $k . "))||localStorage.getItem('tasmimu-font');"
       . "if(f==='amiri'||f==='scheherazade')document.documentElement.dataset.font=f;}catch(e){}</script>\n";
}

function kepala(string $judul, ?array $profil = null, ?string $meta = null, bool $polos = false, bool $huruf = false): void
{
    // Sesi dibuka di sini, sebelum satu bita pun keluar. Kalau baru dibuka
    // belakangan lewat token_csrf(), PHP memuntahkan peringatan "headers
    // already sent" tepat di tengah blok <script>, dan window.TASMIMU jadi
    // rusak sehingga mushaf tidak tergambar sama sekali.
    sesi_web();

    $hari = ['Ahad', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
    $bln  = ['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];
    $t    = time();
    $tgl  = $hari[(int)date('w', $t)] . ' ' . date('j', $t) . ' '
          . $bln[(int)date('n', $t) - 1] . ' ' . date('Y H:i', $t);
    ?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title><?= h($judul) ?> — TasmiMu</title>
<?php tautan_ikon(); ?>
<link rel="stylesheet" href="<?= aset('assets/app.css') ?>">
<?php pasang_font($profil ? (int)$profil['id'] : null); ?>
</head>
<body>
<div class="app">
  <div class="appbar">
    <a class="mark" href="index.php" title="Ganti profil"><img src="assets/ikon.svg" alt="TasmiMu" width="30" height="30"></a>
    <h1><?= h($judul) ?></h1>
    <?php if ($huruf): ?>
      <!-- Pilihan huruf Arab. Contoh tulisan di menu diambil dari ayat yang
           sedang tampil (assets/huruf.js), bukan ditulis tangan di sini. -->
      <div class="huruf">
        <button type="button" class="tombol-huruf" id="tombol-huruf" aria-haspopup="true" aria-expanded="false"
                aria-controls="menu-huruf" title="Ganti huruf Arab"><span aria-hidden="true">Aa</span><small>Huruf</small></button>
        <div class="menu-huruf" id="menu-huruf" role="menu" hidden>
          <p class="menu-huruf-judul">Huruf Arab</p>
          <?php foreach (['naskh' => 'Naskh (bawaan)', 'amiri' => 'Amiri Quran', 'scheherazade' => 'Scheherazade'] as $k => $n): ?>
            <button type="button" class="pil-huruf" role="menuitemradio" data-font="<?= $k ?>" aria-checked="false">
              <span class="contoh" data-contoh="<?= $k ?>"></span><span class="nama"><?= h($n) ?></span></button>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
    <?php if ($profil): ?>
      <a class="ava-kecil" href="index.php" title="Ganti profil"><?= avatar_svg((string)$profil['avatar'], (int)$profil['kulit'], 32, (string)$profil['warna']) ?></a>
    <?php endif; ?>
  </div>
  <?php if ($huruf): ?><script>window.TM_PROFIL_HURUF = <?= $profil ? (int)$profil['id'] : 'null' ?>;</script>
  <script src="<?= aset('assets/huruf.js') ?>" defer></script><?php endif; ?>
  <?php if (!$polos): ?>
  <div class="datebar"><?= h($tgl) ?><?= $meta ? ' — ' . h($meta) : '' ?></div>
  <?php endif; ?>
<?php
}

function kaki(): void
{
    $k = cfg()['kredit_teks'];
    $kt = '';
    try {
        $kt = (string)(ambil1("SELECT nilai FROM setelan WHERE kunci = 'terjemah_kredit'")['nilai'] ?? '');
    } catch (Throwable $e) {
        $kt = '';
    }
    ?>
  <div class="kredit"><?= h($k) ?><?php if ($kt !== ''): ?><br><?= h($kt) ?><?php endif; ?></div>
</div>
<script>
if ('serviceWorker' in navigator) {
  window.addEventListener('load', function () {
    navigator.serviceWorker.register('sw.js').catch(function () {});
  });
}
</script>
</body>
</html>
<?php
}
