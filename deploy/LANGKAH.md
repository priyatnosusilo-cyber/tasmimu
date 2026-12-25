# Menaikkan TasmiMu ke tasmimu.kas-ummat.my.id

**Status: SUDAH NAIK 23 Desember 2026.** Jangan ulang Langkah 3 dan 4, basis data
dan teks Qur'an sudah ada. Untuk pembaruan, pakai bagian berikut.

## Pembaruan

Sejak 25 Desember 2026 server menarik kode langsung dari GitHub. Di laptop,
dari `C:\xampp\htdocs\tasmimu`, setelah perubahan diuji dan di-commit:

```powershell
git push
ssh ubuntu@IP-TAILSCALE-SERVER "sudo tasmimu-perbarui"
```

`tasmimu-perbarui` mengambil cadangan basis data ke
`/home/ubuntu/cadangan-harian/tasmimu` (14 terakhir disimpan), menarik kode,
menjalankan `tools/migrasi.php --jalan`, memuat ulang PHP-FPM, lalu mengecek
situs. `sudo tasmimu-perbarui --cek` hanya menampilkan commit yang belum
terpasang. Perintahnya berhenti kalau ada berkas yang diubah langsung di server.

`config.php` dan `data/` tidak ada di repo, jadi tidak pernah tersentuh: config
berisi sandi basis data server, data berisi teks Tanzil yang sudah terimpor.
Berkas yang dihapus dari repo ikut terhapus di server saat pembaruan.

Skripnya ada di `deploy/tasmimu-perbarui.sh`. Bila skrip itu berubah, pasang
ulang di server:

```bash
sudo install -m 755 /var/www/tasmimu/deploy/tasmimu-perbarui.sh /usr/local/bin/tasmimu-perbarui
```

Pola kerjanya seperti biasa: blok di bawah Anda paste di PowerShell, hasilnya
Anda tempel balik ke chat. Saya tidak punya jalan ke SP_VPS dari sisi saya,
karena SSH-nya hanya lewat Tailscale.

**Kerjakan berurutan. Jangan lompat ke langkah 3 sebelum langkah 0 dibaca
hasilnya**, karena catatan server terakhir sudah sepuluh hari dan belum tentu
masih benar.

---

## Keadaan server, terukur 22 Desember 2026 pukul 20.06

Sudah diperiksa langsung dari shell SP_VPS, jadi Langkah 0 tidak perlu diulang
kecuali ada yang berubah.

| Hal | Keadaan |
| --- | --- |
| Nginx | hidup, vhost `00-default.conf` dan `kas-ummat.conf` |
| Kas-UMMAT | sudah naik, di `/var/www/kasummat` |
| Sertifikat | ada untuk `kas-ummat.my.id` |
| `kas-ummat.my.id` | resolve ke IP-PUBLIK-SERVER |
| `www.kas-ummat.my.id` | resolve ke IP-PUBLIK-SERVER |
| `tasmimu.kas-ummat.my.id` | **belum ada, tidak resolve** |

Belum terukur dan perlu dicek besok sebelum Langkah 3: versi PHP-FPM
(`ls /run/php/`), apakah `git` sudah terpasang, dan daftar basis data
(`sudo mysql -e "SHOW DATABASES;"`).

Catatan masuk server: SSH hanya menerima kunci, bukan sandi
(`Permission denied (publickey)`), dan kunci publik laptop belum terdaftar.
Sementara ini masuk lewat Web Console SumoPod. Kalau mau lewat PowerShell,
kunci publiknya perlu dipasang dulu ke `~/.ssh/authorized_keys` di server.

## Pilihan yang diambil: subdomain sendiri

Dipertimbangkan dua jalan. **Dipilih subdomain sendiri**, bukan subfolder
`kas-ummat.my.id/tasmimu`.

Alasannya satu dan cukup kuat: di satu alamat yang sama, TasmiMu dan
Kas-UMMAT berbagi ruang cookie. TasmiMu memasang cookie di path `/` dan
memakai nama sesi PHP bawaan, jadi cookie perangkat TasmiMu dan sesi
Kas-UMMAT saling injak. Bisa diakali dengan mengunci path cookie dan memberi
nama sesi sendiri, tapi itu jenis bug yang munculnya acak dan susah dilacak.
Satu A record cuma kerja sekali seumur hidup.

## Langkah 1 — DNS subdomain

**Kerjakan ini malam ini juga, jangan menunggu besok.** DNS perlu waktu
menyebar, kadang sebentar kadang berjam-jam. Kalau record-nya ditambahkan
sekarang, besok pagi kemungkinan besar sudah resolve dan Langkah 6 bisa
langsung jalan. Kalau baru ditambahkan besok, besok Anda menunggu.

Ini satu-satunya langkah yang tidak perlu server, cukup panel Rumahweb.

Di panel Rumahweb, zona DNS kas-ummat.my.id, tambah satu record:

