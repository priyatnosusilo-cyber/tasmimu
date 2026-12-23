<?php
declare(strict_types=1);

/**
 * Avatar tanpa wajah: tidak ada mata, hidung, atau mulut.
 * Dua bentuk, anak laki-laki berpeci dan anak perempuan berkerudung,
 * dengan lima pilihan warna kulit dari coklat tua sampai terang.
 *
 * Digambar sebagai SVG di tempat, jadi tidak ada berkas gambar yang diunduh
 * dan ukurannya nol bita tambahan.
 */

const KULIT = [
    1 => '#6B4A33',
    2 => '#8D6243',
    3 => '#B08157',
    4 => '#D2A77C',
    5 => '#EDCCA8',
];

const BENTUK = [
    'putra' => 'Anak laki-laki, berpeci',
    'putri' => 'Anak perempuan, berkerudung',
];

function kulit_sah(int $n): int
{
    return isset(KULIT[$n]) ? $n : 3;
}

function bentuk_sah(string $b): string
{
    return isset(BENTUK[$b]) ? $b : 'putra';
}

/** Warna kulit yang sedikit lebih gelap, untuk leher dan telinga. */
function kulit_bayang(string $hex): string
{
    $r = max(0, (int)hexdec(substr($hex, 1, 2)) - 26);
    $g = max(0, (int)hexdec(substr($hex, 3, 2)) - 26);
    $b = max(0, (int)hexdec(substr($hex, 5, 2)) - 26);
    return sprintf('#%02X%02X%02X', $r, $g, $b);
}

/**
 * @param string $bentuk putra atau putri
 * @param int    $kulit  1 sampai 5
 * @param int    $ukuran piksel
 * @param string $warna  warna baju atau kerudung
 */
function avatar_svg(string $bentuk, int $kulit, int $ukuran = 48, string $warna = '#0E7180'): string
{
    $bentuk = bentuk_sah($bentuk);
    $k      = KULIT[kulit_sah($kulit)];
    $kb     = kulit_bayang($k);
    $u      = (int)$ukuran;
    $nama   = BENTUK[$bentuk];

    $awal = '<svg class="av" width="' . $u . '" height="' . $u . '" viewBox="0 0 100 100" '
          . 'role="img" aria-label="' . htmlspecialchars($nama, ENT_QUOTES) . '">';

    if ($bentuk === 'putra') {
        $isi = ''
            // baju
            . '<path d="M16 100 Q16 73 50 73 Q84 73 84 100 Z" fill="' . $warna . '"/>'
            // kerah
            . '<path d="M41 74 L50 84 L59 74 Q50 79 41 74 Z" fill="#FFFFFF" fill-opacity=".28"/>'
            // leher
            . '<rect x="42" y="60" width="16" height="16" rx="7" fill="' . $kb . '"/>'
            // telinga
            . '<circle cx="27" cy="48" r="5" fill="' . $kb . '"/>'
            . '<circle cx="73" cy="48" r="5" fill="' . $kb . '"/>'
            // kepala
            . '<circle cx="50" cy="45" r="23" fill="' . $k . '"/>'
            // peci
            . '<path d="M27 33 Q27 12 50 12 Q73 12 73 33 Z" fill="#20303A"/>'
            . '<rect x="26" y="30" width="48" height="8" rx="4" fill="#16242C"/>';
    } else {
        $isi = ''
            // kerudung, menutup kepala sampai bahu
            . '<path d="M12 100 Q12 69 28 61 C16 34 28 11 50 11 C72 11 84 34 72 61 Q88 69 88 100 Z" fill="' . $warna . '"/>'
            // leher
            . '<rect x="43" y="62" width="14" height="12" rx="6" fill="' . $kb . '"/>'
            // wajah terbuka, tanpa mata hidung mulut
            . '<ellipse cx="50" cy="47" rx="17" ry="20.5" fill="' . $k . '"/>'
            // tepi kerudung di dahi
            . '<path d="M33 43 Q50 24 67 43 Q50 33 33 43 Z" fill="#000000" fill-opacity=".12"/>'
            // lipatan bahu
            . '<path d="M29 60 Q50 72 71 60 Q50 80 29 60 Z" fill="#000000" fill-opacity=".10"/>';
    }

    return $awal . $isi . '</svg>';
}

/** Daftar sepuluh pilihan untuk kotak pemilih avatar. */
function pilihan_avatar(): array
{
    $out = [];
    foreach (array_keys(BENTUK) as $b) {
        foreach (array_keys(KULIT) as $k) {
            $out[] = ['bentuk' => $b, 'kulit' => $k];
        }
    }
    return $out;
}
