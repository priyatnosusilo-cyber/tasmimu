<?php
declare(strict_types=1);
require_once __DIR__ . '/suara.php';

/**
 * Suara adab: ta'awudz dan basmalah sebelum membaca, hamdalah sesudahnya.
 *
 * Tidak ada berkas suara bawaan. Semuanya direkam sendiri oleh orang tua di
 * ortu_suara.php, jadi yang terdengar anak adalah suara ayah atau ibunya,
 * bukan suara orang yang tidak dikenal, dan tidak ada urusan hak pakai
 * rekaman milik orang lain.
 *
 * Ini bukan pelonggaran aturan "tidak ada bunyi di atas mushaf". Ta'awudz dan
 * basmalah dibunyikan sebelum mushaf terbuka, hamdalah setelah ditutup.
 * Di dalam sesi tetap tidak ada bunyi apa pun.
 */

const ADAB = [
    'taawudz' => [
        'nama'  => 'Ta\'awudz',
        'tulis' => 'A\'udzu billahi minasy syaithanir rajim',
        'kapan' => 'Dibunyikan paling awal, sebelum mushaf terbuka.',
        'dalil' => 'QS An-Nahl 16:98',
    ],
    'basmalah' => [
        'nama'  => 'Basmalah',
        'tulis' => 'Bismillahir rahmanir rahim',
        'kapan' => 'Menyusul ta\'awudz, tepat sebelum mushaf terbuka.',
        'dalil' => '',
    ],
    'hamdalah' => [
        'nama'  => 'Hamdalah',
        'tulis' => 'Alhamdulillahi rabbil \'alamin',
        'kapan' => 'Dibunyikan di layar selesai, setelah bacaan ditutup.',
        'dalil' => '',
    ],
    'barakallah' => [
        'nama'  => 'Barakallahu fiik',
        'tulis' => 'Barakallahu fiik',
        'kapan' => 'Dibunyikan saat anak mendapat lencana baru.',
        'dalil' => '',
    ],
    'jazakallah' => [
        'nama'  => 'Jazakallahu khairan',
        'tulis' => 'Jazakallahu khairan',
        'kapan' => 'Dipakai anak untuk berterima kasih setelah disimak.',
        'dalil' => '',
    ],
];

function jenis_adab_sah(string $j): ?string
{
    return isset(ADAB[$j]) ? $j : null;
}

function folder_suara(): string
{
    $dir = folder_bukti() . '/suara';
    if (!is_dir($dir)) {
        @mkdir($dir, 0770, true);
    }
    return $dir;
}

/** Rekaman yang sudah ada di rumah ini, berindeks jenis. */
function suara_rumah(int $rumah_id): array
{
    $out = [];
    foreach (ambil('SELECT * FROM suara WHERE rumah_id = ?', [$rumah_id]) as $s) {
        $out[(string)$s['jenis']] = $s;
    }
    return $out;
}

function adab_nyala(array $rumah): bool
{
    return (int)($rumah['suara_adab'] ?? 1) === 1;
}

/**
 * Daftar jenis yang siap dibunyikan di layar anak, sebagai pasangan
 * jenis => alamat. Kosong kalau saklarnya mati atau belum ada rekaman.
 */
function adab_untuk_halaman(array $rumah): array
{
    if (!adab_nyala($rumah)) {
        return [];
    }
    $out = [];
    foreach (suara_rumah((int)$rumah['id']) as $jenis => $s) {
        $out[$jenis] = 'api/adab.php?jenis=' . rawurlencode($jenis) . '&v=' . (int)$s['id'];
    }
    return $out;
}
