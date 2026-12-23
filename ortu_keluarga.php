<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/keluarga.php';

/**
 * Halaman pengelola: membuat keluarga tetangga, membagikan PIN-nya, dan
 * menghapus keluarga.
 *
 * Sengaja hanya menampilkan nama keluarga dan angka. Nama anak dan catatan
 * hafalannya tidak tampil di sini, sesuai yang dijanjikan di halaman privasi.
 *
 * PIN polos hanya ada di satu respons ini. Yang tersimpan cuma hash-nya, jadi
 * kalau kartu PIN ditutup sebelum dibagikan, satu-satunya jalan adalah
 * membuat PIN baru.
 */

$rumah = wajib_admin();
$pesan = $galat = '';
$kartu = null;   // ['nama' => ..., 'pin' => ...] untuk ditampilkan sekali

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $aksi = $_POST['aksi'] ?? '';

    try {
        if ($aksi === 'tambah') {
            $nama = trim((string)($_POST['nama'] ?? ''));
            if ($nama === '' || mb_strlen($nama) > 80) {
                $galat = 'Isi nama keluarga, paling panjang 80 huruf.';
            } else {
                [, $pin] = tambah_keluarga($nama);
                $kartu = ['nama' => $nama, 'pin' => $pin, 'baru' => true];
            }

        } elseif ($aksi === 'pin') {
            $id = (int)($_POST['id'] ?? 0);
            $k  = ambil1('SELECT * FROM rumah WHERE id = ? AND admin = 0', [$id]);
            if ($k) {
                $kartu = ['nama' => (string)$k['nama'], 'pin' => ganti_pin_keluarga($id), 'baru' => false];
            }

        } elseif ($aksi === 'hapus') {
            $id = (int)($_POST['id'] ?? 0);
            $k  = ambil1('SELECT * FROM rumah WHERE id = ? AND admin = 0', [$id]);
            $ketik = trim((string)($_POST['konfirmasi'] ?? ''));
            if (!$k) {
                $galat = 'Keluarga tidak ditemukan.';
            } elseif (mb_strtolower($ketik) !== mb_strtolower((string)$k['nama'])) {
                $galat = 'Nama keluarga yang diketik tidak sama. Tidak ada yang dihapus.';
            } else {
                $n = hapus_keluarga($id);
                $pesan = 'Keluarga ' . $k['nama'] . ' dihapus: ' . $n['profil'] . ' profil, '
                       . $n['sesi'] . ' sesi, ' . ($n['bukti'] + $n['suara']) . ' berkas rekaman.';
            }

        } elseif ($aksi === 'setelan') {
            $kuota = max(1, min(KUOTA_ORANG_MAKS, (int)($_POST['kuota'] ?? KUOTA_ORANG_BAWAAN)));
            if ($kuota < jumlah_orang()) {
                $galat = 'Kuota tidak bisa di bawah jumlah pengguna yang sudah ada ('
                       . jumlah_orang() . ' orang).';
            } else {
                simpan_setelan('kuota_orang', (string)$kuota);
                simpan_setelan('daftar_terbuka', isset($_POST['terbuka']) ? '1' : '0');
                simpan_setelan('pengelola_nama', mb_substr(trim((string)($_POST['pnama'] ?? '')), 0, 80));
                simpan_setelan('pengelola_kontak', mb_substr(trim((string)($_POST['kontak'] ?? '')), 0, 120));
                $pesan = 'Setelan pengelola disimpan.';
            }
        }
    } catch (RuntimeException $e) {
        $galat = $e->getMessage();
    }
}

$kuota = kuota_orang();
$orang = jumlah_orang();
$rk    = ringkasan_pengguna();
$daftar = ambil(
    "SELECT r.id, r.nama, r.dibuat, r.rekam_suara,
            (SELECT COUNT(*) FROM profil p WHERE p.rumah_id = r.id AND p.jenis = 'anak' AND p.aktif = 1) AS anak,
            (r.dari IS NOT NULL) AS mandiri,
            (SELECT COUNT(*) FROM perangkat d WHERE d.rumah_id = r.id) AS perangkat,
            (SELECT COUNT(*) FROM sesi s JOIN profil p ON p.id = s.profil_id
              WHERE p.rumah_id = r.id AND s.status = 'selesai'
                AND s.mulai >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS sesi7,
            (SELECT CONCAT(x.nama_ortu, ' (', x.hubungan, ')') FROM persetujuan x
              WHERE x.rumah_id = r.id ORDER BY x.id DESC LIMIT 1) AS setuju_oleh
       FROM rumah r WHERE r.admin = 0 ORDER BY r.nama"
);
$alamat = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'tasmimu.kas-ummat.my.id') . '/';

