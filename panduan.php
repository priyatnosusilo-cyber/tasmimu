<?php
declare(strict_types=1);
require_once __DIR__ . '/inc/layout.php';
require_once __DIR__ . '/inc/tingkat.php';
require_once __DIR__ . '/inc/antrean.php';
require_once __DIR__ . '/inc/keluarga.php';

/**
 * Panduan (wiki) TasmiMu. Terbuka untuk siapa saja, tanpa PIN, supaya orang
 * tua bisa membacanya sebelum menyambung perangkat.
 *
 * Angka di halaman ini diambil dari konstanta di kode (JARAK_TAHAP,
 * NAIK_AMBANG, AMBANG_MACET, dan seterusnya), bukan diketik ulang. Kalau
 * aturannya diubah, panduannya ikut berubah sendiri.
 *
 * Contoh tangga tingkat memakai Al-Fatihah ayat 2 dari tabel kata, lewat
 * muatan_kata() yang sama dengan layar murajaah. Teks Arab tidak diketik.
 */

$contoh = [];
try {
    $ay = ambil1('SELECT id FROM ayat WHERE surah_id = 1 AND nomor = 2');
    if ($ay) {
        $kata = ambil(
            'SELECT id, ayat_id, urutan, teks, teks_polos, huruf_awal, jenis
               FROM kata WHERE ayat_id = ? ORDER BY urutan',
            [(int)$ay['id']]
        );
        if ($kata) {
            foreach (URUT_TINGKAT as $t) {
                $contoh[$t] = muatan_kata($kata, $t, 50);
            }
        }
    }
} catch (Throwable $e) {
    $contoh = [];   // teks Qur'an belum diimpor: tangga tampil tanpa contoh
}

$tahap   = JARAK_TAHAP;
$hari    = max(1, (int)(cfg()['bukti_hari'] ?? 30));

$ikon = [
    'lancar' => '<path d="M5 12.5l4.5 4.5L19 7.5"/>',
    'ragu'   => '<path d="M12 5v9"/><circle cx="12" cy="18.6" r="1.4" fill="currentColor" stroke="none"/>',
    'ulangi' => '<path d="M4.5 11a7.5 7.5 0 0 1 13-4.3L19.5 9"/><path d="M19.5 4v5h-5"/><path d="M19.5 13a7.5 7.5 0 0 1-13 4.3L4.5 15"/><path d="M4.5 20v-5h5"/>',
];
function ikon_rasa(string $isi): string
{
    return '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" '
         . 'stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
         . $isi . '</svg>';
}

$bab = [
    'mulai'    => 'Memulai',
    'profil'   => 'Profil keluarga',
    'memilih'  => 'Memilih hafalan',
    'tingkat'  => 'Lima tingkat bantuan',
    'murajaah' => 'Saat murajaah',
    'antrean'  => 'Antrean ulang',
    'naik'     => 'Naik dan turun tingkat',
    'suara'    => 'Suara dan motivasi',
    'riwayat'  => 'Riwayat',
    'ortu'     => 'Area orang tua',
    'tetangga' => 'Keluarga lain dan PIN',
];

