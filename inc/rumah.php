<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/gembok.php';

/**
 * Pengenalan rumah, profil, dan perangkat.
 *
 * Aturannya: anak tidak pernah dihadang apa pun. Perangkat diingat lewat token
 * panjang umur, membuka aplikasi langsung sampai pemilih profil, ketuk wajah,
 * langsung murajaah. Yang dijaga PIN hanya area orang tua.
 */

const COOKIE_PERANGKAT = 'tm_perangkat';
const COOKIE_PROFIL    = 'tm_profil';
const UMUR_PERANGKAT   = 180;   // hari
const PIN_BERLAKU      = 900;   // detik, 15 menit sebelum PIN diminta lagi

function sesi_web(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_set_cookie_params([
        'lifetime' => 0,
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
    session_start();
}

function pasang_cookie(string $nama, string $isi, int $hari): void
{
    setcookie($nama, $isi, [
        'expires'  => time() + $hari * 86400,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => !empty($_SERVER['HTTPS']),
    ]);
}

function buat_perangkat(int $rumah_id, string $nama = 'Perangkat'): void
{
    $token = bin2hex(random_bytes(32));
    jalan(
        'INSERT INTO perangkat (rumah_id, token_hash, nama, kedaluwarsa)
         VALUES (?,?,?, DATE_ADD(CURDATE(), INTERVAL ? DAY))',
        [$rumah_id, hash('sha256', $token), $nama, UMUR_PERANGKAT]
    );
    pasang_cookie(COOKIE_PERANGKAT, $token, UMUR_PERANGKAT);
}

/** Rumah yang dikenali dari token perangkat, atau null kalau perangkat baru. */
function rumah_kini(): ?array
{
    static $r = false;
    if ($r !== false) {
        return $r;
    }
    $r = null;
    $token = (string)($_COOKIE[COOKIE_PERANGKAT] ?? '');
    if ($token !== '') {
        $p = ambil1(
            'SELECT p.id AS perangkat_id, r.*
               FROM perangkat p JOIN rumah r ON r.id = p.rumah_id
              WHERE p.token_hash = ? AND p.kedaluwarsa >= CURDATE()',
            [hash('sha256', $token)]
        );
        if ($p) {
            // Perpanjang diam-diam, supaya perangkat yang dipakai rutin tidak
            // pernah kedaluwarsa dan tidak pernah menanyakan apa pun.
            jalan(
                'UPDATE perangkat SET terakhir = NOW(),
                        kedaluwarsa = DATE_ADD(CURDATE(), INTERVAL ? DAY) WHERE id = ?',
                [UMUR_PERANGKAT, (int)$p['perangkat_id']]
            );
            $r = $p;
        }
    }
    return $r;
}

function sudah_dipasang(): bool
{
    return (int)(ambil1('SELECT COUNT(*) AS n FROM rumah')['n'] ?? 0) > 0;
}

/** Profil yang sedang dipakai, dari cookie. */
function profil_kini(): ?array
{
    $rumah = rumah_kini();
    if (!$rumah) {
        return null;
    }
    $id = (int)($_COOKIE[COOKIE_PROFIL] ?? 0);
    if ($id <= 0) {
        return null;
    }
    return ambil1('SELECT * FROM profil WHERE id = ? AND rumah_id = ? AND aktif = 1',
                  [$id, (int)$rumah['id']]);
}

function pakai_profil(int $profil_id): void
{
    pasang_cookie(COOKIE_PROFIL, (string)$profil_id, UMUR_PERANGKAT);
}

function daftar_profil(int $rumah_id, ?string $jenis = null): array
{
    $sql = 'SELECT * FROM profil WHERE rumah_id = ? AND aktif = 1';
    $arg = [$rumah_id];
    if ($jenis !== null) {
        $sql .= ' AND jenis = ?';
        $arg[] = $jenis;
    }
    return ambil($sql . ' ORDER BY urutan, nama', $arg);
}

/** Dipakai halaman anak. Kalau belum ada profil terpilih, kirim ke pemilih. */
function wajib_profil(?string $jenis = null): array
{
    $rumah = rumah_kini();
    if (!$rumah) {
        header('Location: ' . (sudah_dipasang() ? 'sambung.php' : 'pasang.php'));
        exit;
    }
    $p = profil_kini();
    if (!$p || ($jenis !== null && $p['jenis'] !== $jenis)) {
        header('Location: index.php');
        exit;
    }
    $p['rumah'] = $rumah;
    return $p;
}

// ------------------------------------------------------------------- PIN ----

function pin_terbuka(): bool
{
    sesi_web();
    return !empty($_SESSION['pin_sampai']) && (int)$_SESSION['pin_sampai'] > time();
}

function buka_pin(): void
{
    sesi_web();
    $_SESSION['pin_sampai'] = time() + PIN_BERLAKU;
}

function tutup_pin(): void
{
    sesi_web();
    unset($_SESSION['pin_sampai']);
}

function periksa_pin(string $pin): bool
{
    $r = rumah_kini();
    if (!$r) {
        return false;
    }
    sesi_web();
    if (gembok_sisa('pin') > 0) {
        return false;
    }
    if (password_verify($pin, (string)$r['pin_hash'])) {
        gembok_bersih('pin');
        buka_pin();
        return true;
    }
    gembok_gagal('pin');
    return false;
}

/** Area orang tua. Mengirim ke halaman PIN kalau belum terbuka. */
function wajib_ortu(): array
{
    $rumah = rumah_kini();
    if (!$rumah) {
        header('Location: ' . (sudah_dipasang() ? 'sambung.php' : 'pasang.php'));
        exit;
    }
    if (!pin_terbuka()) {
        $kembali = $_SERVER['REQUEST_URI'] ?? 'ortu.php';
        header('Location: pin.php?ke=' . urlencode($kembali));
        exit;
    }
    // Keluarga tetangga wajib mengisi persetujuan dulu. Rumah pengelola tidak:
    // itu urusan rumah tangganya sendiri. Dicek di sini supaya tidak ada satu
    // halaman orang tua pun yang terlewat.
    if ((int)($rumah['admin'] ?? 0) !== 1
        && basename((string)($_SERVER['SCRIPT_NAME'] ?? '')) !== 'persetujuan.php'
        && !ambil1('SELECT id FROM persetujuan WHERE rumah_id = ? LIMIT 1', [(int)$rumah['id']])) {
        header('Location: persetujuan.php');
        exit;
    }
    return $rumah;
}

// ----------------------------------------------------------------- CSRF -----

function token_csrf(): string
{
    sesi_web();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf'];
}

function periksa_csrf(?string $t): void
{
    sesi_web();
    if (!$t || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $t)) {
        http_response_code(400);
        exit('Token tidak sah. Muat ulang halaman.');
    }
}

// ---------------------------------------------------------------- avatar ----
// Bentuk dan warna kulit ada di inc/avatar.php. Warna di sini warna baju
// atau kerudungnya.

const WARNA = ['#0E7180', '#1C6B45', '#6B3FA0', '#B4442E', '#2C5F9E', '#9A6212'];