| Tipe | Nama | Nilai | TTL |
| --- | --- | --- | --- |
| A | tasmimu | IP-PUBLIK-SERVER | 3600 |

Lalu tunggu, dan periksa dari server sendiri, bukan dari situs pengecek DNS:

```bash
getent hosts tasmimu.kas-ummat.my.id
```

**Jangan jalankan certbot sebelum baris ini mengeluarkan alamat.** Let's
Encrypt membatasi percobaan yang gagal, dan batasnya tidak bisa dibuka lagi
sampai jamnya lewat.

---

## Langkah 2 — kirim berkasnya

Saya anggap lewat GitHub repo privat, karena aplikasi ini akan sering
diperbarui dan `git pull` jauh lebih enak daripada scp berulang kali. Kalau
Anda lebih suka scp, bilang saja, blok ini saya ganti.

Repo lokalnya **sudah dibuat dan sudah di-commit** (cabang `main`, commit
`75c78a6`, 62 berkas). Tinggal dibuatkan repo di GitHub lalu di-push:

```powershell
cd C:\xampp\htdocs\tasmimu
gh repo create tasmimu --private --source=. --push
```

`.gitignore` sudah menahan `config.php`, berkas data, `SERAH-TERIMA.md`, dan
dua perkakas yang hanya untuk localhost (`tools/jalankan_sql.php` dan
`tools/uji_gembok.php`). Jadi yang naik ke repo sudah bersih dengan
sendirinya, tidak perlu dihapus manual di server.

Di server:

```bash
sudo mkdir -p /var/www
cd /var/www
sudo git clone https://github.com/priyatnosusilo-cyber/tasmimu.git tasmimu
sudo chown -R www-data:www-data /var/www/tasmimu
```

Repo privat akan minta kredensial. Pakai personal access token, atau jadikan
repo publik kalau Anda memang berniat ikut program open source itu.

---

## Langkah 3 — basis data dan config

```bash
sudo mysql
```

Di dalam prompt MariaDB, ganti dulu `SANDI_PANJANG_ACAK`:

```sql
CREATE DATABASE tasmimu CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'tasmimu'@'127.0.0.1' IDENTIFIED BY 'SANDI_PANJANG_ACAK';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, INDEX, DROP
  ON tasmimu.* TO 'tasmimu'@'127.0.0.1';
FLUSH PRIVILEGES;
EXIT;
```

Sandinya jangan dikirim ke chat. Bikin sendiri, misalnya dengan
`openssl rand -base64 24`, lalu tulis langsung ke config.

```bash
sudo install -o www-data -g www-data -m 640 \
     /var/www/tasmimu/deploy/config.php.contoh /var/www/tasmimu/config.php
sudo nano /var/www/tasmimu/config.php      # isi sandinya di sini
```

Folder rekaman, di luar web root:

```bash
sudo mkdir -p /var/lib/tasmimu/bukti
sudo chown -R www-data:www-data /var/lib/tasmimu
sudo chmod 750 /var/lib/tasmimu
```

Jalankan migrasinya:

```bash
cd /var/www/tasmimu
sudo -u www-data php tools/migrasi.php          # lihat dulu daftarnya
sudo -u www-data php tools/migrasi.php --jalan  # baru jalankan
```

`tools/migrasi.php` menolak dijalankan lewat web, dan mencatat berkas yang
sudah selesai, jadi aman dijalankan ulang kapan saja.

---

## Langkah 4 — impor teks Qur'an

Dijalankan di server, bukan dipindah dari lokal. Dump 80 ribu baris tidak
perlu lewat jaringan kalau impornya bisa diulang.

```bash
cd /var/www/tasmimu
sudo -u www-data php tools/unduh_metadata.php
sudo -u www-data php tools/import_quran.php
sudo -u www-data php tools/potong_ayat.php
sudo -u www-data php tools/cek_impor.php
sudo -u www-data php tools/isi_motivasi.php
```

Yang harus keluar dari `cek_impor.php`: 114 surah, 6236 ayat, 77.433 kata,
4.379 tanda waqaf. Kalau angkanya beda, berhenti dan tempel hasilnya ke chat.
Impornya memang lama, beberapa menit, itu wajar.

Baris terakhir itu **jangan dilewati**, dan memang harus sesudah impor.
Teks Arab kutipan ayat diambil dari tabel `ayat`, sementara migrasi jalan
sebelum tabel itu ada isinya, jadi di langkah 3 tadi tiga belas kutipan ayat
menyisipkan nol baris tanpa mengeluarkan galat apa pun. Tanpa baris ini, yang
tampil ke anak cuma haditsnya. `isi_motivasi.php` aman diulang: yang sudah
ada dilewati. Yang benar keluar: `Ditambah 13`.

---

## Langkah 5 — Nginx

```bash
sudo cp /var/www/tasmimu/deploy/tasmimu.conf /etc/nginx/sites-available/tasmimu.conf
ls /run/php/                      # cek versi php-fpm yang benar-benar ada
sudo nano /etc/nginx/sites-available/tasmimu.conf   # samakan fastcgi_pass-nya
sudo ln -sf /etc/nginx/sites-available/tasmimu.conf /etc/nginx/sites-enabled/
sudo nginx -t && sudo systemctl reload nginx
```

