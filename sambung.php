<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/gembok.php';
require_once __DIR__ . '/inc/motivasi.php';
require_once __DIR__ . '/inc/keluarga.php';

// Perangkat baru pada rumah yang sudah terpasang. Satu kali PIN, lalu perangkat
// ini ikut diingat dan tidak ditanya lagi.
if (!sudah_dipasang()) {
    header('Location: pasang.php');
    exit;
}
if (rumah_kini()) {
    header('Location: index.php');
    exit;
}

$galat = '';
$sisa  = gembok_sisa('sambung');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);

    // Halaman ini mencocokkan PIN ke semua rumah, jadi tanpa gembok ia
    // menjadi pintu depan yang bisa ditebak terus-menerus. Gemboknya
    // dikunci pada alamat pemanggil, bukan pada sesi, supaya menghapus
    // cookie tidak menolong siapa pun.
    $sisa = gembok_sisa('sambung');
    if ($sisa > 0) {
        $galat = gembok_pesan($sisa);
    } else {
        $pin = preg_replace('/\D/', '', (string)($_POST['pin'] ?? ''));
        $nama = trim((string)($_POST['nama'] ?? '')) ?: 'Perangkat baru';

        $cocok = cari_rumah_pin($pin);
        if ($cocok === null) {
            gembok_gagal('sambung');
            usleep(400000);
            $sisa = gembok_sisa('sambung');
            $galat = $sisa > 0 ? gembok_pesan($sisa) : 'PIN tidak cocok.';
        } else {
            gembok_bersih('sambung');
            buat_perangkat($cocok, $nama);
            buka_pin();
            header('Location: index.php');
            exit;
        }
    }
}

