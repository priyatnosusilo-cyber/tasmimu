<?php
declare(strict_types=1);
require_once __DIR__ . '/rumah.php';
require_once __DIR__ . '/suara.php';

/**
 * Lapisan tetangga: beberapa keluarga di satu server.
 *
 * Aturannya sengaja dibuat sedikit:
 *
 * 1. Rumah pengelola (rumah.admin = 1) yang membuatkan keluarga lain. Tidak
 *    ada pendaftaran mandiri. Pengelola menyerahkan PIN langsung ke orang tua
 *    yang dikenalnya, jadi orangnya jelas.
 * 2. PIN keluarga selalu dibuat sistem: delapan angka acak, dijamin tidak sama
 *    dengan PIN keluarga lain. Karena itu tetangga cukup mengetik PIN saja,
 *    tanpa kode rumah, dan tidak mungkin perangkat nyasar ke rumah orang lain.
 * 3. Keluarga selain pengelola wajib mengisi persetujuan dulu sebelum bisa
 *    menambah profil anak.
 * 4. Menghapus keluarga berarti menghapus semuanya: basis data dan berkas
 *    rekaman di disk. Tidak ada yang tersisa setengah-setengah.
 */

const VERSI_PERSETUJUAN = '2026-12-23.2';
const PANJANG_PIN       = 8;
const KUOTA_ORANG_BAWAAN = 100;  // orang = profil di semua keluarga tetangga
const KUOTA_ORANG_MAKS    = 300;
const DAFTAR_PER_ALAMAT   = 3;    // keluarga baru dari satu alamat dalam 24 jam

// ------------------------------------------------------------------ setelan

function setelan(string $kunci, string $bawaan = ''): string
{
    $b = ambil1('SELECT nilai FROM setelan WHERE kunci = ?', [$kunci]);
    return $b ? (string)$b['nilai'] : $bawaan;
}