Baca komentar di dalam berkas conf-nya soal `set_real_ip_from`. Itu bukan
hiasan: kalau Nginx ada di belakang proxy lain dan baris itu tidak diisi,
gembok PIN melihat semua pengunjung sebagai satu alamat, dan satu orang yang
salah PIN bisa mengunci semua orang.

---

## Langkah 6 — HTTPS

Hanya setelah langkah 1 benar-benar resolve.

```bash
sudo certbot --nginx -d tasmimu.kas-ummat.my.id --redirect
sudo systemctl status certbot.timer
```

HTTPS bukan pilihan di sini. Cookie token perangkat baru dipasang dengan
bendera `secure` kalau sambungannya HTTPS. Tanpa itu, token yang membuat anak
bisa masuk tanpa sandi lewat begitu saja di jaringan terbuka.

---

## Langkah 7 — pasang rumah dan bersih-bersih

Buka `https://tasmimu.kas-ummat.my.id/pasang.php` dari HP Anda sendiri,
isi nama rumah, PIN, dan profil anak. **PIN-nya Anda yang ketik, bukan saya,
dan jangan pakai PIN yang dipakai menguji di XAMPP lokal** (lihat
`data/uji-akun.txt`, berkas itu tidak ikut ke repo).

Setelah itu pasang cron pembersih rekaman:

```bash
echo '17 3 * * * www-data cd /var/www/tasmimu && php tools/bersihkan.php >/dev/null 2>&1' \
  | sudo tee /etc/cron.d/tasmimu
sudo chmod 644 /etc/cron.d/tasmimu
```

---

## Langkah 8 — periksa hasilnya

```bash
cd /var/www/tasmimu
echo "config tidak bisa dibuka dari web:"; curl -s -o /dev/null -w '%{http_code}\n' https://tasmimu.kas-ummat.my.id/config.php
echo "folder db tertutup:";                curl -s -o /dev/null -w '%{http_code}\n' https://tasmimu.kas-ummat.my.id/db/schema.sql
echo "folder tools tertutup:";             curl -s -o /dev/null -w '%{http_code}\n' https://tasmimu.kas-ummat.my.id/tools/migrasi.php
echo "halaman depan:";                     curl -s -o /dev/null -w '%{http_code}\n' https://tasmimu.kas-ummat.my.id/
echo "http dialihkan ke https:";           curl -s -o /dev/null -w '%{http_code}\n' http://tasmimu.kas-ummat.my.id/
```

Yang benar: tiga baris pertama 404, halaman depan 200, yang terakhir 301.

Lalu dari HP yang belum pernah dipakai, buka alamatnya. Harus muncul halaman
Sambungkan perangkat. Coba PIN salah enam kali: percobaan keenam harus
berkata terkunci 15 menit, bukan "PIN tidak cocok". Itu satu-satunya bagian
gembok yang belum pernah diuji dari ujung ke ujung.

---

## Yang masih menunggu keputusan Anda (belum dijawab)

Saya kerjakan semua ini dengan anggapan **TasmiMu dipakai keluarga Anda
sendiri dulu**. Itu bacaan paling masuk akal: aplikasinya memang dibongkar ke
model rumah tangga atas permintaan Anda, dan dengan begitu UU 27/2022 Pasal 2
ayat (2) mengecualikannya sebagai kegiatan rumah tangga, jadi tidak perlu
lapisan persetujuan.

Begitu keluarga lain ikut memakai server yang sama, anggapan itu gugur. Anda
menjadi pengendali data anak orang lain, dan Pasal 25 menuntut persetujuan
orang tua, PP 17/2025 menuntut persetujuan yang terverifikasi. Lapisan itu
belum ada sama sekali, dibongkar waktu pindah ke model rumah.

Jadi: pasang dulu untuk rumah sendiri, pakai dulu beberapa minggu. Kalau nanti
mau dibuka untuk keluarga lain, bilang saja, lapisan persetujuannya saya
bangunkan dulu sebelum orang pertama diundang.

## Arti (terjemahan) di server

Folder `data/` tidak ikut paket pembaruan. Berkas terjemahan dikirim sendiri:

```powershell
scp C:\xampp\htdocs\tasmimu\data\terjemah-id.txt ubuntu@IP-TAILSCALE-SERVER:/tmp/
```

Lalu di SSH:

```bash
sudo mv /tmp/terjemah-id.txt /var/www/tasmimu/data/ && sudo chown www-data:www-data /var/www/tasmimu/data/terjemah-id.txt
cd /var/www/tasmimu && sudo -u www-data php tools/import_terjemah.php
```

Harus keluar "Ayat terbaca: 6236 dari 6236" dan "Selesai". Kalau kurang, impor
dibatalkan dan arti lama tidak tersentuh.