// Kutipan untuk halaman sambutan. Hanya kutipan bawaan yang sudah bertanda
// diperiksa, sama seperti yang tampil ke anak. Yang terlalu panjang dilewati
// supaya panel tidak memanjang di HP. Urutannya digeser per hari, jadi orang
// yang membuka di hari berbeda melihat pembuka yang berbeda.
$kutipan = ambil(
    "SELECT arab, arti, sumber FROM motivasi
      WHERE rumah_id IS NULL AND aktif = 1 AND diperiksa = 1
        AND arab IS NOT NULL AND CHAR_LENGTH(arab) <= 240
      ORDER BY urutan, id"
);
if ($kutipan) {
    $geser = (int)floor(time() / 86400) % count($kutipan);
    $kutipan = array_slice(array_merge(array_slice($kutipan, $geser), array_slice($kutipan, 0, $geser)), 0, 4);
}
// Sesi dan token dibuat sebelum satu bita pun keluar. Kalau baru dibuat
// di tengah form, halaman yang panjang sudah terkirim duluan, cookie sesi
// tidak bisa dipasang, dan setiap kiriman form ditolak "Token tidak sah".
$buka_daftar = daftar_terbuka();
token_csrf();
?><!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<title>TasmiMu, murajaah bersama keluarga</title>
<meta name="description" content="Aplikasi murajaah hafalan Al-Qur'an untuk anak, ayah, dan ibu.">
<?php tautan_ikon(); ?>
<link rel="stylesheet" href="<?= aset('assets/app.css') ?>">
</head>
<body class="sambut-badan">
<div class="sambut">

  <header class="sambut-pita">
    <div class="sambut-dalam">
      <div class="sambut-merek">
        <img src="assets/ikon.svg" alt="" width="40" height="40"> TasmiMu
      </div>
      <h1>Murajaah bersama keluarga, setiap hari.</h1>
      <p>TasmiMu membantu anak, ayah, dan ibu menjaga hafalan Al-Qur'an. Teks ditutup sedikit
      demi sedikit, ayat yang tersendat muncul lagi untuk diulang, dan semuanya tercatat untuk
      disimak bersama.</p>
    </div>
  </header>

  <main class="sambut-dalam sambut-isi">

    <?php if ($kutipan): ?>
    <section class="ayat-bingkai" aria-label="Pengingat keutamaan Al-Qur'an">
      <svg class="ayat-bintang" viewBox="0 0 24 24" aria-hidden="true">
        <path d="M12 1.5c.9 5.2 3.3 7.6 8.5 8.5-5.2.9-7.6 3.3-8.5 8.5-.9-5.2-3.3-7.6-8.5-8.5 5.2-.9 7.6-3.3 8.5-8.5z"/>
      </svg>
      <div class="ayat-tumpuk">
        <?php foreach ($kutipan as $i => $k):
          $ayat = str_starts_with((string)$k['sumber'], 'QS '); ?>
          <figure class="kutip-ganti<?= $i === 0 ? ' aktif' : '' ?>" <?= $i === 0 ? '' : 'aria-hidden="true"' ?>>
            <p class="kutip-ar" dir="rtl" lang="ar"><?= h((string)$k['arab']) ?></p>
            <blockquote><?= h((string)$k['arti']) ?></blockquote>
            <figcaption><?= h((string)$k['sumber']) ?><?= $ayat ? ', makna ringkas' : '' ?></figcaption>
          </figure>
        <?php endforeach; ?>
      </div>
      <?php if (count($kutipan) > 1): ?>
      <div class="ayat-kendali">
        <div class="ayat-titik" role="group" aria-label="Pilih kutipan">
          <?php foreach ($kutipan as $i => $k): ?>
            <button type="button" data-ke="<?= $i ?>" aria-label="Kutipan <?= $i + 1 ?> dari <?= count($kutipan) ?>"
                    <?= $i === 0 ? 'aria-current="true"' : '' ?>></button>
          <?php endforeach; ?>
        </div>
        <button type="button" class="ayat-jeda" aria-pressed="false">Jeda</button>
      </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <section class="sambung-kartu" aria-labelledby="judul-sambung">
      <?php if ($buka_daftar): ?>
      <div class="daftar-ajak">
        <h2>Daftarkan keluarga Anda</h2>
        <p class="sambung-ket">Gratis. Cukup nama keluarga, lalu isi persetujuan orang tua dan
        tambahkan anak. Selesai dalam dua menit.</p>
        <a class="btn pri besar sambung-tombol" href="daftar.php">Daftar sekarang</a>
      </div>
      <?php endif; ?>
      <h2 id="judul-sambung"><?= $buka_daftar ? 'Sudah terdaftar?' : 'Sudah punya PIN keluarga?' ?></h2>
      <p class="sambung-ket">Ketik sekali di perangkat ini. Setelah itu perangkat diingat, dan anak
      cukup mengetuk wajahnya untuk mulai murajaah.</p>
      <?php if (isset($_GET['dihapus'])): ?><div class="kabar ok">Keluarga dan semua datanya sudah
      dihapus dari server. Terima kasih sudah memakai TasmiMu.</div><?php endif; ?>
      <?php if ($galat): ?><div class="galat"><?= h($galat) ?></div><?php endif; ?>
      <form method="post">
        <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
        <div class="field"><label class="lbl" for="pin">PIN keluarga</label>
          <input id="pin" name="pin" inputmode="numeric" pattern="[0-9 \-]*" maxlength="12"
                 placeholder="contoh 1234-5678" autocomplete="off" required></div>
        <div class="field"><label class="lbl" for="nama-perangkat">Nama perangkat, boleh dikosongkan</label>
          <input id="nama-perangkat" name="nama" placeholder="HP ibu, tablet anak, laptop"></div>
        <button class="btn <?= $buka_daftar ? '' : 'pri ' ?>besar sambung-tombol" type="submit"<?= $sisa > 0 ? ' disabled' : '' ?>>Sambungkan perangkat ini</button>
      </form>
      <p class="sambung-bantu"><?php if ($buka_daftar): ?>Untuk HP kedua, ketik PIN keluarga yang tampil
      saat mendaftar.<?php else: ?>Belum punya PIN? Pendaftaran sedang ditutup, minta ke pengelola
      TasmiMu.<?php endif; ?>
      <a href="privasi.php">Lihat data apa saja yang disimpan</a> atau
      <a href="panduan.php">baca panduan</a>.</p>
    </section>

    <section class="langkah" aria-labelledby="judul-langkah">
      <h2 id="judul-langkah">Cara mulai</h2>
      <ol>
        <?php if ($buka_daftar): ?>
        <li>Ketuk Daftar sekarang dan isi nama keluarga. Catat PIN yang muncul.</li>
        <li>Isi persetujuan orang tua.</li>
        <?php else: ?>
        <li>Minta PIN keluarga ke pengelola.</li>
        <li>Ketik PIN di halaman ini, lalu isi persetujuan orang tua.</li>
        <?php endif; ?>
        <li>Tambahkan anak, ketuk wajahnya, lalu mulai murajaah.</li>
      </ol>
    </section>

    <section class="isinya" aria-labelledby="judul-isinya">
      <h2 id="judul-isinya">Yang ada di dalamnya</h2>
      <ul>
        <li><b>Lima tingkat bantuan.</b> Dari teks utuh berharakat, tanpa harakat, sebagian kata
          ditutup, hanya awal ayat, sampai semua kata kabur.</li>
        <li><b>Ayat yang tersendat tidak dilupakan.</b> Muncul lagi 1, 3, 7, 14, dan 30 hari
          kemudian sampai lancar.</li>
        <li><b>Anak tidak perlu sandi.</b> Cukup ketuk wajahnya. Ayah dan ibu juga bisa ikut murajaah.</li>
        <li><b>Gratis dan tanpa iklan.</b> Data keluarga tidak dijual dan tidak dibagikan.</li>
      </ul>
    </section>

  </main>

  <footer class="sambut-kaki">
    <p>Teks Al-Qur'an dari Tanzil Project, lisensi Creative Commons Attribution 3.0, tanzil.net</p>
    <p class="sambut-cipta">created : priyatnosusilo-2026</p>
  </footer>
</div>
<script src="<?= aset('assets/sambut.js') ?>"></script>
</body>
</html>
