<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/keluarga.php';

/**
 * Pemberitahuan privasi. Terbuka untuk siapa saja, tanpa PIN, supaya orang
 * tua bisa membacanya sebelum memutuskan ikut.
 *
 * Isinya harus jujur, termasuk bagian yang kurang enak dibaca: pengelola
 * server secara teknis bisa membuka basis data. Kalimat seperti "data Anda
 * aman dan hanya bisa dilihat Anda" tidak benar untuk aplikasi yang
 * dijalankan orang lain, jadi tidak ditulis.
 *
 * Kalau isi halaman ini berubah secara berarti, naikkan VERSI_PERSETUJUAN di
 * inc/keluarga.php, supaya catatan persetujuan menunjuk teks yang benar.
 */

$pengelola = nama_pengelola();
$kontak    = trim(setelan('pengelola_kontak'));
$hari      = (int)(cfg()['bukti_hari'] ?? 30);

kepala('Privasi', null, 'versi ' . VERSI_PERSETUJUAN);
?>
<div class="body teks">
  <h2>Pemberitahuan privasi TasmiMu</h2>
  <p>TasmiMu adalah aplikasi murajaah hafalan Al-Qur'an untuk keluarga. Halaman ini menjelaskan
  data apa yang disimpan tentang anak Anda, siapa yang bisa melihatnya, dan bagaimana
  menghapusnya. Mohon dibaca sebelum menyetujui.</p>

  <h3>Siapa pengelolanya</h3>
  <p>Aplikasi ini dijalankan oleh <b><?= h($pengelola) ?></b>, perorangan, bukan perusahaan. Keluarga
  bisa mendaftar sendiri atau diundang pengelola. Tidak dipungut biaya.<?php if ($kontak !== ''): ?>
  Kontak pengelola: <b><?= h($kontak) ?></b>.<?php endif; ?></p>

  <h3>Data yang disimpan</h3>
  <ul>
    <li>Nama panggilan orang tua dan anak, serta pilihan avatar. Nama lengkap tidak diperlukan.</li>
    <li>Catatan murajaah: surah dan ayat yang dibaca, tanggal dan jam, lama membaca tiap ayat,
      tombol lancar, ragu, atau ulangi yang ditekan anak, dan bantuan yang dibuka.</li>
    <li>Catatan simakan yang Anda tulis sendiri sebagai orang tua.</li>
    <li>Rekaman suara bacaan anak, <b>hanya kalau Anda menyetujuinya</b> dan menyalakannya. Satu
      rekaman sekitar 10 detik per sesi, terhapus otomatis setelah <?= $hari ?> hari.</li>
    <li>Rekaman suara adab, seperti basmalah dan hamdalah, kalau Anda sendiri merekamnya.</li>
    <li>Tanda perangkat: kode acak yang disimpan di peramban, supaya anak tidak perlu masuk
      dengan sandi tiap kali membuka.</li>
    <li>Kalau keluarga mendaftar sendiri: sidik acak dari alamat jaringan saat mendaftar, untuk
      membatasi pendaftaran dari satu jaringan. Alamat jaringannya sendiri tidak disimpan.</li>
  </ul>

  <h3>Yang tidak disimpan</h3>
  <p>Foto, wajah, lokasi, nomor HP, email, tanggal lahir, alamat, dan nama sekolah tidak diminta
  dan tidak disimpan.</p>

  <h3>Siapa yang bisa melihat</h3>
  <ul>
    <li>Keluarga Anda sendiri, lewat perangkat yang sudah disambungkan dengan PIN keluarga.</li>
    <li>Keluarga lain di aplikasi ini <b>tidak bisa</b> melihat data keluarga Anda.</li>
    <li>Pengelola server, secara teknis, bisa membuka basis data. Di layar pengelola yang tampil
      hanya nama keluarga dan angka jumlah (anak, perangkat, sesi), bukan nama anak atau catatan
      hafalannya. Pengelola hanya membuka data
      untuk memperbaiki masalah, atau atas permintaan Anda.</li>
  </ul>

  <h3>Disimpan di mana dan untuk apa</h3>
  <p>Di server milik pengelola, di Jakarta, Indonesia. Data hanya dipakai untuk menjalankan
  aplikasi ini: menampilkan hafalan, menjadwalkan ulang ayat yang macet, dan rekap untuk orang
  tua. Data tidak dijual, tidak dipakai untuk iklan, dan tidak dibagikan ke pihak lain.</p>

  <h3>Berapa lama</h3>
  <p>Selama keluarga Anda terdaftar. Rekaman suara bukti dihapus otomatis setelah <?= $hari ?>
  hari. Begitu keluarga dihapus, semua datanya ikut terhapus, termasuk berkas rekaman.</p>

  <h3>Hak Anda</h3>
  <ul>
    <li>Melihat dan mengubah data keluarga Anda kapan saja di area orang tua.</li>
    <li>Mematikan rekaman suara kapan saja di Setelan.</li>
    <li>Menghapus seluruh data keluarga sendiri, lewat Setelan, bagian Hapus keluarga, atau
      dengan meminta ke pengelola. Mencabut persetujuan berarti menghapus keluarga.</li>
  </ul>

  <h3>Kalau terjadi kebocoran</h3>
  <p>Kalau pengelola mengetahui data bocor atau diakses orang yang tidak berhak, pengelola akan
  memberi tahu keluarga yang terdampak secepatnya.</p>

  <p class="hint">Versi <?= h(VERSI_PERSETUJUAN) ?>. Teks Al-Qur'an dari Tanzil Project.</p>

  <div class="btnrow" style="margin-top:14px">
    <a class="btn sm" href="javascript:history.back()">Kembali</a>
  </div>
</div>
<?php kaki();
