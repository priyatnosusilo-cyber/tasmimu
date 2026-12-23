<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/**
 * Rekaman suara berjalan kalau orang tua menyalakan saklarnya di setelan
 * rumah. Diperiksa di server, bukan cuma disembunyikan di tampilan.
 *
 * Tidak ada tabel persetujuan lagi: pada model rumah, yang menyalakan justru
 * orang tua anak itu sendiri, dan UU 27/2022 Pasal 2 ayat (2) mengecualikan
 * pemrosesan data pribadi dalam kegiatan pribadi atau rumah tangga.
 */
function boleh_rekam(int $profil_id, int $rumah_id): bool
{
    $r = ambil1('SELECT rekam_suara FROM rumah WHERE id = ?', [$rumah_id]);
    return $r && (int)$r['rekam_suara'] === 1;
}

function folder_bukti(): string
{
    $dir = (string)(cfg()['bukti_dir'] ?? '');
    if ($dir === '') {
        $dir = sys_get_temp_dir() . '/tasmimu_bukti';
    }
    if (!is_dir($dir)) {
        @mkdir($dir, 0770, true);
    }
    return rtrim(str_replace('\\', '/', $dir), '/');
}

/** Nama berkas acak, tidak bisa ditebak dari nomor urut. */
function nama_berkas_bukti(): string
{
    return date('Ymd') . '-' . bin2hex(random_bytes(12)) . '.webm';
}
