<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/suara.php';
require_once __DIR__ . '/inc/avatar.php';
require_once __DIR__ . '/inc/keluarga.php';

$rumah = wajib_ortu();
$rid   = (int)$rumah['id'];
$admin = rumah_admin($rumah);
$setuju = $admin ? null : persetujuan_aktif($rid);
$pin_baru = null;
$pesan = $galat = '';
if (isset($_GET['mulai']) && !$admin) {
    $pesan = 'Terima kasih. Sekarang tambahkan profil anak di bagian Profil di bawah.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $aksi = $_POST['aksi'] ?? '';

    if ($aksi === 'rumah') {
        $nama  = trim((string)($_POST['nama'] ?? '')) ?: $rumah['nama'];
        $rekam = isset($_POST['rekam_suara']) ? 1 : 0;
        // Keluarga tetangga hanya boleh menyalakan rekaman suara kalau di
        // persetujuannya rekaman suara ikut dicentang.
        if ($rekam && !$admin && !(int)($setuju['setuju_suara'] ?? 0)) {
            $rekam = 0;
            $galat = 'Rekaman suara belum disetujui di persetujuan keluarga ini, jadi tetap mati.';
        }
        $bunyi = isset($_POST['bunyi']) ? 1 : 0;
        jalan('UPDATE rumah SET nama = ?, rekam_suara = ?, bunyi = ? WHERE id = ?',
              [$nama, $rekam, $bunyi, $rid]);
        $rumah['nama'] = $nama; $rumah['rekam_suara'] = $rekam; $rumah['bunyi'] = $bunyi;
        $pesan = 'Setelan rumah disimpan.';

    } elseif ($aksi === 'tambah') {
        $nama = trim((string)($_POST['pnama'] ?? ''));
        $jenis = ($_POST['jenis'] ?? 'anak') === 'ortu' ? 'ortu' : 'anak';
        $bentuk = bentuk_sah((string)($_POST['bentuk'] ?? 'putra'));
        $kulit  = kulit_sah((int)($_POST['kulit'] ?? 3));
        $warna  = (string)($_POST['warna'] ?? WARNA[0]);
        if (!in_array($warna, WARNA, true)) { $warna = WARNA[0]; }
        if ($nama === '') {
            $galat = 'Nama wajib diisi.';
        } elseif (!boleh_tambah_orang($rumah)) {
            $galat = 'Kuota pengguna TasmiMu sudah penuh. Hubungi pengelola.';
        } else {
            jalan('INSERT INTO profil (rumah_id, nama, jenis, avatar, kulit, warna, urutan) VALUES (?,?,?,?,?,?,?)',
                  [$rid, $nama, $jenis, $bentuk, $kulit, $warna, $jenis === 'ortu' ? 5 : 100]);
            $pesan = 'Profil ditambahkan.';
        }

    } elseif ($aksi === 'nonaktif') {
        $pid = (int)($_POST['pid'] ?? 0);
        $sisa = (int)(ambil1("SELECT COUNT(*) AS n FROM profil WHERE rumah_id = ? AND jenis = 'ortu' AND aktif = 1 AND id <> ?",
                             [$rid, $pid])['n'] ?? 0);
        $p = ambil1('SELECT * FROM profil WHERE id = ? AND rumah_id = ?', [$pid, $rid]);
        if ($p && $p['jenis'] === 'ortu' && $sisa === 0) {
            $galat = 'Harus ada minimal satu profil orang tua.';
        } elseif ($p) {
            jalan('UPDATE profil SET aktif = 1 - aktif WHERE id = ?', [$pid]);
            $pesan = 'Profil diubah.';
        }

    } elseif ($aksi === 'rupa') {
        $pid    = (int)($_POST['pid'] ?? 0);
        $bentuk = bentuk_sah((string)($_POST['bentuk'] ?? 'putra'));
        $kulit  = kulit_sah((int)($_POST['kulit'] ?? 3));
        $warna  = (string)($_POST['warna'] ?? WARNA[0]);
        if (!in_array($warna, WARNA, true)) { $warna = WARNA[0]; }
        $ada = ambil1('SELECT id FROM profil WHERE id = ? AND rumah_id = ?', [$pid, $rid]);
        if ($ada) {
            jalan('UPDATE profil SET avatar = ?, kulit = ?, warna = ? WHERE id = ?',
                  [$bentuk, $kulit, $warna, $pid]);
            $pesan = 'Avatar diubah.';
        }

    } elseif ($aksi === 'pin') {
        $lama = preg_replace('/\D/', '', (string)($_POST['pin_lama'] ?? ''));
        if (!password_verify($lama, (string)$rumah['pin_hash'])) {
            $galat = 'PIN lama salah.';
        } elseif (!$admin) {
            // Tetangga tidak memilih PIN sendiri. Kalau bisa memilih, dua
            // keluarga bisa kebetulan memakai PIN sama, dan perangkat nyasar.
            $pin_baru = ganti_pin_keluarga($rid);
            $pesan = 'PIN baru dibuat. Catat sekarang, hanya tampil sekali.';
        } else {
            $baru = preg_replace('/\D/', '', (string)($_POST['pin_baru'] ?? ''));
            if (strlen($baru) < 6) {
                $galat = 'PIN baru minimal 6 angka.';
            } elseif (pin_dipakai($baru, $rid)) {
                // Sengaja tidak menyebut alasannya.
                $galat = 'PIN itu tidak bisa dipakai. Pilih yang lain.';
            } else {
                simpan_pin($rid, $baru);
                $pesan = 'PIN diganti.';
            }
        }

    } elseif ($aksi === 'hapus_keluarga' && !$admin) {
        $ketik = trim((string)($_POST['konfirmasi'] ?? ''));
        if (mb_strtolower($ketik) !== mb_strtolower((string)$rumah['nama'])) {
            $galat = 'Nama keluarga yang diketik tidak sama. Tidak ada yang dihapus.';
        } else {
            hapus_keluarga($rid);
            pasang_cookie(COOKIE_PERANGKAT, '', -1);
            pasang_cookie(COOKIE_PROFIL, '', -1);
            tutup_pin();
            header('Location: sambung.php?dihapus=1');
            exit;
        }

    } elseif ($aksi === 'lupakan') {
        $pid = (int)($_POST['perangkat'] ?? 0);
        jalan('DELETE FROM perangkat WHERE id = ? AND rumah_id = ?', [$pid, $rid]);
        $pesan = 'Perangkat dilupakan. Perangkat itu akan diminta PIN lagi.';

    } elseif ($aksi === 'kunci') {
        tutup_pin();
        header('Location: index.php');
        exit;
    }
}