kepala('Panduan', null, null, true);
?>
<div class="body wiki">
  <div class="wiki-kepala">
    <h2>Panduan TasmiMu</h2>
    <p>Cara memakai aplikasi, dari menyambung perangkat sampai membaca riwayat. Ketik kata
    di kotak cari untuk langsung ke bagian yang dibutuhkan.</p>
    <label class="wiki-cari">
      <span class="sr">Cari di panduan</span>
      <input type="search" id="wiki-cari" placeholder="Cari, misalnya: antrean, PIN, rekam" autocomplete="off">
    </label>
    <p class="wiki-kosong" id="wiki-kosong" hidden>Tidak ada bagian yang cocok. Coba kata lain.</p>
  </div>

  <nav class="wiki-isi" aria-label="Daftar isi">
    <?php foreach ($bab as $id => $judul): ?>
      <a href="#<?= $id ?>"><?= h($judul) ?></a>
    <?php endforeach; ?>
  </nav>

  <article class="wiki-bab" id="mulai">
    <h3>Memulai</h3>
    <p>Buka TasmiMu, ketuk <b>Daftar sekarang</b>, dan isi nama keluarga. Aplikasi memberi
    satu <b>PIN keluarga</b> 8 angka. Catat PIN itu, lalu isi persetujuan orang tua. HP yang
    dipakai mendaftar langsung tersambung dan diingat, jadi tidak perlu masuk lagi tiap kali
    membuka.</p>
    <p>Untuk HP kedua, misalnya HP ayah atau tablet anak, buka TasmiMu di sana dan ketik PIN
    keluarga yang sama di bagian <b>Sudah terdaftar?</b>.</p>
    <p>Kalau pendaftaran sedang ditutup, PIN keluarga bisa diminta ke pengelola.</p>
    <p>Supaya terasa seperti aplikasi, pilih <b>Tambahkan ke layar utama</b> dari menu
    peramban. Ikon TasmiMu akan muncul di layar HP.</p>
  </article>

  <article class="wiki-bab" id="profil">
    <h3>Profil keluarga</h3>
    <p>Layar pertama menampilkan wajah setiap anggota keluarga. Anak tidak perlu sandi, cukup
    ketuk wajahnya. Ayah dan ibu juga punya profil dan bisa murajaah dengan cara yang sama.</p>
    <p>Untuk menambah profil, ketuk <b>+ Tambah profil</b>, masukkan PIN keluarga, lalu pilih
    nama, avatar, dan warna kulit. Setiap profil punya catatan hafalannya sendiri.</p>
  </article>

  <article class="wiki-bab" id="memilih">
    <h3>Memilih hafalan</h3>
    <p>Cara tercepat: ketik di kotak <b>Cari surah</b>. Bisa nama (ikhlas, yasin, al-mulk),
    nomor surah (67), atau langsung dengan ayatnya (2:255, mulk 1-5). Ketuk hasilnya, surah
    dan rentang ayatnya terisi sendiri.</p>
    <p>Bisa juga lewat tab <b>Per juz</b> dan <b>Per surah</b>. Di bawahnya selalu ada kotak
    <b>Rentang ayat</b>: atur dengan tombol − dan +, atau ketik angkanya. Lalu ketuk
    <b>Mulai murajaah</b>; tulisan kecil di tombol itu menunjukkan ayat yang akan dibaca.</p>
    <p>Rentang yang sering dipakai bisa disimpan dengan tombol <b>Favoritkan</b>. Favorit dan
    rentang yang terakhir dikerjakan muncul di <b>Pintasan</b>, sekali ketuk langsung mulai.
    Paling banyak 8 favorit per profil.</p>
    <p><b>Target hafalan.</b> Orang tua membuat target di menu <b>Target hafalan</b>: per juz
    (misal juz 29 sampai 30) atau per surah, berapa kali murajaah per hari (sampai 100 kali), dan
    berapa ayat sekali murajaah. Di beranda anak, kartu target menunjukkan hitungan hari ini dan
    potongan berikutnya. Tiap selesai, layar selesai langsung menawarkan potongan sesudahnya,
    jadi murajaah puluhan kali sehari tidak perlu bolak-balik ke beranda. Setelah ujung target
    tercapai, potongan kembali ke awal sebagai putaran baru. Target juga bisa dibuat <b>acak</b>:
    potongan dipilih acak, tapi yang paling jarang dimurajaah didahulukan, jadi seluruh target tetap
    kebagian merata. Urut atau acak bisa diganti kapan saja dari menu Target hafalan.</p>
    <p><b>Komitmen dan verifikasi hafalan.</b> Di menu <b>Hafalan</b> orang tua mencatat hafalan yang
    dipegang saat ini (komitmen), per juz atau per surah. Setiap pembaruan disimpan bertanggal, jadi
    naik turunnya terlihat, misalnya 2 juz, lalu 1,5 juz karena ada yang lupa, lalu 5 juz. Verifikasi
    adalah hasil simakan orang tua untuk satu bagian: mutqin, lulus dengan catatan, atau belum lulus,
    lengkap dengan tanggal dan catatannya. Verifikasi berlaku 3 bulan. Angka komitmen dan terverifikasi
    tampil di dashboard orang tua, dihitung dalam juz dan halaman mushaf Madinah.</p>
    <p><b>Komitmen dan aktual.</b> Di dashboard, tiap orang punya dua angka: komitmen (yang dinyatakan
    dipegang) dan aktual. Aktual adalah hasil simakan orang tua ditambah <b>penilaian sendiri</b>.
    Anak (atau siapa pun) bisa menilai hafalannya sendiri lewat kartu <b>Hafalanku</b> di beranda:
    lancar, masih ragu, atau belum hafal. Penilaian sendiri selalu ditulis terpisah dari simakan orang
    tua, dan tidak bisa menghapus simakan orang tua. Kalau satu bagian dinilai lagi, yang dipakai yang terbaru.</p>
    <p>Tingkat bisa diganti lewat kotak <b>Tingkat</b> di bawah tombol Mulai. Kalau tidak
    diganti, aplikasi memakai tingkat terakhir anak di juz itu.</p>
    <p>Kalau ada ayat yang jatuh tempo diulang hari ini, bagian <b>Ayat yang menunggu</b>
    muncul di layar anak. Kerjakan itu dulu.</p>
  </article>

  <article class="wiki-bab" id="tingkat">
    <h3>Lima tingkat bantuan</h3>
    <p>Tingkat menentukan seberapa banyak teks yang ditutup. Makin tinggi tingkatnya, makin
    sedikit teks yang tampak. Contoh di bawah memakai Al-Fatihah ayat 2.</p>
    <ol class="tangga">
      <?php foreach (URUT_TINGKAT as $urut => $t): $info = TINGKAT[$t]; ?>
        <li class="tangga-anak">
          <div class="tangga-ket">
            <span class="tangga-no"><?= $urut + 1 ?></span>
            <span><b><?= h(ucfirst($info['nama'])) ?></b><br><small><?= h($info['ket']) ?></small></span>
          </div>
          <?php if (isset($contoh[$t])): ?>
            <div class="ar tangga-ar" dir="rtl" lang="ar"><?php
              foreach ($contoh[$t] as $k) {
                  if ($k['w']) { echo '<span class="waqaf">' . h($k['t']) . '</span> '; continue; }
                  $kelas = 'w' . (!empty($k['b']) ? ' blur' : '') . ($k['x'] ? ' tutup' : '');
                  echo '<span class="' . $kelas . '">' . h($k['t']) . '</span> ';
              }
            ?></div>
          <?php endif; ?>
        </li>
      <?php endforeach; ?>
    </ol>
    <p class="wiki-catat">Di tingkat acak, awal ayat, dan kabur, kata yang tertutup memang tidak
    dikirim ke HP. Teksnya baru datang saat kata itu diketuk, sehingga tidak bisa diintip.</p>
  </article>

  <article class="wiki-bab" id="murajaah">
    <h3>Saat murajaah</h3>
    <p>Sebelum mushaf terbuka, aplikasi membunyikan ta'awudz dan basmalah kalau orang tua sudah
    merekamnya. Di bagian atas ada dua pilihan cara murajaah: <b>Sendiri</b> dan <b>Disimak</b>.</p>

    <p><b>Sendiri.</b> Semua ayat dianggap lancar sampai ditandai. Kalau tersendat, ketuk
    <b>nomor ayatnya</b>:</p>
    <ul class="wiki-rasa">
      <li><span class="ikon-rasa rasa-lancar"><?= ikon_rasa($ikon['lancar']) ?></span>
        <span><b>Tidak diketuk: lancar.</b> Tidak perlu melakukan apa-apa.</span></li>
      <li><span class="ikon-rasa rasa-ragu"><?= ikon_rasa($ikon['ragu']) ?></span>
        <span><b>Ketuk sekali: ragu.</b> Nomornya menjadi kuning. Dicatat untuk orang tua, dan
        ayatnya tidak masuk antrean kecuali kata yang dibuka di ayat itu <?= AMBANG_MACET ?> atau lebih.</span></li>
      <li><span class="ikon-rasa rasa-ulangi"><?= ikon_rasa($ikon['ulangi']) ?></span>
        <span><b>Ketuk dua kali: ulangi.</b> Nomornya menjadi merah dan ayatnya masuk antrean ulang.
        Ketuk sekali lagi untuk kembali lancar.</span></li>
    </ul>
    <p>Kalau lupa, ketuk kata yang tertutup untuk membukanya. Setiap kata yang dibuka dihitung
    sebagai satu bantuan. Satu ayat otomatis masuk antrean kalau kata yang dibuka di ayat itu
    <?= AMBANG_MACET ?> atau lebih. Setelah selesai membaca, ketuk <b>Selesai sesi</b>.</p>

    <p><b>Disimak.</b> Ayah, ibu, atau kakak memegang HP, dan anak membaca dari hafalan tanpa
    melihat layar. Pilih dulu siapa yang menyimak. Teks tampil penuh untuk penyimak.</p>
    <ul class="wiki-poin">
      <li>Ketuk <b>kata yang salah atau terlewat</b>: kata itu menyala merah. Ketuk lagi untuk membatalkan.</li>
      <li>Tekan lama sebuah kata untuk memilih jenis kesalahannya: lupa, tertukar, makhraj, tajwid, atau waqaf.</li>
      <li>Ayat yang ada kesalahannya masuk antrean ulang. Catatannya tersimpan di simakan bersama nama penyimaknya.</li>
      <li>Sesi disimak tidak mengubah tingkat bantuan, karena teksnya tampil penuh.</li>
    </ul>

    <p><b>Pindah tingkat di tengah sesi.</b> Di mode Sendiri, kalau terasa terlalu sulit atau
    terlalu mudah, ketuk tingkat lain di deretan lima tombol di atas, misalnya dari
    <i>awal ayat</i> ke <i>gundul</i>. Sesi tidak diulang dan jam baca terus berjalan. Deretan
    ini tetap menempel di atas layar saat ayat digulir.</p>
    <p><b>Arti.</b> Arti satu ayat utuh dari terjemahan Kemenag tampil kecil di bawah setiap ayat.
    Ini arti per ayat, bukan arti per kata. Tombol <b>Sembunyikan arti</b> di bawah ayat-ayat
    mematikannya, dan pilihannya diingat untuk profil itu di HP tersebut.</p>
    <p><b>Huruf.</b> Di kanan atas layar murajaah ada tombol <b>Aa Huruf</b>. Ketuk, lalu pilih: Naskh (bawaan), Amiri Quran,
    atau Scheherazade. Pilihannya diingat untuk profil itu di HP tersebut.</p>
  </article>

  <article class="wiki-bab" id="antrean">
    <h3>Antrean ulang</h3>
    <p>Ayat yang tersendat tidak dilupakan. Ayat itu muncul lagi dengan jarak yang makin
    panjang, selama anak bisa membacanya dengan lancar:</p>
    <ol class="jalur" aria-label="Jarak pengulangan">
      <?php foreach ($tahap as $n => $d): ?>
        <li><b><?= $d ?></b><span>hari</span><small>tahap <?= $n ?></small></li>
      <?php endforeach; ?>
      <li class="jalur-lulus"><b>&#10003;</b><span>lulus</span><small>keluar antrean</small></li>
    </ol>
    <p>Kalau ayatnya tersendat lagi saat diulang, ayat itu mundur satu tahap, sehingga muncul
    lebih cepat. Setelah lancar di tahap <?= TAHAP_LULUS ?>, ayatnya keluar dari antrean.</p>
  </article>

  <article class="wiki-bab" id="naik">
    <h3>Naik dan turun tingkat</h3>
    <p>Tingkat dihitung per juz dan diatur otomatis setelah setiap sesi:</p>
    <ul class="wiki-poin">
      <li><b>Naik satu tingkat</b> kalau <?= NAIK_BERTURUT ?> sesi terakhir di juz itu
        masing-masing memakai bantuan tidak lebih dari <?= NAIK_AMBANG ?>% dari jumlah kata.
        Urutannya baca, gundul, acak, awal ayat, lalu kabur sebagai tingkat tersulit.</li>
      <li><b>Turun satu tingkat</b> kalau <?= TURUN_BERTURUT ?> sesi terakhir masing-masing
        memakai bantuan lebih dari <?= TURUN_AMBANG ?>% dari jumlah kata.</li>
      <li><b>Sesi yang sempat pindah ke tingkat lebih mudah</b> tidak ikut menaikkan tingkat,
        karena yang dihitung adalah tingkat termudah yang dipakai di sesi itu.</li>
    </ul>
    <p>Sesi yang terlalu cepat, kurang dari <?= str_replace('.', ',', (string)DETIK_PER_KATA_MIN) ?>
    detik per kata, tetap tersimpan tetapi tidak ikut menentukan naik turun tingkat. Jadi
    menekan tombol asal-asalan tidak membuat tingkat naik.</p>
  </article>

  <article class="wiki-bab" id="suara">
    <h3>Suara dan motivasi</h3>
    <p><b>Suara adab.</b> Orang tua bisa merekam ta'awudz, basmalah, hamdalah, barakallah, dan
    jazakallah dengan suara sendiri. Rekaman ini diputar di awal dan akhir sesi.</p>
    <p><b>Rekam bacaan.</b> Kalau orang tua mengizinkan, anak bisa merekam bacaannya sebagai
    bukti untuk disimak. Rekaman bacaan dihapus otomatis setelah <?= $hari ?> hari.</p>
    <p><b>Motivasi.</b> Kutipan ayat dan hadits tentang keutamaan Al-Qur'an muncul di beberapa
    halaman dan berganti secara berkala. Yang tampil ke anak hanya kutipan yang sudah diperiksa
    orang tua.</p>
  </article>

  <article class="wiki-bab" id="riwayat">
    <h3>Riwayat</h3>
    <p>Setiap sesi tercatat: surah dan ayat, tingkat, lama membaca, jumlah bantuan, dan jawaban
    per ayat. Buka <b>Riwayat</b> dari layar anak untuk melihatnya.</p>
    <p>Penanda <b>hari berturut-turut</b> menghitung hari dengan minimal satu sesi selesai. Kalau
    hari ini belum murajaah, hitungannya masih aman sampai hari berganti.</p>
  </article>

  <article class="wiki-bab" id="ortu">
    <h3>Area orang tua</h3>
    <p>Dibuka dengan PIN keluarga, PIN yang sama dengan saat menyambung perangkat. Anak yang
    tidak tahu PIN tidak bisa masuk ke sini. Di Area orang tua bisa:</p>
    <ul class="wiki-poin">
      <li>menambah, mengubah, atau menghapus profil;</li>
      <li>melihat tingkat per juz, antrean ulang, dan target setiap anak;</li>
      <li>mencatat simakan dan mendengar rekaman bacaan;</li>
      <li>merekam suara adab dan memeriksa kutipan motivasi;</li>
      <li>membuat PIN baru, mengatur izin rekam suara, dan melepas perangkat yang diingat.</li>
    </ul>
    <p>Kalau PIN salah 5 kali, pintunya dikunci sementara, mulai 15 menit. Membuat PIN baru
    tidak memutus perangkat yang sudah tersambung.</p>
  </article>

  <article class="wiki-bab" id="tetangga">
    <h3>Keluarga lain dan PIN</h3>
    <p>Setiap keluarga punya PIN keluarga sendiri, dan data setiap keluarga terpisah: keluarga
    lain tidak bisa melihat profil atau riwayat Anda.</p>
    <p>Jumlah pengguna TasmiMu dibatasi. Kalau kuotanya penuh, pendaftaran baru tertutup
    sampai ada tempat lagi.</p>
    <p>PIN keluarga jangan dibagikan ke luar keluarga. Kalau PIN tersebar, buat PIN baru di
    Area orang tua. Setiap keluarga juga bisa menghapus seluruh datanya sendiri dari sana.</p>
    <p>Data apa saja yang disimpan dan siapa yang bisa melihatnya dijelaskan di
    <a href="privasi.php">pemberitahuan privasi</a>.</p>
  </article>

  <p class="wiki-balik"><a class="btn" href="index.php">Kembali ke aplikasi</a></p>
</div>
<script src="<?= aset('assets/panduan.js') ?>" defer></script>
<?php kaki();