function simpan_setelan(string $kunci, string $nilai): void
{
    jalan('INSERT INTO setelan (kunci, nilai) VALUES (?, ?)
           ON DUPLICATE KEY UPDATE nilai = VALUES(nilai)', [$kunci, $nilai]);
}

/**
 * Kuota orang: jumlah profil (anak, ayah, ibu) di semua keluarga tetangga.
 * Rumah pengelola tidak ikut dihitung.
 */
function kuota_orang(): int
{
    $n = (int)setelan('kuota_orang', (string)KUOTA_ORANG_BAWAAN);
    return max(1, min(KUOTA_ORANG_MAKS, $n));
}

function jumlah_orang(): int
{
    return (int)(ambil1('SELECT COUNT(*) AS n FROM profil p JOIN rumah r ON r.id = p.rumah_id
                          WHERE r.admin = 0')['n'] ?? 0);
}

function sisa_kuota_orang(): int
{
    return max(0, kuota_orang() - jumlah_orang());
}

/** Boleh menambah satu profil di rumah ini? Rumah pengelola selalu boleh. */
function boleh_tambah_orang(?array $rumah): bool
{
    return rumah_admin($rumah) || sisa_kuota_orang() > 0;
}

/** Pendaftaran mandiri dibuka pengelola dan kuota orang belum penuh. */
function daftar_terbuka(): bool
{
    return setelan('daftar_terbuka', '1') === '1' && sisa_kuota_orang() > 0;
}

function jumlah_tetangga(): int
{
    return (int)(ambil1('SELECT COUNT(*) AS n FROM rumah WHERE admin = 0')['n'] ?? 0);
}

function nama_pengelola(): string
{
    $n = trim(setelan('pengelola_nama'));
    if ($n !== '') {
        return $n;
    }
    $a = ambil1('SELECT nama FROM rumah WHERE admin = 1 ORDER BY id LIMIT 1');
    return $a ? (string)$a['nama'] : 'pengelola TasmiMu';
}

// ---------------------------------------------------------------- peran

function rumah_admin(?array $r): bool
{
    return $r !== null && (int)($r['admin'] ?? 0) === 1;
}

function persetujuan_aktif(int $rumah_id): ?array
{
    return ambil1('SELECT * FROM persetujuan WHERE rumah_id = ? ORDER BY id DESC LIMIT 1', [$rumah_id]);
}

/** Rumah pengelola tidak perlu persetujuan: itu urusan rumah tangganya sendiri. */
function perlu_persetujuan(array $r): bool
{
    return !rumah_admin($r) && persetujuan_aktif((int)$r['id']) === null;
}

/** Halaman khusus pengelola. */
function wajib_admin(): array
{
    $r = wajib_ortu();
    if (!rumah_admin($r)) {
        http_response_code(403);
        exit('Halaman ini hanya untuk pengelola.');
    }
    return $r;
}

// ------------------------------------------------------------------- PIN

/** Delapan angka acak. Tidak dimulai nol supaya tidak hilang di spreadsheet. */
function pin_acak(): string
{
    $s = (string)random_int(1, 9);
    for ($i = 1; $i < PANJANG_PIN; $i++) {
        $s .= (string)random_int(0, 9);
    }
    return $s;
}

/**
 * Kunci HMAC untuk sidik PIN. Dibuat sekali, acak, disimpan di setelan.
 */
function kunci_pin(): string
{
    $k = setelan('kunci_pin');
    if ($k === '') {
        jalan('INSERT IGNORE INTO setelan (kunci, nilai) VALUES (?, ?)',
              ['kunci_pin', bin2hex(random_bytes(32))]);
        $k = setelan('kunci_pin');
    }
    return $k;
}

function sidik_pin(string $pin): string
{
    return hash_hmac('sha256', $pin, kunci_pin());
}

/** Simpan PIN baru sebuah rumah: hash untuk diperiksa, sidik untuk dicari. */
function simpan_pin(int $rumah_id, string $pin): void
{
    jalan('UPDATE rumah SET pin_hash = ?, pin_cari = ? WHERE id = ?',
          [password_hash($pin, PASSWORD_DEFAULT), sidik_pin($pin), $rumah_id]);
}

/**
 * Rumah pemilik PIN ini, atau null. Satu pencarian berindeks lewat sidik,
 * lalu satu password_verify. Rumah lama yang belum punya sidik dicocokkan
 * satu per satu dan sidiknya diisi begitu cocok, jadi cara lambat ini habis
 * dengan sendirinya.
 */
function cari_rumah_pin(string $pin): ?int
{
    if ($pin === '') {
        return null;
    }
    $sidik = sidik_pin($pin);
    $r = ambil1('SELECT id, pin_hash FROM rumah WHERE pin_cari = ?', [$sidik]);
    if ($r) {
        return password_verify($pin, (string)$r['pin_hash']) ? (int)$r['id'] : null;
    }
    foreach (ambil('SELECT id, pin_hash FROM rumah WHERE pin_cari IS NULL') as $r) {
        if (password_verify($pin, (string)$r['pin_hash'])) {
            jalan('UPDATE rumah SET pin_cari = ? WHERE id = ?', [$sidik, (int)$r['id']]);
            return (int)$r['id'];
        }
    }
    return null;
}

/** Benar kalau PIN ini sudah dipakai keluarga lain. */
function pin_dipakai(string $pin, ?int $kecuali = null): bool
{
    $id = cari_rumah_pin($pin);
    return $id !== null && $id !== $kecuali;
}

function pin_unik(?int $kecuali = null): string
{
    // Peluang tabrakan di ruang 90 juta dengan belasan keluarga hampir nol,
    // tapi tetap diperiksa: satu tabrakan berarti perangkat nyasar.
    for ($i = 0; $i < 20; $i++) {
        $p = pin_acak();
        if (!pin_dipakai($p, $kecuali)) {
            return $p;
        }
    }
    throw new RuntimeException('Gagal membuat PIN unik.');
}

function format_pin(string $pin): string
{
    return strlen($pin) === 8 ? substr($pin, 0, 4) . '-' . substr($pin, 4) : $pin;
}

// ------------------------------------------------------------ keluarga

/** Membuat keluarga baru. Mengembalikan [id, pin polos]. PIN hanya tampil sekali. */
function tambah_keluarga(string $nama, ?string $dari = null): array
{
    if (sisa_kuota_orang() <= 0) {
        throw new RuntimeException('Kuota pengguna sudah penuh.');
    }
    $pin = pin_unik();
    jalan('INSERT INTO rumah (nama, admin, pin_hash, pin_cari, rekam_suara, dari) VALUES (?, 0, ?, ?, 0, ?)',
          [$nama, password_hash($pin, PASSWORD_DEFAULT), sidik_pin($pin), $dari]);
    return [(int)db()->lastInsertId(), $pin];
}

/** Sidik alamat pendaftar. Alamat aslinya tidak pernah disimpan. */
function sidik_alamat(string $alamat): string
{
    return hash_hmac('sha256', 'daftar|' . $alamat, kunci_pin());
}

/**
 * Pendaftaran mandiri dari halaman sambutan. Dibatasi DAFTAR_PER_ALAMAT
 * keluarga per alamat per 24 jam, supaya satu orang iseng tidak bisa
 * menghabiskan kuota.
 */
function daftar_keluarga(string $nama, string $alamat): array
{
    if (!daftar_terbuka()) {
        throw new RuntimeException('Pendaftaran sedang ditutup. Hubungi pengelola TasmiMu.');
    }
    $dari = sidik_alamat($alamat);
    $n = (int)(ambil1('SELECT COUNT(*) AS n FROM rumah
                        WHERE dari = ? AND dibuat >= DATE_SUB(NOW(), INTERVAL 1 DAY)', [$dari])['n'] ?? 0);
    if ($n >= DAFTAR_PER_ALAMAT) {
        throw new RuntimeException('Terlalu banyak pendaftaran dari jaringan ini hari ini. Coba lagi besok.');
    }
    return tambah_keluarga($nama, $dari);
}

/** Angka ringkas untuk pengelola. Hanya hitungan, tanpa nama anak. */
function ringkasan_pengguna(): array
{
    $r = ambil1("SELECT
        (SELECT COUNT(*) FROM rumah WHERE admin = 0) AS keluarga,
        (SELECT COUNT(*) FROM rumah r WHERE r.admin = 0
            AND EXISTS (SELECT 1 FROM persetujuan x WHERE x.rumah_id = r.id)) AS keluarga_aktif,
        (SELECT COUNT(*) FROM profil p JOIN rumah r ON r.id = p.rumah_id
            WHERE r.admin = 0 AND p.jenis = 'anak') AS anak,
        (SELECT COUNT(*) FROM profil p JOIN rumah r ON r.id = p.rumah_id
            WHERE r.admin = 0 AND p.jenis = 'ortu') AS ortu,
        (SELECT COUNT(*) FROM perangkat d JOIN rumah r ON r.id = d.rumah_id WHERE r.admin = 0) AS perangkat,
        (SELECT COUNT(*) FROM rumah WHERE admin = 0 AND dibuat >= CURDATE()) AS baru_hari_ini,
        (SELECT COUNT(*) FROM rumah WHERE admin = 0 AND dibuat >= DATE_SUB(CURDATE(), INTERVAL 6 DAY)) AS baru_7_hari,
        (SELECT COUNT(DISTINCT p.id) FROM sesi s JOIN profil p ON p.id = s.profil_id JOIN rumah r ON r.id = p.rumah_id
            WHERE r.admin = 0 AND s.status = 'selesai' AND s.mulai >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS murajaah_7_hari,
        (SELECT COUNT(*) FROM sesi s JOIN profil p ON p.id = s.profil_id JOIN rumah r ON r.id = p.rumah_id
            WHERE r.admin = 0 AND s.status = 'selesai' AND s.mulai >= DATE_SUB(NOW(), INTERVAL 7 DAY)) AS sesi_7_hari");
    return array_map('intval', $r ?: []);
}

function ganti_pin_keluarga(int $rumah_id): string
{
    $pin = pin_unik($rumah_id);
    simpan_pin($rumah_id, $pin);
    // Perangkat yang sudah tersambung tetap tersambung: PIN hanya dipakai
    // untuk menyambungkan perangkat baru dan membuka area orang tua.
    return $pin;
}

/**
 * Menghapus satu keluarga beserta seluruh datanya. Rumah pengelola tidak
 * bisa dihapus lewat sini.
 *
 * Kunci asing di skema tidak memakai ON DELETE CASCADE, jadi urutannya
 * harus dari anak ke induk. Berkas di disk baru dihapus setelah transaksi
 * berhasil, supaya kalau basis data gagal, rekamannya tidak ikut hilang
 * sementara barisnya masih ada.
 */
function hapus_keluarga(int $rumah_id): array
{
    $r = ambil1('SELECT * FROM rumah WHERE id = ?', [$rumah_id]);
    if (!$r) {
        throw new RuntimeException('Keluarga tidak ditemukan.');
    }
    if (rumah_admin($r)) {
        throw new RuntimeException('Rumah pengelola tidak bisa dihapus dari sini.');
    }

    $pid = array_map(fn($x) => (int)$x['id'],
                     ambil('SELECT id FROM profil WHERE rumah_id = ?', [$rumah_id]));
    $berkas_bukti = [];
    $berkas_suara = array_map(fn($x) => (string)$x['berkas'],
                              ambil('SELECT berkas FROM suara WHERE rumah_id = ?', [$rumah_id]));
    $n = ['profil' => count($pid), 'sesi' => 0, 'bukti' => 0, 'suara' => count($berkas_suara)];

    db()->beginTransaction();
    try {
        if ($pid) {
            $in = implode(',', array_fill(0, count($pid), '?'));

            $berkas_bukti = array_map(fn($x) => (string)$x['berkas'],
                ambil("SELECT berkas FROM bukti WHERE profil_id IN ($in)", $pid));
            $n['bukti'] = count($berkas_bukti);

            $sid = array_map(fn($x) => (int)$x['id'],
                ambil("SELECT id FROM sesi WHERE profil_id IN ($in)", $pid));
            $n['sesi'] = count($sid);

            jalan("DELETE FROM bukti WHERE profil_id IN ($in)", $pid);

            $sim = array_map(fn($x) => (int)$x['id'],
                ambil("SELECT id FROM simakan WHERE profil_id IN ($in) OR oleh IN ($in)",
                      array_merge($pid, $pid)));
            if ($sim) {
                $is = implode(',', array_fill(0, count($sim), '?'));
                jalan("DELETE FROM kesalahan_simakan WHERE simakan_id IN ($is)", $sim);
                jalan("DELETE FROM simakan WHERE id IN ($is)", $sim);
            }

            if ($sid) {
                $iss = implode(',', array_fill(0, count($sid), '?'));
                jalan("DELETE FROM bantuan WHERE sesi_id IN ($iss)", $sid);
                jalan("DELETE FROM sesi_ayat WHERE sesi_id IN ($iss)", $sid);
                jalan("DELETE FROM sesi WHERE id IN ($iss)", $sid);
            }

            jalan("DELETE FROM antrean_ulang WHERE profil_id IN ($in)", $pid);
            jalan("DELETE FROM tingkat_anak WHERE profil_id IN ($in)", $pid);
            jalan("DELETE FROM lencana WHERE profil_id IN ($in)", $pid);
            jalan("DELETE FROM target WHERE profil_id IN ($in)", $pid);
        }
        jalan('DELETE FROM target WHERE rumah_id = ?', [$rumah_id]);
        jalan('DELETE FROM profil WHERE rumah_id = ?', [$rumah_id]);
        jalan('DELETE FROM perangkat WHERE rumah_id = ?', [$rumah_id]);
        jalan('DELETE FROM suara WHERE rumah_id = ?', [$rumah_id]);
        jalan('DELETE FROM motivasi WHERE rumah_id = ?', [$rumah_id]);
        jalan('DELETE FROM persetujuan WHERE rumah_id = ?', [$rumah_id]);
        jalan('DELETE FROM rumah WHERE id = ?', [$rumah_id]);
        db()->commit();
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }

    // Berkas, setelah basis data beres.
    $dir_b = folder_bukti();
    foreach ($berkas_bukti as $b) {
        $f = $dir_b . '/' . basename($b);
        if (is_file($f)) {
            @unlink($f);
        }
    }
    $dir_s = $dir_b . '/suara';
    foreach ($berkas_suara as $b) {
        $f = $dir_s . '/' . basename($b);
        if (is_file($f)) {
            @unlink($f);
        }
    }
    return $n;
}
