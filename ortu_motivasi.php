<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/motivasi.php';

/**
 * Tempat orang tua memeriksa kutipan sebelum anaknya melihatnya.
 *
 * Ayat bawaan sudah bertanda diperiksa karena teks Arabnya diambil langsung
 * dari tabel ayat hasil impor Tanzil. Hadits bawaan belum: nomor dan lafalnya
 * harus dicek sendiri di kitab sumbernya. Selama belum ditandai, hadits itu
 * hanya ada di halaman ini dan tidak pernah sampai ke layar anak.
 *
 * Catatan untuk nanti: kutipan bawaan disimpan dengan rumah_id NULL, jadi
 * dipakai bersama semua rumah di pemasangan ini. Selama satu pemasangan satu
 * keluarga, itu persis yang diinginkan. Kalau suatu saat satu server dipakai
 * banyak keluarga, baris bawaan perlu disalin dulu per rumah.
 */

$rumah = wajib_ortu();
$rid   = (int)$rumah['id'];
$admin = (int)$rumah['admin'] === 1;
$pesan = $galat = '';

/**
 * Baris yang boleh DIUBAH rumah ini.
 *
 * Kutipan bawaan (rumah_id NULL) dipakai bersama semua keluarga, jadi hanya
 * pengelola yang boleh memeriksa, mengubah, atau mematikannya. Keluarga
 * tetangga cuma boleh mengubah kutipan buatannya sendiri. Tanpa batas ini,
 * satu keluarga bisa mengubah kutipan yang dilihat anak keluarga lain.
 */
