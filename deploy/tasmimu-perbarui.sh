#!/usr/bin/env bash
# Memperbarui TasmiMu di server dari GitHub.
#
# Pakai (di server, lewat SSH):
#   sudo tasmimu-perbarui          ambil cadangan, tarik versi terbaru, migrasi, muat ulang
#   sudo tasmimu-perbarui --cek    hanya tampilkan commit yang belum terpasang, tanpa mengubah apa pun
#
# Pasang atau perbarui skrip ini:
#   sudo install -m 755 /var/www/tasmimu/deploy/tasmimu-perbarui.sh /usr/local/bin/tasmimu-perbarui
#
# Alurnya di laptop: uji dulu, commit, git push. Baru setelah itu perintah ini.
# config.php dan teks Tanzil di data/ tidak ada di repo, jadi tidak pernah tersentuh.
set -euo pipefail

APP=/var/www/tasmimu
SITUS=https://tasmimu.kas-ummat.my.id
CABANG=main
CADANGAN=/home/ubuntu/cadangan-harian/tasmimu

g() { git -c safe.directory="$APP" -C "$APP" "$@"; }

if [ "$(id -u)" -ne 0 ]; then
    echo "Jalankan dengan sudo: sudo tasmimu-perbarui" >&2
    exit 1
fi

g fetch --quiet origin "$CABANG"
sebelum=$(g rev-parse HEAD)
sesudah=$(g rev-parse "origin/$CABANG")

if [ "$sebelum" = "$sesudah" ]; then
    echo "Sudah versi terbaru: $(g log -1 --format='%h %s' HEAD)"
    exit 0
fi

echo "Commit yang akan dipasang:"
g log --format='  %h %ad %s' --date=short "$sebelum..$sesudah"

if [ "${1:-}" = "--cek" ]; then
    echo "Berkas yang berubah: $(g diff --name-only "$sebelum" "$sesudah" | wc -l)"
    exit 0
fi

# Berkas di server tidak boleh diubah langsung: kalau ada, berhenti supaya tidak tertimpa diam-diam.
if [ -n "$(g status --porcelain --untracked-files=no)" ]; then
    echo "Ada berkas yang diubah langsung di server. Perbaruan dihentikan:" >&2
    g status --short --untracked-files=no >&2
    exit 1
fi

echo "1/5 Cadangan basis data"
db=$(php -r '$c = require "'"$APP"'/config.php"; echo $c["db"]["nama"] ?? "";' 2>/dev/null || true)
if [ -n "$db" ]; then
    mkdir -p "$CADANGAN"
    berkas="$CADANGAN/$db-$(date +%Y%m%d-%H%M).sql.gz"
    mysqldump --single-transaction --routines "$db" | gzip > "$berkas"
    chmod 600 "$berkas"
    ls -1t "$CADANGAN"/*.sql.gz | tail -n +15 | xargs -r rm -f   # simpan 14 terakhir
    echo "   $berkas ($(du -h "$berkas" | cut -f1))"
else
    echo "   Nama basis data tidak terbaca dari config.php, cadangan dilewati." >&2
fi

echo "2/5 Tarik kode"
g merge --ff-only --quiet "origin/$CABANG"
chown -R www-data:www-data "$APP"

echo "3/5 Migrasi basis data"
sudo -u www-data php "$APP/tools/migrasi.php" --jalan | sed '/^[[:space:]]*$/d' | tail -3

echo "4/5 Muat ulang PHP"
systemctl reload php8.3-fpm

echo "5/5 Cek situs"
kode=$(curl -s -o /dev/null -w '%{http_code}' "$SITUS/sambung.php" || true)
if [ "$kode" != "200" ]; then
    echo "PERINGATAN: $SITUS/sambung.php menjawab $kode. Untuk kembali ke versi sebelumnya:" >&2
    echo "  sudo git -c safe.directory=$APP -C $APP reset --hard $sebelum && sudo systemctl reload php8.3-fpm" >&2
    exit 1
fi

echo "Selesai: $(g log -1 --format='%h %s' HEAD) (situs $kode)"
