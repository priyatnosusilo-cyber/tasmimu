<?php
declare(strict_types=1);
/**
 * Aturan penutupan teks per tingkat.
 *
 * Lima tingkat, dari mudah ke sulit: baca, gundul, acak, awal ayat, kabur.
 * Nomor di kunci TINGKAT adalah nomor yang tersimpan di basis data sejak awal,
 * jadi urutan kesulitannya diatur terpisah lewat URUT_TINGKAT. Jangan pernah
 * membandingkan dua tingkat dengan < atau >; pakai peringkat_tingkat().
 *
 * Tingkat 3 (awal kata) dan 5 (tertutup) sudah dihapus. Catatan lama yang
 * memakainya tetap terbaca lewat TINGKAT_LAMA, dan tingkat_sah() memindahkan
 * keduanya ke tingkat yang paling dekat.
 *
 * Mulai acak, awal ayat, dan kabur, kata yang tertutup tidak ikut dikirim ke
 * halaman sama sekali, hanya id-nya. Teks aslinya baru diberikan lewat
 * api/buka.php, sekalian dicatat sebagai bantuan.
 */

const TINGKAT = [
    0 => ['nama' => 'baca',      'ket' => 'teks penuh berharakat'],
    1 => ['nama' => 'gundul',    'ket' => 'tanpa harakat'],
    6 => ['nama' => 'acak',      'ket' => 'sebagian kata ditutup, berganti tiap sesi'],
    4 => ['nama' => 'awal ayat', 'ket' => 'hanya kata pertama tiap ayat'],
    2 => ['nama' => 'kabur',     'ket' => 'semua kata dikaburkan'],
];

/** Urutan dari paling mudah ke paling sulit. */
const URUT_TINGKAT = [0, 1, 6, 4, 2];

/** Tingkat yang sudah dihapus, hanya untuk membaca catatan lama. */
const TINGKAT_LAMA = [
    3 => ['nama' => 'awal kata', 'ganti' => 6],
    5 => ['nama' => 'tertutup',  'ganti' => 2],
];

/** Tingkat awal untuk anak yang belum punya catatan. */
const TINGKAT_BAWAAN = 1;

function tingkat_sah(int $t): int
{
    if (isset(TINGKAT[$t])) {
        return $t;
    }
    return TINGKAT_LAMA[$t]['ganti'] ?? TINGKAT_BAWAAN;
}

/** 0 untuk paling mudah sampai 4 untuk paling sulit. */
function peringkat_tingkat(int $t): int
{
    $i = array_search(tingkat_sah($t), URUT_TINGKAT, true);
    return $i === false ? 0 : (int)$i;
}

function nama_tingkat(int $t): string
{
    return TINGKAT[$t]['nama'] ?? TINGKAT_LAMA[$t]['nama'] ?? '';
}

/** Tingkat berikutnya ke arah sulit (+1) atau mudah (-1), null kalau sudah di ujung. */
function tingkat_geser(int $t, int $arah): ?int
{
    $i = peringkat_tingkat($t) + $arah;
    return URUT_TINGKAT[$i] ?? null;
}

/** Yang lebih mudah dari dua tingkat. */
function tingkat_termudah(int $a, int $b): int
{
    return peringkat_tingkat($a) <= peringkat_tingkat($b) ? tingkat_sah($a) : tingkat_sah($b);
}

const KOSONG = "\u{0640}\u{0640}\u{0640}";   // tatweel, dipakai sebagai tempat kosong
const ZWJ    = "\u{200D}";                   // penyambung, supaya huruf awal tetap berbentuk awal


/**
 * Menyiapkan muatan satu ayat untuk dikirim ke halaman.
 *
 * @param array $kata  baris tabel kata, urut
 * @param int   $t     tingkat
 * @param int   $acak  persen kata yang ditutup pada tingkat 6
 * @return array<int,array<string,mixed>>
 */
function muatan_kata(array $kata, int $t, int $acak = 50): array
{
    $t = tingkat_sah($t);
    // Pada tingkat acak, pilih dulu kata mana yang ditutup, supaya jumlahnya
    // terkendali dan tidak menutup dua kata bersebelahan terus menerus.
    $tutup = [];
    if ($t === 6) {
        $indeks = [];
        foreach ($kata as $i => $k) {
            if ($k['jenis'] !== 'waqaf') {
                $indeks[] = $i;
            }
        }
        $n = (int)round(count($indeks) * max(10, min(90, $acak)) / 100);
        if ($n > 0 && $indeks) {
            shuffle($indeks);
            foreach (array_slice($indeks, 0, $n) as $i) {
                $tutup[$i] = true;
            }
        }
    }

    $hasil = [];
    foreach ($kata as $i => $k) {
        $id    = (int)$k['id'];
        $waqaf = $k['jenis'] === 'waqaf';

        if ($waqaf) {
            // Tanda waqaf dan sajdah selalu tampak, di tingkat mana pun.
            $hasil[] = ['id' => $id, 't' => $k['teks'], 'w' => 1, 'x' => 0];
            continue;
        }

        switch ($t) {
            case 0:
                $hasil[] = ['id' => $id, 't' => $k['teks'], 'w' => 0, 'x' => 0];
                break;
            case 1:
                $hasil[] = ['id' => $id, 't' => $k['teks_polos'], 'w' => 0, 'x' => 0];
                break;
            case 2:
                // Kabur: teks aslinya tidak dikirim. Yang dikaburkan adalah
                // garis tatweel sepanjang kata, jadi bentuknya mirip kata yang
                // buram, tapi tidak ada teks yang bisa diintip.
                $n = max(2, min(8, mb_strlen((string)$k['teks_polos'])));
                $hasil[] = ['id' => $id, 't' => str_repeat("\u{0640}", $n), 'w' => 0, 'x' => 1, 'b' => 1];
                break;
            case 4:
                $awal = ($i === 0);
                $hasil[] = $awal
                    ? ['id' => $id, 't' => $k['teks_polos'], 'w' => 0, 'x' => 0]
                    : ['id' => $id, 't' => KOSONG, 'w' => 0, 'x' => 1];
                break;
            case 6:
                $hasil[] = isset($tutup[$i])
                    ? ['id' => $id, 't' => KOSONG, 'w' => 0, 'x' => 1]
                    : ['id' => $id, 't' => $k['teks'], 'w' => 0, 'x' => 0];
                break;
        }
    }
    return $hasil;
}