function motivasi_milik(int $id, int $rid, bool $admin): ?array
{
    if ($admin) {
        return ambil1('SELECT * FROM motivasi WHERE id = ? AND (rumah_id IS NULL OR rumah_id = ?)',
                      [$id, $rid]);
    }
    return ambil1('SELECT * FROM motivasi WHERE id = ? AND rumah_id = ?', [$id, $rid]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    periksa_csrf($_POST['csrf'] ?? null);
    $aksi = $_POST['aksi'] ?? '';
    $id   = (int)($_POST['id'] ?? 0);

    if ($aksi === 'periksa' || $aksi === 'batal_periksa') {
        if (motivasi_milik($id, $rid, $admin)) {
            $n = $aksi === 'periksa' ? 1 : 0;
            jalan('UPDATE motivasi SET diperiksa = ? WHERE id = ?', [$n, $id]);
            $pesan = $n ? 'Ditandai sudah diperiksa. Sekarang bisa tampil ke anak.'
                        : 'Tanda periksa dicabut. Tidak tampil ke anak lagi.';
        }

    } elseif ($aksi === 'aktif') {
        if (motivasi_milik($id, $rid, $admin)) {
            jalan('UPDATE motivasi SET aktif = 1 - aktif WHERE id = ?', [$id]);
            $pesan = 'Diubah.';
        }

    } elseif ($aksi === 'ubah') {
        $m = motivasi_milik($id, $rid, $admin);
        $arti = trim((string)($_POST['arti'] ?? ''));
        $sumber = trim((string)($_POST['sumber'] ?? ''));
        $arab = trim((string)($_POST['arab'] ?? ''));
        if (!$m) {
            $galat = 'Kutipan tidak ditemukan.';
        } elseif ($arti === '' || $sumber === '') {
            $galat = 'Arti dan sumber wajib diisi.';
        } else {
            jalan('UPDATE motivasi SET arti = ?, sumber = ?, arab = ? WHERE id = ?',
                  [$arti, $sumber, $arab === '' ? null : $arab, $id]);
            $pesan = 'Kutipan disimpan. Tanda periksanya tidak ikut berubah.';
        }

    } elseif ($aksi === 'tambah') {
        $kat = kategori_sah((string)($_POST['kategori'] ?? 'anak'));
        $arti = trim((string)($_POST['arti'] ?? ''));
        $sumber = trim((string)($_POST['sumber'] ?? ''));
        $arab = trim((string)($_POST['arab'] ?? ''));
        if ($arti === '' || $sumber === '') {
            $galat = 'Arti dan sumber wajib diisi.';
        } else {
            jalan('INSERT INTO motivasi (rumah_id, kategori, arab, arti, sumber, diperiksa, aktif, urutan)
                   VALUES (?,?,?,?,?,1,1,200)',
                  [$rid, $kat, $arab === '' ? null : $arab, $arti, $sumber]);
            $pesan = 'Kutipan ditambahkan.';
        }

    } elseif ($aksi === 'hapus') {
        $m = ambil1('SELECT * FROM motivasi WHERE id = ? AND rumah_id = ?', [$id, $rid]);
        if ($m) {
            jalan('DELETE FROM motivasi WHERE id = ?', [$id]);
            $pesan = 'Kutipan dihapus.';
        } else {
            $galat = 'Kutipan bawaan tidak bisa dihapus. Matikan saja kalau tidak dipakai.';
        }
    }
}

$menunggu = $admin ? motivasi_menunggu($rid) : 0;

kepala('Kutipan motivasi', null, $menunggu . ' menunggu diperiksa');
?>
<div class="body">
  <?php if ($pesan): ?><div class="kabar ok"><?= h($pesan) ?></div><?php endif; ?>
  <?php if ($galat): ?><div class="kabar bad"><?= h($galat) ?></div><?php endif; ?>

  <?php if ($menunggu > 0): ?>
    <div class="kabar"><b><?= $menunggu ?> kutipan menunggu Anda periksa.</b> Semuanya hadits.
    Nomor dan lafal hadits tidak ditulis dari ingatan, jadi tidak ada satu pun yang tampil ke anak
    sebelum Anda cek sendiri di kitab sumbernya dan menekan Sudah diperiksa. Ada dua yang derajatnya
    memang diperdebatkan ulama, dan itu ditulis apa adanya di catatannya.</div>
  <?php else: ?>
    <div class="kabar ok">Tidak ada yang menunggu. Semua kutipan aktif sudah Anda periksa.</div>
  <?php endif; ?>

<?php foreach (KATEGORI_MOTIVASI as $kat => $judul):
    $baris = motivasi_daftar($kat, $rid, false);
    $siap  = count(array_filter($baris, fn($b) => (int)$b['diperiksa'] === 1 && (int)$b['aktif'] === 1)); ?>
  <div class="sechead"><h2><?= h($judul) ?></h2><span><?= $siap ?> siap dari <?= count($baris) ?></span></div>
  <?php if (!$baris): ?>
    <p class="hint">Belum ada kutipan untuk bagian ini.</p>
  <?php endif; ?>
  <?php foreach ($baris as $m): $milik = $m['rumah_id'] !== null; $boleh = $admin || $milik;
        // Keluarga tetangga tidak perlu melihat hadits yang belum diperiksa
        // pengelola: toh tidak akan tampil ke anaknya, dan bukan urusannya.
        if (!$admin && !$milik && !(int)$m['diperiksa']) { continue; } ?>
    <div class="kutip<?= (int)$m['diperiksa'] ? '' : ' tunggu' ?><?= (int)$m['aktif'] ? '' : ' mati' ?>">
      <?php if (!empty($m['arab'])): ?>
        <div class="motiv-ar" dir="rtl" lang="ar"><?= h((string)$m['arab']) ?></div>
      <?php endif; ?>
      <div class="t"><?= h((string)$m['arti']) ?></div>
      <div class="m"><?= h((string)$m['sumber']) ?>
        <?php if (!(int)$m['diperiksa']): ?><span class="pill w">belum diperiksa</span><?php endif; ?>
        <?php if (!(int)$m['aktif']): ?><span class="pill">dimatikan</span><?php endif; ?>
        <?php if ($milik): ?><span class="pill g">buatan sendiri</span><?php endif; ?>
      </div>
      <?php if (!empty($m['catatan'])): ?>
        <div class="m" style="color:#B4442E"><?= h((string)$m['catatan']) ?></div>
      <?php endif; ?>

      <?php if ($boleh): ?>
      <div class="btnrow" style="margin:8px 0 0">
        <form method="post" style="margin:0">
          <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
          <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <input type="hidden" name="aksi" value="<?= (int)$m['diperiksa'] ? 'batal_periksa' : 'periksa' ?>">
          <button class="btn sm<?= (int)$m['diperiksa'] ? '' : ' pri' ?>" type="submit">
            <?= (int)$m['diperiksa'] ? 'Cabut tanda periksa' : 'Sudah diperiksa' ?></button>
        </form>
        <form method="post" style="margin:0">
          <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
          <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <input type="hidden" name="aksi" value="aktif">
          <button class="btn sm" type="submit"><?= (int)$m['aktif'] ? 'Matikan' : 'Nyalakan' ?></button>
        </form>
        <?php if ($milik): ?>
        <form method="post" style="margin:0">
          <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
          <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <input type="hidden" name="aksi" value="hapus">
          <button class="btn sm" type="submit">Hapus</button>
        </form>
        <?php endif; ?>
      </div>

      <details class="ubah">
        <summary>Ubah teksnya</summary>
        <form method="post">
          <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
          <input type="hidden" name="id" value="<?= (int)$m['id'] ?>">
          <input type="hidden" name="aksi" value="ubah">
          <div class="field"><span class="lbl">Teks Arab, boleh dikosongkan</span>
            <textarea name="arab" rows="2" dir="rtl" lang="ar"><?= h((string)($m['arab'] ?? '')) ?></textarea></div>
          <div class="field"><span class="lbl">Arti</span>
            <textarea name="arti" rows="3" required><?= h((string)$m['arti']) ?></textarea></div>
          <div class="field"><span class="lbl">Sumber</span>
            <input type="text" name="sumber" value="<?= h((string)$m['sumber']) ?>" required></div>
          <div class="btnrow"><button class="btn pri sm" type="submit">Simpan</button></div>
        </form>
      </details>
      <?php else: ?>
        <div class="m" style="margin-top:6px">Kutipan bawaan, diatur pengelola.</div>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
<?php endforeach; ?>

  <div class="sechead"><h2>Tambah kutipan sendiri</h2></div>
  <form method="post">
    <input type="hidden" name="csrf" value="<?= h(token_csrf()) ?>">
    <input type="hidden" name="aksi" value="tambah">
    <div class="field"><span class="lbl">Tampil di</span>
      <select name="kategori">
        <?php foreach (KATEGORI_MOTIVASI as $k => $j): ?>
          <option value="<?= h($k) ?>"><?= h($j) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="field"><span class="lbl">Teks Arab, boleh dikosongkan</span>
      <textarea name="arab" rows="2" dir="rtl" lang="ar"></textarea></div>
    <div class="field"><span class="lbl">Arti</span><textarea name="arti" rows="3" required></textarea></div>
    <div class="field"><span class="lbl">Sumber</span>
      <input type="text" name="sumber" placeholder="QS Al-Qamar 54:17 atau HR Bukhari no. ..." required></div>
    <div class="btnrow"><button class="btn pri" type="submit">Tambahkan</button></div>
    <p class="hint">Kutipan yang Anda tulis sendiri langsung bertanda sudah diperiksa.</p>
  </form>

  <div class="btnrow" style="margin-top:18px">
    <a class="btn sm" href="ortu.php">Kembali</a>
    <a class="btn sm" href="ortu_suara.php">Suara adab</a>
  </div>
</div>
<?php kaki();
