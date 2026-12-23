# TasmiMu

Aplikasi murajaah hafalan Al-Qur'an untuk keluarga. Anak, ayah, dan ibu
mengulang hafalan dengan teks yang ditutup sedikit demi sedikit; ayat yang
tersendat muncul lagi untuk diulang, dan semuanya tercatat untuk disimak
orang tua.

PHP 8 + MariaDB, tanpa kerangka kerja. Berjalan di XAMPP untuk pengembangan
dan di Nginx + PHP-FPM untuk server.

## Fitur

- **Lima tingkat bantuan**, dari mudah ke sulit: baca, gundul, acak, awal
  ayat, kabur. Tingkat bisa diganti di tengah sesi tanpa mengulang, dan
  deretan tombolnya menempel di atas saat layar digulir.
- **Antrean ulang berjarak.** Ayat yang tersendat muncul lagi 1, 3, 7, 14,
  dan 30 hari kemudian; tersendat lagi memundurkan satu tahap.
- **Naik turun tingkat otomatis** per juz, berdasarkan rasio bantuan.
  Sesi yang terlalu cepat atau sempat turun ke tingkat lebih mudah tidak ikut
  menaikkan tingkat.
- **Tiga jawaban per ayat**: lancar, ragu, ulangi. Laporan diri yang jujur,
  sekaligus mengukur waktu baca per ayat.
- **Arti per ayat** (terjemahan Kemenag) kecil di bawah ayat, bisa
  disembunyikan.
- **Profil tanpa sandi.** Anak cukup mengetuk wajahnya. Perangkat diingat;
  PIN keluarga hanya menjaga area orang tua.
- **Area orang tua**: simakan, target, antrean, tingkat per juz, rekaman
  bacaan (kalau diizinkan), rekaman suara adab sendiri, dan pemeriksaan
  kutipan motivasi sebelum tampil ke anak.
- **Banyak keluarga di satu server**, data terpisah per keluarga, dengan
  persetujuan orang tua sebelum profil anak dibuat. Pendaftaran mandiri bisa
  dibuka atau ditutup pengelola, dengan kuota jumlah orang.
- **Panduan** di dalam aplikasi (`panduan.php`) dan pemberitahuan privasi
  (`privasi.php`).

## Hal yang dijaga di kode

- Mulai tingkat acak, awal ayat, dan kabur, teks kata yang tertutup tidak
  dikirim ke halaman. Teksnya baru datang lewat `api/buka.php` saat kata
  diketuk, sekalian dicatat sebagai bantuan.
- Tidak ada bunyi di layar murajaah. Suara adab (ta'awudz, basmalah) diputar
  sebelum mushaf dibuka, hamdalah setelah sesi ditutup.
- Lafal Arab ayat tidak pernah diketik tangan: kutipan ayat diambil dari tabel
  hasil impor. Hadits harus diperiksa orang tua dulu sebelum tampil.
- PIN yang salah berulang kali mengunci sementara, per alamat pemanggil.

## Memasang di komputer sendiri (XAMPP)

1. Salin `deploy/config.php.contoh` menjadi `config.php`, isi setelan basis
   data.
2. Jalankan migrasi (termasuk `db/schema.sql`):

       C:\xampp\php\php.exe tools\migrasi.php --jalan

3. Unduh teks Al-Qur'an dari Tanzil sesuai petunjuk `data/BACA-DULU.txt`,
   lalu impor:

       C:\xampp\php\php.exe tools\import_quran.php
       C:\xampp\php\php.exe tools\cek_impor.php
       C:\xampp\php\php.exe tools\potong_ayat.php
       C:\xampp\php\php.exe tools\isi_motivasi.php

4. Pilihan: unduh terjemahan dan impor dengan `tools\import_terjemah.php`
   (lihat `data/BACA-DULU.txt`).
5. Buka `index.php`. Kalau belum ada rumah, aplikasi membuka `pasang.php`.
   Rumah pertama yang dipasang menjadi pengelola.

Langkah pemasangan di server (Nginx, HTTPS, pembaruan) ada di
`deploy/LANGKAH.md`, contoh vhost di `deploy/tasmimu.conf`.

## Data yang tidak ikut repositori

Repositori ini hanya berisi kode. Yang sengaja tidak disertakan:

- teks Al-Qur'an dan metadata dari Tanzil, serta berkas terjemahan; diunduh
  sendiri ke folder `data/`;
- `config.php` dan semua data keluarga di basis data.

## Sumber teks dan lisensinya

- **Teks Al-Qur'an**: Tanzil Project (tanzil.net), Creative Commons
  Attribution 3.0. Teks disimpan apa adanya; versi tanpa harakat diambil dari
  varian yang disediakan Tanzil. Kreditnya tampil di kaki setiap halaman dan
  tidak boleh dihapus.
- **Arti per ayat**: terjemahan Kementerian Agama RI (id.indonesian) dari
  Tanzil, hanya untuk keperluan non-komersial. Untuk pemakaian komersial,
  ganti dengan terjemahan Kemenag dari QuranEnc.com sesuai syaratnya.
- **Hadits**: lafal dan nomor dicocokkan ke sunnah.com, dorar.net, dan
  hadeethenc.com.

## Lisensi

Kode aplikasi berlisensi MIT, lihat `LICENSE`. Lisensi ini tidak mencakup
teks Al-Qur'an, terjemahan, dan hadits, yang mengikuti ketentuan sumbernya
masing-masing.

created : priyatnosusilo-2026
