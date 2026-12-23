<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/keluarga.php';

/**
 * Persetujuan orang tua, sekali per keluarga tetangga, sebelum profil anak
 * pertama boleh dibuat.
 *
 * Yang membuat persetujuan ini bermakna bukan kotak centangnya, tapi cara
 * PIN-nya sampai: pengelola menyerahkannya langsung ke orang tua yang ia
 * kenal. Halaman ini mencatat siapa yang menyetujui, sebagai apa, untuk teks
 * versi berapa, dan apakah rekaman suara ikut disetujui.
 *
 * Isian nama orang tua sekalian menjadi profil orang tua di rumah itu, supaya
 * tidak ada langkah tambahan.
 */

$rumah = wajib_ortu();   // wajib_ortu sengaja tidak mengalihkan halaman ini
$rid   = (int)$rumah['id'];

if (rumah_admin($rumah)) {
    header('Location: ortu.php');
    exit;
}
if (persetujuan_aktif($rid)) {
    header('Location: ortu_setelan.php');
    exit;
}

$galat = '';
$isi = ['nama' => '', 'hubungan' => 'ibu'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $isi['nama']     = trim((string)($_POST['nama'] ?? ''));
    $isi['hubungan'] = in_array($_POST['hubungan'] ?? '', ['ayah', 'ibu', 'wali'], true)
                       ? (string)$_POST['hubungan'] : 'ibu';
    $wali  = isset($_POST['wali']);
    $data  = isset($_POST['data']);
    $suara = isset($_POST['suara']) ? 1 : 0;

    if ($isi['nama'] === '' || mb_strlen($isi['nama']) > 60) {
        $galat = 'Isi nama panggilan Anda, paling panjang 60 huruf.';
    } elseif (!$wali || !$data) {
        $galat = 'Dua pernyataan pertama wajib dicentang supaya keluarga bisa dipakai.';
    } else {
        db()->beginTransaction();
        try {
            jalan('INSERT INTO persetujuan (rumah_id, nama_ortu, hubungan, setuju_suara, versi)
                   VALUES (?,?,?,?,?)',
                  [$rid, $isi['nama'], $isi['hubungan'], $suara, VERSI_PERSETUJUAN]);

            if (!ambil1("SELECT id FROM profil WHERE rumah_id = ? AND jenis = 'ortu' LIMIT 1", [$rid])
                && boleh_tambah_orang($rumah)) {
                jalan("INSERT INTO profil (rumah_id, nama, jenis, avatar, kulit, warna, urutan)
                       VALUES (?, ?, 'ortu', ?, 3, '#1C6B45', 1)",
                      [$rid, $isi['nama'], $isi['hubungan'] === 'ibu' ? 'putri' : 'putra']);
            }
            // Rekaman suara hanya menyala kalau disetujui, dan tetap bisa
            // dimatikan kapan saja di Setelan.
            jalan('UPDATE rumah SET rekam_suara = ? WHERE id = ?', [$suara, $rid]);
            db()->commit();
        } catch (Throwable $e) {
            db()->rollBack();
            throw $e;
        }
        header('Location: ortu_setelan.php?mulai=1#tambah');
        exit;
    }
}

kepala('Persetujuan orang tua', null, $rumah['nama']);
?>
<div class="body">
  <div class="kabar">Sebelum menambahkan profil anak, mohon baca dulu apa yang disimpan aplikasi
  ini dan siapa yang bisa melihatnya. Cukup sekali untuk satu keluarga.</div>

  <div class="ringkas">
    <div class="t">Ringkasnya</div>
    <ul>
      <li>Yang disimpan: nama panggilan, avatar, dan catatan murajaah anak.</li>
      <li>Tidak ada foto, wajah, lokasi, nomor HP, atau tanggal lahir.</li>
      <li>Keluarga lain tidak bisa melihat data keluarga Anda.</li>
      <li>Pengelola server, <?= h(nama_pengelola()) ?>, secara teknis bisa membuka basis data, tapi
        di layarnya hanya tampil jumlah anak.</li>
      <li>Rekaman suara hanya kalau Anda setujui, dan terhapus sendiri setelah 30 hari.</li>
      <li>Anda bisa menghapus semua data keluarga kapan saja.</li>
    </ul>
    <a href="privasi.php">Baca pemberitahuan privasi lengkap</a>
  </div>

  <?php if ($galat): ?><div class="kabar bad"><?= h($galat) ?></div><?php endif; ?>

  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">

    <div class="field"><span class="lbl">Nama panggilan Anda</span>
      <input name="nama" maxlength="60" value="<?= h($isi['nama']) ?>"
             placeholder="misalnya Bunda Aisyah" required></div>

    <div class="field"><span class="lbl">Anda sebagai</span>
      <div class="pilih3">
        <?php foreach (['ibu' => 'Ibu', 'ayah' => 'Ayah', 'wali' => 'Wali'] as $k => $l): ?>
          <label><input type="radio" name="hubungan" value="<?= $k ?>"
                 <?= $isi['hubungan'] === $k ? 'checked' : '' ?>> <?= $l ?></label>
        <?php endforeach; ?>
      </div></div>

    <label class="saklar">
      <input type="checkbox" name="wali" value="1" required>
      <span><b>Saya orang tua atau wali sah</b><small>dari anak yang akan saya daftarkan di sini.</small></span>
    </label>
    <label class="saklar">
      <input type="checkbox" name="data" value="1" required>
      <span><b>Saya setuju data di atas disimpan</b><small>sesuai pemberitahuan privasi versi
      <?= h(VERSI_PERSETUJUAN) ?>.</small></span>
    </label>
    <label class="saklar">
      <input type="checkbox" name="suara" value="1">
      <span><b>Boleh juga merekam suara bacaan anak</b><small>Pilihan. Sekitar 10 detik per sesi,
      terhapus sendiri setelah 30 hari. Tanpa ini aplikasi tetap jalan penuh.</small></span>
    </label>

    <div class="btnrow" style="margin-top:14px">
      <button class="btn pri besar" type="submit">Setuju dan lanjut</button>
    </div>
  </form>
</div>
<?php kaki();