kepala('Pengguna', null, $orang . ' dari ' . $kuota . ' orang');
?>
<div class="body">
  <?php if ($pesan): ?><div class="kabar ok"><?= h($pesan) ?></div><?php endif; ?>
  <?php if ($galat): ?><div class="kabar bad"><?= h($galat) ?></div><?php endif; ?>

  <?php if ($kartu):
    $teks = "Assalamu'alaikum. Ini akses TasmiMu untuk " . $kartu['nama'] . ".\n\n"
          . "1. Buka " . $alamat . "\n"
          . "2. Ketik PIN keluarga: " . format_pin($kartu['pin']) . "\n"
          . "3. Isi persetujuan, lalu tambahkan profil anak.\n\n"
          . "PIN ini khusus keluarga Anda, mohon tidak dibagikan ke orang lain."; ?>
    <div class="kartu-pin">
      <div class="m"><?= $kartu['baru'] ? 'Keluarga baru dibuat' : 'PIN baru untuk' ?></div>
      <div class="t"><?= h($kartu['nama']) ?></div>
      <div class="pin-besar"><?= h(format_pin($kartu['pin'])) ?></div>
      <p class="hint">PIN ini hanya tampil sekali. Bagikan sekarang ke orang tuanya, sebaiknya
      langsung atau lewat pesan pribadi, bukan grup.</p>
      <textarea id="teks-pin" rows="7" readonly><?= h($teks) ?></textarea>
      <div class="btnrow" style="margin:8px 0 0">
        <button class="btn pri" type="button" id="bagikan">Bagikan</button>
        <button class="btn" type="button" id="salin">Salin pesan</button>
      </div>
      <p class="hint" id="kabar-salin"></p>
    </div>
  <?php endif; ?>

  <div class="sechead"><h2>Ringkasan pengguna</h2><span>tanpa rumah Anda sendiri</span></div>
  <div class="angka-pengguna">
    <div><b><?= $rk['keluarga'] ?></b><span>keluarga terdaftar</span></div>
    <div><b><?= $rk['keluarga_aktif'] ?></b><span>sudah isi persetujuan</span></div>
    <div><b><?= $rk['anak'] ?></b><span>profil anak</span></div>
    <div><b><?= $rk['ortu'] ?></b><span>profil ayah, ibu, wali</span></div>
    <div><b><?= $rk['perangkat'] ?></b><span>perangkat tersambung</span></div>
    <div><b><?= $rk['baru_hari_ini'] ?> / <?= $rk['baru_7_hari'] ?></b><span>keluarga baru hari ini / 7 hari</span></div>
    <div><b><?= $rk['murajaah_7_hari'] ?></b><span>orang murajaah 7 hari terakhir</span></div>
    <div><b><?= $rk['sesi_7_hari'] ?></b><span>sesi selesai 7 hari terakhir</span></div>
  </div>

  <div class="kuota">
    <div class="kuota-isi" style="width:<?= min(100, (int)round($orang / max(1, $kuota) * 100)) ?>%"></div>
  </div>
  <div class="kuota-ket"><?= $orang ?> dari <?= $kuota ?> orang terpakai. Pendaftaran mandiri
  <b><?= setelan('daftar_terbuka', '1') === '1' ? 'dibuka' : 'ditutup' ?></b>.</div>

  <?php if ($orang < $kuota): ?>
  <form method="post" class="tambah-kel">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <input type="hidden" name="aksi" value="tambah">
    <input name="nama" maxlength="80" placeholder="Nama keluarga, misalnya Keluarga Pak Ahmad" required>
    <button class="btn pri" type="submit">Tambah</button>
  </form>
  <?php else: ?>
    <div class="kabar">Kuota orang penuh. Pendaftaran mandiri otomatis tertutup. Naikkan kuotanya
    di bawah, atau hapus keluarga yang sudah tidak memakai.</div>
  <?php endif; ?>

  <div class="sechead"><h2>Daftar keluarga</h2><span><?= count($daftar) ?></span></div>
  <?php if (!$daftar): ?>
    <p class="hint">Belum ada keluarga tetangga. Ketik nama keluarga di atas, tekan Tambah, lalu
    bagikan PIN yang muncul.</p>
  <?php endif; ?>

  <?php foreach ($daftar as $k): ?>
    <div class="kel">
      <div class="kel-kep">
        <div class="t"><?= h($k['nama']) ?></div>
        <?= $k['setuju_oleh']
            ? '<span class="pill g">sudah setuju</span>'
            : '<span class="pill w">belum masuk</span>' ?>
      </div>
      <div class="m">
        <?= (int)$k['anak'] ?> anak · <?= (int)$k['perangkat'] ?> perangkat ·
        <?= (int)$k['sesi7'] ?> sesi seminggu ini
        <?= (int)$k['rekam_suara'] ? ' · rekam suara nyala' : '' ?>
        <?= (int)$k['mandiri'] ? ' · daftar sendiri' : '' ?>
      </div>
      <?php if ($k['setuju_oleh']): ?>
        <div class="m">Disetujui <?= h((string)$k['setuju_oleh']) ?></div>
      <?php endif; ?>

      <div class="btnrow" style="margin:8px 0 0">
        <form method="post" style="margin:0">
          <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
          <input type="hidden" name="aksi" value="pin">
          <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
          <button class="btn sm" type="submit">Buat PIN baru</button>
        </form>
      </div>

      <details class="ubah">
        <summary>Hapus keluarga ini</summary>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
          <input type="hidden" name="aksi" value="hapus">
          <input type="hidden" name="id" value="<?= (int)$k['id'] ?>">
          <p class="hint">Semua profil, catatan murajaah, dan berkas rekaman keluarga ini dihapus
          permanen, tidak bisa dikembalikan. Ketik <b><?= h($k['nama']) ?></b> untuk memastikan.</p>
          <div class="field"><input name="konfirmasi" autocomplete="off" required></div>
          <div class="btnrow"><button class="btn sm bahaya" type="submit">Hapus permanen</button></div>
        </form>
      </details>
    </div>
  <?php endforeach; ?>

  <div class="sechead"><h2>Setelan pengelola</h2></div>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <input type="hidden" name="aksi" value="setelan">
    <label class="saklar"><input type="checkbox" name="terbuka" value="1"
      <?= setelan('daftar_terbuka', '1') === '1' ? 'checked' : '' ?>> <span>Siapa saja boleh mendaftar sendiri dari halaman sambutan</span></label>
    <div class="field"><span class="lbl">Kuota pengguna (anak, ayah, ibu di semua keluarga tetangga), 1 sampai <?= KUOTA_ORANG_MAKS ?></span>
      <input name="kuota" type="number" min="1" max="<?= KUOTA_ORANG_MAKS ?>" value="<?= $kuota ?>"></div>
    <div class="field"><span class="lbl">Nama pengelola, tampil di halaman privasi</span>
      <input name="pnama" maxlength="80" value="<?= h(setelan('pengelola_nama')) ?>"
             placeholder="<?= h(nama_pengelola()) ?>"></div>
    <div class="field"><span class="lbl">Kontak untuk minta hapus data, boleh dikosongkan</span>
      <input name="kontak" maxlength="120" value="<?= h(setelan('pengelola_kontak')) ?>"
             placeholder="misalnya WhatsApp 08xx atau datang ke rumah"></div>
    <div class="btnrow"><button class="btn pri" type="submit">Simpan</button>
      <a class="btn sm" href="privasi.php">Lihat halaman privasi</a></div>
  </form>

  <div class="btnrow" style="margin-top:18px"><a class="btn sm" href="ortu.php">Kembali</a></div>
</div>
<script>
(function () {
  var t = document.getElementById('teks-pin');
  if (!t) return;
  var kabar = document.getElementById('kabar-salin');
  function salin() {
    t.select();
    var ok = false;
    if (navigator.clipboard && window.isSecureContext) {
      navigator.clipboard.writeText(t.value).then(function () { kabar.textContent = 'Pesan disalin. Tempel di WhatsApp.'; });
      return;
    }
    try { ok = document.execCommand('copy'); } catch (e) {}
    kabar.textContent = ok ? 'Pesan disalin.' : 'Tekan lama pada kotak pesan, lalu salin.';
  }
  document.getElementById('salin').addEventListener('click', salin);
  var b = document.getElementById('bagikan');
  // Lembar berbagi bawaan HP: langsung pilih WhatsApp dan kontaknya. PIN
  // tidak pernah ditaruh di alamat web, jadi tidak lewat server siapa pun.
  if (navigator.share) {
    b.addEventListener('click', function () {
      navigator.share({ text: t.value }).catch(function () {});
    });
  } else {
    b.hidden = true;
  }
})();
</script>
<?php kaki();
