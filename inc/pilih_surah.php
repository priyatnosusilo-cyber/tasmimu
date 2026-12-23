<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/**
 * Pemilih surah yang dikelompokkan per juz, supaya tidak perlu menggulung
 * seratus empat belas baris. Juz yang dipakai sebagai target hafalan ditaruh
 * di atas, karena justru itu yang paling sering dibuka, padahal letaknya
 * paling bawah kalau diurut nomor surah.
 */
const JUZ_UTAMA = [30, 29, 28, 27, 1];

/** @return array<int,array<string,mixed>> surah lengkap dengan juz awal dan akhir */
function surah_berjuz(): array
{
    static $data = null;
    if ($data === null) {
        $data = ambil(
            'SELECT s.id, s.nama_latin, s.jumlah_ayat,
                    MIN(a.juz) AS juz_awal, MAX(a.juz) AS juz_akhir
               FROM surah s LEFT JOIN ayat a ON a.surah_id = s.id
              GROUP BY s.id, s.nama_latin, s.jumlah_ayat
              ORDER BY s.id'
        );
    }
    return $data;
}

function label_surah(array $s): string
{
    $j = '';
    if ($s['juz_awal'] !== null) {
        $j = (int)$s['juz_awal'] === (int)$s['juz_akhir']
            ? ' · juz ' . (int)$s['juz_awal']
            : ' · juz ' . (int)$s['juz_awal'] . '-' . (int)$s['juz_akhir'];
    }
    return $s['id'] . '. ' . $s['nama_latin'] . ' (' . (int)$s['jumlah_ayat'] . ' ayat)' . $j;
}

/**
 * Mencetak isi <select> surah, dikelompokkan dengan <optgroup> per juz.
 * Pengelompokan memakai juz tempat surah itu dimulai.
 */
function opsi_surah(int $terpilih = 0): void
{
    $semua = surah_berjuz();

    $per_juz = [];
    foreach ($semua as $s) {
        $per_juz[(int)($s['juz_awal'] ?? 0)][] = $s;
    }
    ksort($per_juz);

    $urutan = [];
    foreach (JUZ_UTAMA as $j) {
        if (isset($per_juz[$j])) {
            $urutan[] = $j;
        }
    }
    foreach (array_keys($per_juz) as $j) {
        if (!in_array($j, $urutan, true)) {
            $urutan[] = $j;
        }
    }

    foreach ($urutan as $j) {
        $utama = in_array($j, JUZ_UTAMA, true);
        $judul = 'Juz ' . $j . ' (' . count($per_juz[$j]) . ' surah)' . ($utama ? ' — dipakai' : '');
        echo '<optgroup label="' . h($judul) . '">';
        foreach ($per_juz[$j] as $s) {
            $pilih = (int)$s['id'] === $terpilih ? ' selected' : '';
            echo '<option value="' . (int)$s['id'] . '"' . $pilih . '>' . h(label_surah($s)) . '</option>';
        }
        echo '</optgroup>';
    }
}

/**
 * Daftar surah lengkap untuk pemilih dua tab, beserta semua juz yang
 * dilewatinya. Al-Baqarah misalnya muncul di juz 1, 2, dan 3, supaya memilih
 * juz 2 tetap menemukannya.
 *
 * @return array<int,array<string,mixed>>
 */
function surah_untuk_pemilih(): array
{
    $juz = ambil(
        'SELECT surah_id, juz, COUNT(*) AS n, MIN(nomor) AS ayat_awal, MAX(nomor) AS ayat_akhir
           FROM ayat WHERE juz IS NOT NULL
          GROUP BY surah_id, juz ORDER BY surah_id, juz'
    );
    $peta = [];
    foreach ($juz as $j) {
        $peta[(int)$j['surah_id']][] = [
            'juz'   => (int)$j['juz'],
            'awal'  => (int)$j['ayat_awal'],
            'akhir' => (int)$j['ayat_akhir'],
        ];
    }

    $hasil = [];
    foreach (surah_berjuz() as $s) {
        $id = (int)$s['id'];
        $hasil[] = [
            'id'    => $id,
            'nama'  => $s['nama_latin'],
            'ayat'  => (int)$s['jumlah_ayat'],
            'juz'   => $peta[$id] ?? [],
        ];
    }
    return $hasil;
}

/** Juz yang benar-benar ada isinya, untuk mengisi tab juz. */
function daftar_juz(): array
{
    $r = ambil('SELECT juz, COUNT(*) AS ayat FROM ayat WHERE juz IS NOT NULL GROUP BY juz ORDER BY juz');
    $out = [];
    foreach ($r as $x) {
        $out[(int)$x['juz']] = (int)$x['ayat'];
    }
    return $out;
}