$profil = ambil('SELECT * FROM profil WHERE rumah_id = ? ORDER BY jenis, urutan, nama', [$rid]);
$perangkat = ambil('SELECT * FROM perangkat WHERE rumah_id = ? ORDER BY terakhir IS NULL, terakhir DESC', [$rid]);
$bukti = ambil1('SELECT COUNT(*) AS n, COALESCE(SUM(ukuran),0) AS bita FROM bukti b
                   JOIN profil p ON p.id = b.profil_id WHERE p.rumah_id = ?', [$rid])
       ?: ['n' => 0, 'bita' => 0];

kepala('Setelan', null, $rumah['nama']);
?>
<div class="body">
  <?php if ($pesan): ?><div class="kabar"><?= h($pesan) ?></div><?php endif; ?>
  <?php if ($galat): ?><div class="galat"><?= h($galat) ?></div><?php endif; ?>

  <div class="sechead"><h2>Rumah</h2></div>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <input type="hidden" name="aksi" value="rumah">
    <div class="field"><span class="lbl">Nama rumah</span><input name="nama" value="<?= h($rumah['nama']) ?>"></div>
    <div class="row">
      <label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer">
        <input type="checkbox" name="bunyi" value="1" <?= (int)$rumah['bunyi'] ? 'checked' : '' ?> style="width:18px;height:18px;margin-top:2px">
        <span><span class="t">Bunyi di layar selesai sesi</span>
        <span class="m">Nada pendek dan konfeti setelah sesi ditutup</span></span>
      </label>
    </div>
    <div class="row">
      <label style="display:flex;gap:10px;align-items:flex-start;cursor:pointer">
        <input type="checkbox" name="rekam_suara" value="1" <?= (int)$rumah['rekam_suara'] ? 'checked' : '' ?> style="width:18px;height:18px;margin-top:2px">
        <span><span class="t">Rekam suara sebagai bukti</span>
        <span class="m">10 detik pada satu ayat acak, ada aba-aba, hapus otomatis 30 hari</span></span>
      </label>
    </div>
    <p class="hint">Bunyi sengaja tidak pernah dimainkan di layar murajaah. Bunyi permainan menimpa
    bacaan itu tidak pantas dan mengganggu hafalan, jadi semuanya ditaruh setelah sesi ditutup.</p>
    <div class="btnrow"><button class="btn pri" type="submit">Simpan</button></div>
  </form>

  <div class="sechead"><h2>Profil</h2><span><?= count($profil) ?></span></div>
  <?php foreach ($profil as $p): ?>
    <div class="row">
      <div style="display:flex;gap:12px;align-items:center">
        <?= avatar_svg((string)$p['avatar'], (int)$p['kulit'], 52, (string)$p['warna']) ?>
        <div style="flex:1">
          <div class="t"><?= h($p['nama']) ?> <span class="pill"><?= h($p['jenis']) ?></span></div>
          <div class="m"><?= h(BENTUK[(string)$p['avatar']] ?? '') ?> · kulit <?= (int)$p['kulit'] ?></div>
        </div>
        <form method="post" style="margin:0">
          <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
          <input type="hidden" name="aksi" value="nonaktif">
          <input type="hidden" name="pid" value="<?= (int)$p['id'] ?>">
          <button class="btn sm" type="submit"><?= (int)$p['aktif'] ? 'aktif' : 'nonaktif' ?></button>
        </form>
      </div>
      <form method="post" style="margin-top:10px">
        <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
        <input type="hidden" name="aksi" value="rupa">
        <input type="hidden" name="pid" value="<?= (int)$p['id'] ?>">
        <div class="rupa">
          <?php foreach (pilihan_avatar() as $o):
            $pilih = $o['bentuk'] === $p['avatar'] && $o['kulit'] === (int)$p['kulit']; ?>
            <label class="rupa-p<?= $pilih ? ' pilih' : '' ?>">
              <input type="radio" name="bentuk" value="<?= h($o['bentuk']) ?>" <?= $pilih ? 'checked' : '' ?>
                     data-kulit="<?= $o['kulit'] ?>" hidden>
              <?= avatar_svg($o['bentuk'], $o['kulit'], 40, (string)$p['warna']) ?>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="btnrow">
          <div class="field" style="flex:1 1 110px;margin:0"><span class="lbl">Bentuk</span>
            <select name="bentuk">
              <?php foreach (BENTUK as $b => $ket): ?>
                <option value="<?= h($b) ?>"<?= $b === $p['avatar'] ? ' selected' : '' ?>><?= h($ket) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="field" style="flex:1 1 90px;margin:0"><span class="lbl">Warna kulit</span>
            <select name="kulit">
              <?php foreach (array_keys(KULIT) as $k): ?>
                <option value="<?= $k ?>"<?= $k === (int)$p['kulit'] ? ' selected' : '' ?>><?= $k ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="field" style="flex:1 1 110px;margin:0"><span class="lbl">Warna baju</span>
            <select name="warna">
              <?php foreach (WARNA as $w): ?>
                <option value="<?= h($w) ?>"<?= $w === $p['warna'] ? ' selected' : '' ?>><?= h($w) ?></option>
              <?php endforeach; ?>
            </select></div>
          <button class="btn sm pri" type="submit" style="flex:0 0 auto;align-self:flex-end">Simpan</button>
        </div>
      </form>
    </div>
  <?php endforeach; ?>

  <div class="sechead" id="tambah"><h2>Tambah profil</h2></div>
  <form method="post" style="margin-top:4px">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <input type="hidden" name="aksi" value="tambah">
    <div class="field"><span class="lbl">Nama</span><input name="pnama" required></div>
    <div class="field"><span class="lbl">Jenis</span>
      <select name="jenis"><option value="anak">Anak</option><option value="ortu">Orang tua</option></select></div>
    <div class="field"><span class="lbl">Bentuk</span>
      <select name="bentuk"><?php foreach (BENTUK as $b => $ket): ?><option value="<?= h($b) ?>"><?= h($ket) ?></option><?php endforeach; ?></select></div>
    <div class="field"><span class="lbl">Warna kulit, 1 paling gelap sampai 5 paling terang</span>
      <select name="kulit"><?php foreach (array_keys(KULIT) as $k): ?><option value="<?= $k ?>"<?= $k===3?' selected':'' ?>><?= $k ?></option><?php endforeach; ?></select></div>
    <div class="field"><span class="lbl">Warna baju atau kerudung</span>
      <select name="warna"><?php foreach (WARNA as $w): ?><option value="<?= h($w) ?>"><?= h($w) ?></option><?php endforeach; ?></select></div>
    <div class="rupa" style="margin-bottom:12px">
      <?php foreach (pilihan_avatar() as $o): ?>
        <span class="rupa-p"><?= avatar_svg($o['bentuk'], $o['kulit'], 40, WARNA[0]) ?></span>
      <?php endforeach; ?>
    </div>
    <div class="btnrow"><button class="btn pri" type="submit">Tambah profil</button></div>
  </form>

  <div class="sechead"><h2>Perangkat yang diingat</h2><span><?= count($perangkat) ?></span></div>
  <?php foreach ($perangkat as $d): ?>
    <div class="row">
      <div class="t"><?= h($d['nama']) ?></div>
      <div class="m">dipakai <?= $d['terakhir'] ? h(date('d M Y H:i', strtotime($d['terakhir']))) : 'belum pernah' ?>
        · berlaku sampai <?= h(date('d M Y', strtotime($d['kedaluwarsa']))) ?></div>
      <form method="post" style="margin-top:8px">
        <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
        <input type="hidden" name="aksi" value="lupakan">
        <input type="hidden" name="perangkat" value="<?= (int)$d['id'] ?>">
        <button class="btn sm" type="submit">Lupakan perangkat ini</button>
      </form>
    </div>
  <?php endforeach; ?>
  <p class="hint">Kalau HP hilang atau dipinjam orang, lupakan perangkatnya di sini. Perangkat itu
  akan diminta PIN lagi sebelum bisa dipakai.</p>

  <div class="sechead"><h2>Ganti PIN</h2></div>
  <?php if ($pin_baru): ?>
    <div class="kartu-pin">
      <div class="m">PIN keluarga yang baru</div>
      <div class="pin-besar"><?= h(format_pin($pin_baru)) ?></div>
      <p class="hint">Catat sekarang. Setelah halaman ini ditutup, PIN ini tidak bisa dilihat lagi.
      Perangkat yang sudah tersambung tetap tersambung.</p>
    </div>
  <?php endif; ?>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <input type="hidden" name="aksi" value="pin">
    <div class="field"><span class="lbl">PIN lama</span><input name="pin_lama" inputmode="numeric" autocomplete="off" required></div>
    <?php if ($admin): ?>
      <div class="field"><span class="lbl">PIN baru, minimal 6 angka</span><input name="pin_baru" inputmode="numeric" autocomplete="off" required></div>
      <div class="btnrow"><button class="btn pri" type="submit">Ganti PIN</button></div>
    <?php else: ?>
      <p class="hint">PIN baru dibuatkan sistem, delapan angka acak, supaya tidak pernah sama
      dengan PIN keluarga lain.</p>
      <div class="btnrow"><button class="btn pri" type="submit">Buat PIN baru</button></div>
    <?php endif; ?>
  </form>

  <div class="sechead"><h2>Penyimpanan rekaman</h2></div>
  <div class="row">
    <div class="t"><?= (int)$bukti['n'] ?> berkas · <?= round(((int)$bukti['bita'])/1048576, 2) ?> MB</div>
    <div class="m">Dihapus otomatis setelah <?= (int)(cfg()['bukti_hari'] ?? 30) ?> hari<?= $admin
        ? ' · folder ' . h(folder_bukti()) : '' ?></div>
  </div>

  <?php if (!$admin): ?>
  <div class="sechead"><h2>Hapus keluarga</h2></div>
  <div class="row">
    <?php if ($setuju): ?>
      <div class="m">Persetujuan diberikan oleh <?= h((string)$setuju['nama_ortu']) ?>
      (<?= h((string)$setuju['hubungan']) ?>), <?= h(date('d M Y', strtotime((string)$setuju['dibuat']))) ?>,
      rekaman suara <?= (int)$setuju['setuju_suara'] ? 'disetujui' : 'tidak disetujui' ?>.
      <a href="privasi.php">Pemberitahuan privasi</a></div>
    <?php endif; ?>
  </div>
  <details class="ubah">
    <summary>Hapus keluarga ini dan semua datanya</summary>
    <form method="post">
      <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
      <input type="hidden" name="aksi" value="hapus_keluarga">
      <p class="hint">Semua profil, catatan murajaah, dan rekaman keluarga ini dihapus permanen dari
      server, dan semua perangkat terputus. Ini juga cara mencabut persetujuan. Ketik
      <b><?= h((string)$rumah['nama']) ?></b> untuk memastikan.</p>
      <div class="field"><input name="konfirmasi" autocomplete="off" required></div>
      <div class="btnrow"><button class="btn sm bahaya" type="submit">Hapus permanen</button></div>
    </form>
  </details>
  <?php endif; ?>

  <div class="btnrow" style="margin-top:18px">
    <form method="post" style="flex:1 1 auto">
      <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
      <input type="hidden" name="aksi" value="kunci">
      <button class="btn" type="submit" style="width:100%">Kunci area orang tua</button>
    </form>
    <a class="btn sm" href="ortu.php">Kembali</a>
  </div>
</div>
<?php kaki();
