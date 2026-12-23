<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/**
 * Pembatas percobaan, berdasarkan alamat IP, bukan sesi.
 *
 * Kunci yang disimpan di sesi gampang dilewati: hapus cookie, hitungan balik
 * nol. Yang ini disimpan di basis data dan dikunci pada alamat pemanggil,
 * jadi menghapus cookie tidak menolong siapa pun.
 *
 * Yang disimpan cuma sidik sha256 dari aksi dan alamatnya, bukan alamatnya
 * sendiri. Tabel ini untuk membatasi percobaan, bukan untuk mencatat siapa
 * berkunjung.
 */

const GEMBOK_BATAS = 5;     // percobaan gagal sebelum dikunci
const GEMBOK_JEDA  = 900;   // detik terkunci, 15 menit
const GEMBOK_LAMA  = 86400; // baris lebih tua dari ini dibuang

/**
 * Alamat pemanggil. Sengaja hanya REMOTE_ADDR.
 *
 * X-Forwarded-For tidak pernah dipercaya di sini, karena siapa pun bisa
 * mengarangnya dan gemboknya jadi tidak ada gunanya. Kalau aplikasi ini
 * berjalan di belakang Nginx, Nginx yang harus menulis alamat aslinya ke
 * REMOTE_ADDR lewat set_real_ip_from dan real_ip_header. Lihat
 * deploy/tasmimu.conf.
 */
function alamat_pemanggil(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function gembok_kunci(string $aksi): string
{
    return hash('sha256', $aksi . '|' . alamat_pemanggil());
}

/** Sisa detik terkunci. Nol berarti boleh mencoba. */
function gembok_sisa(string $aksi): int
{
    // Sisanya dihitung di dalam MySQL, bukan dengan strtotime() lalu dikurangi
    // time(). Zona waktu PHP dan zona waktu MySQL belum tentu sama, dan kalau
    // berbeda hasilnya ngawur: pernah terbaca 375 menit untuk kunci 15 menit,
    // dan kalau selisihnya terbalik, kuncinya malah terbaca nol alias tidak
    // mengunci sama sekali. TIMESTAMPDIFF memakai satu jam yang sama untuk
    // kedua sisinya, jadi tidak peduli zona waktu mana pun yang dipakai.
    $b = ambil1(
        'SELECT GREATEST(0, TIMESTAMPDIFF(SECOND, NOW(), sampai)) AS sisa
           FROM gembok WHERE kunci = ? AND sampai IS NOT NULL',
        [gembok_kunci($aksi)]
    );
    return $b ? (int)$b['sisa'] : 0;
}

/** Catat satu percobaan gagal. Mengunci begitu batasnya lewat. */
function gembok_gagal(string $aksi): void
{
    $k = gembok_kunci($aksi);
    jalan(
        'INSERT INTO gembok (kunci, n, terakhir) VALUES (?, 1, NOW())
         ON DUPLICATE KEY UPDATE n = n + 1, terakhir = NOW()',
        [$k]
    );
    $b = ambil1('SELECT n FROM gembok WHERE kunci = ?', [$k]);
    if ($b && (int)$b['n'] >= GEMBOK_BATAS) {
        // Makin sering gagal, makin lama dikunci, sampai paling lama satu jam.
        $kali = min(4, (int)floor((int)$b['n'] / GEMBOK_BATAS));
        jalan('UPDATE gembok SET sampai = DATE_ADD(NOW(), INTERVAL ? SECOND) WHERE kunci = ?',
              [GEMBOK_JEDA * $kali, $k]);
    }
}

/** Berhasil: hitungannya dibuang. */
function gembok_bersih(string $aksi): void
{
    jalan('DELETE FROM gembok WHERE kunci = ?', [gembok_kunci($aksi)]);
    // Sekalian bersihkan baris lama, supaya tabelnya tidak tumbuh selamanya.
    if (random_int(1, 20) === 1) {
        jalan('DELETE FROM gembok WHERE terakhir < DATE_SUB(NOW(), INTERVAL ? SECOND)',
              [GEMBOK_LAMA]);
    }
}

/** Kalimat untuk ditampilkan saat terkunci. */
function gembok_pesan(int $sisa): string
{
    $menit = (int)ceil($sisa / 60);
    return 'Terlalu banyak percobaan. Coba lagi ' . $menit . ' menit lagi.';
}
