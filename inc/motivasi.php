<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/**
 * Kutipan keutamaan Al-Qur'an yang diselipkan di beberapa layar.
 *
 * Dua hal yang dijaga di sini:
 *
 * 1. Yang tampil ke anak hanya kutipan yang sudah ditandai diperiksa oleh
 *    orang tua. Ayat bawaan sudah bertanda, karena teks Arabnya diambil
 *    langsung dari tabel ayat hasil impor Tanzil. Hadits bawaan belum, karena
 *    nomor dan lafalnya harus dicek di kitab sumbernya lebih dulu.
 * 2. Isinya berganti sekali sehari, bukan tiap kali halaman dimuat. Kutipan
 *    yang loncat-loncat tiap klik tidak terbaca, cuma jadi hiasan.
 */

const KATEGORI_MOTIVASI = [
    'anak'    => 'Beranda anak',
    'mulai'   => 'Sebelum membaca',
    'selesai' => 'Setelah selesai',
    'ortu'    => 'Area orang tua',
    'pekan'   => 'Rekap pekanan',
];

function kategori_sah(string $k): string
{
    return isset(KATEGORI_MOTIVASI[$k]) ? $k : 'anak';
}

/** Semua kutipan satu kategori, bawaan dan milik rumah ini. */
function motivasi_daftar(string $kategori, int $rumah_id, bool $siap_saja = true): array
{
    $sql = 'SELECT * FROM motivasi
             WHERE kategori = ? AND (rumah_id IS NULL OR rumah_id = ?)';
    if ($siap_saja) {
        $sql .= ' AND aktif = 1 AND diperiksa = 1';
    }
    return ambil($sql . ' ORDER BY urutan, id', [$kategori, $rumah_id]);
}

/**
 * Satu kutipan untuk hari ini. Benihnya tanggal, jadi semua layar pada hari
 * yang sama menampilkan kutipan yang sama. Kategori ortu dan pekan berganti
 * sepekan sekali, bukan sehari sekali.
 */
function motivasi_hari(string $kategori, int $rumah_id): ?array
{
    $baris = motivasi_daftar($kategori, $rumah_id);
    if (!$baris) {
        return null;
    }
    // Giliran, bukan acak. Acak dari crc32 tanggal terlihat lebih pintar tapi
    // hasilnya timpang: dalam 30 hari ada yang muncul 9 kali, ada yang 2 kali,
    // dan kutipan yang sama bisa muncul dua hari berturut-turut. Dengan
    // giliran, semuanya kebagian rata dan tidak pernah mengulang berdekatan.
    $satuan = in_array($kategori, ['ortu', 'pekan'], true) ? 604800 : 86400;
    $i = (int)floor(time() / $satuan) % count($baris);
    return $baris[$i];
}

/** Berapa kutipan yang masih menunggu diperiksa orang tua. */
function motivasi_menunggu(int $rumah_id): int
{
    return (int)(ambil1(
        'SELECT COUNT(*) AS n FROM motivasi
          WHERE diperiksa = 0 AND aktif = 1 AND (rumah_id IS NULL OR rumah_id = ?)',
        [$rumah_id])['n'] ?? 0);
}

/**
 * Kartu kutipan. Arti ayat sengaja ditulis "makna ringkas", bukan terjemahan,
 * karena memang begitu adanya.
 */
function motivasi_kartu(?array $m, string $kelas = ''): void
{
    if (!$m) {
        return;
    }
    $ayat = str_starts_with((string)$m['sumber'], 'QS ');
    ?>
    <figure class="motiv <?= h($kelas) ?>">
      <?php if (!empty($m['arab'])): ?>
        <div class="motiv-ar" dir="rtl" lang="ar"><?= h((string)$m['arab']) ?></div>
      <?php endif; ?>
      <blockquote><?= h((string)$m['arti']) ?></blockquote>
      <figcaption><?= h((string)$m['sumber']) ?><?= $ayat ? ' · makna ringkas' : '' ?></figcaption>
    </figure>
    <?php
}
