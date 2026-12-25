<?php
declare(strict_types=1);
/**
 * Ringkasan sesi yang disimak: siapa penyimaknya dan kata mana yang salah.
 * Datanya ada di simakan dan kesalahan_simakan yang dibuat api/sesi.php.
 */

/** @return array{penyimak: string, salah: array<int, array{nomor:int, teks:string, jenis:string}>}|null */
function ringkas_simak(array $sesi): ?array
{
    if (($sesi['mode'] ?? 'sendiri') !== 'simak') {
        return null;
    }
    $nama = (string)(ambil1('SELECT nama FROM profil WHERE id = ?', [(int)($sesi['penyimak_id'] ?? 0)])['nama'] ?? 'penyimak');
    $salah = ambil(
        "SELECT a.nomor, COALESCE(k.teks, '') AS teks, ks.jenis
           FROM kesalahan_simakan ks
           JOIN simakan m ON m.id = ks.simakan_id
           JOIN ayat a ON a.id = ks.ayat_id
           LEFT JOIN kata k ON k.id = ks.kata_id
          WHERE m.sesi_id = ?
          ORDER BY a.nomor, k.urutan",
        [(int)$sesi['id']]
    );
    return ['penyimak' => $nama, 'salah' => $salah];
}
