<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/gembok.php';
require_once __DIR__ . '/inc/keluarga.php';

/**
 * Pendaftaran mandiri keluarga baru.
 *
 * Yang diminta di sini hanya nama keluarga. Persetujuan orang tua tetap diisi
 * di persetujuan.php sesudahnya, sebelum profil anak bisa ditambahkan.
 *
 * PIN dibuat sistem, bukan dipilih sendiri: menyambung perangkat hanya
 * memakai PIN, jadi dua keluarga tidak boleh memakai PIN yang sama.
 * PIN polos ditampilkan sekali lewat sesi, sesudah pengalihan, supaya
 * memuat ulang halaman tidak mendaftarkan keluarga kedua.
 *
 * Penjagaan: token CSRF, kolom jebakan untuk robot, batas per alamat per
 * hari, dan kuota orang.
 */

if (!sudah_dipasang()) {
    header('Location: pasang.php');
    exit;
}
sesi_web();

// Langkah 2: tampilkan PIN sekali.
if (isset($_SESSION['pin_daftar']) && rumah_kini()) {
    $pin  = (string)$_SESSION['pin_daftar'];
    $nama = (string)($_SESSION['nama_daftar'] ?? '');
    unset($_SESSION['pin_daftar'], $_SESSION['nama_daftar']);
    kepala('Keluarga terdaftar', null, null, true);
    ?>
<div class="body daftar">
  <div class="kartu-pin">
    <div class="m">Keluarga terdaftar</div>
    <div class="t"><?= h($nama) ?></div>
    <div class="pin-besar"><?= h(format_pin($pin)) ?></div>
    <p class="hint">Ini PIN keluarga Anda. <b>Catat atau foto sekarang</b>, karena hanya tampil
    sekali. PIN ini dipakai untuk membuka Area orang tua dan untuk menyambungkan HP lain,
    misalnya HP ayah atau tablet anak. Jangan dibagikan ke orang di luar keluarga.</p>
    <div class="btnrow" style="margin:8px 0 0">
      <button class="btn" type="button" id="salin" data-pin="<?= h(format_pin($pin)) ?>">Salin PIN</button>
      <a class="btn pri" href="persetujuan.php">Saya sudah mencatat, lanjut</a>
    </div>
    <p class="hint" id="kabar-salin"></p>
  </div>
</div>
<script>
document.getElementById('salin').addEventListener('click', function () {
  var k = document.getElementById('kabar-salin');
  navigator.clipboard.writeText(this.dataset.pin)
    .then(function () { k.textContent = 'PIN tersalin.'; })
    .catch(function () { k.textContent = 'Tidak bisa menyalin otomatis. Catat PIN di atas.'; });
});
</script>
<?php
    kaki();
    exit;
}

if (rumah_kini()) {
    header('Location: index.php');
    exit;
}

$galat = '';
$nama  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $nama = trim(preg_replace('/\s+/u', ' ', (string)($_POST['nama'] ?? '')) ?? '');

    if (trim((string)($_POST['situs'] ?? '')) !== '') {
        // Kolom jebakan terisi: hampir pasti robot. Pura-pura gagal biasa.
        usleep(600000);
        $galat = 'Pendaftaran tidak bisa diproses. Coba lagi.';
    } elseif ($nama === '' || mb_strlen($nama) < 3 || mb_strlen($nama) > 80) {
        $galat = 'Isi nama keluarga, 3 sampai 80 huruf.';
    } else {
        try {
            [$rid, $pin] = daftar_keluarga($nama, alamat_pemanggil());
            buat_perangkat($rid, 'Perangkat pendaftar');
            buka_pin();
            $_SESSION['pin_daftar']  = $pin;
            $_SESSION['nama_daftar'] = $nama;
            header('Location: daftar.php');
            exit;
        } catch (RuntimeException $e) {
            $galat = $e->getMessage();
        }
    }
}

$buka = daftar_terbuka();
token_csrf();
kepala('Daftar', null, null, true);
?>
<div class="body daftar">
  <h2>Daftarkan keluarga Anda</h2>
  <?php if (!$buka): ?>
    <div class="kabar">Pendaftaran sedang ditutup atau kuota pengguna sudah penuh. Hubungi
    <?= h(nama_pengelola()) ?> untuk mendapat PIN keluarga.</div>
    <p><a class="btn" href="sambung.php">Kembali</a></p>
  <?php else: ?>
    <p class="hint">Satu pendaftaran untuk satu keluarga. Ayah, ibu, dan semua anak nanti
    ditambahkan sebagai profil di dalamnya.</p>
    <?php if ($galat): ?><div class="kabar bad"><?= h($galat) ?></div><?php endif; ?>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
      <div class="field"><label class="lbl" for="nama">Nama keluarga</label>
        <input id="nama" name="nama" maxlength="80" value="<?= h($nama) ?>"
               placeholder="misalnya Keluarga Pak Ahmad" autocomplete="off" required></div>
      <div class="jebakan" aria-hidden="true">
        <label for="situs">Kosongkan kolom ini</label>
        <input id="situs" name="situs" tabindex="-1" autocomplete="off">
      </div>
      <button class="btn pri besar" type="submit" style="width:100%">Daftar</button>
    </form>
    <p class="hint">Sesudah ini Anda mendapat PIN keluarga, lalu mengisi persetujuan orang tua.
    Baca dulu <a href="privasi.php">data apa saja yang disimpan</a> dan
    <a href="panduan.php">panduan</a> kalau ingin.</p>
    <p><a href="sambung.php">Sudah terdaftar? Sambungkan dengan PIN</a></p>
  <?php endif; ?>
</div>
<?php kaki();
