<?php
declare(strict_types=1);
require_once __DIR__ . '/tingkat.php';

/**
 * Menyiapkan muatan kata untuk satu rentang ayat pada satu tingkat.
 * Dipakai murajaah.php saat sesi dibuka dan api/tingkat.php saat anak
 * pindah tingkat di tengah sesi, supaya aturan penutupannya satu.
 *
 * @return array{ayat: array, muatan: array, total: int}
 */
function muatan_rentang(int $surah_id, int $awal, int $akhir, int $tingkat, int $acak): array
{
    $ayat = ambil(
        'SELECT id, nomor, jumlah_kata FROM ayat
          WHERE surah_id = ? AND nomor BETWEEN ? AND ? ORDER BY nomor',
        [$surah_id, $awal, $akhir]
    );
    if (!$ayat) {
        return ['ayat' => [], 'muatan' => [], 'total' => 0];
    }

    $ids   = array_column($ayat, 'id');
    $tanda = implode(',', array_fill(0, count($ids), '?'));

    $per_ayat = [];
    foreach (ambil("SELECT id, ayat_id, urutan, teks, teks_polos, huruf_awal, jenis
                      FROM kata WHERE ayat_id IN ($tanda) ORDER BY ayat_id, urutan", $ids) as $k) {
        $per_ayat[(int)$k['ayat_id']][] = $k;
    }

    // Potongan hanya ada untuk ayat panjang. Satuan tampilan jadi potongan,
    // tapi nomor ayatnya tetap ditulis supaya anak tahu posisinya.
    $pot_ayat = [];
    foreach (ambil("SELECT ayat_id, urutan, kata_awal, kata_akhir FROM potongan
                     WHERE ayat_id IN ($tanda) ORDER BY ayat_id, urutan", $ids) as $po) {
        $pot_ayat[(int)$po['ayat_id']][] = $po;
    }

    // Arti per ayat, kalau terjemahan sudah diimpor. Tanpa tabel atau isinya,
    // layar tetap jalan tanpa arti.
    $arti = [];
    try {
        foreach (ambil("SELECT ayat_id, teks FROM terjemah WHERE ayat_id IN ($tanda)", $ids) as $r) {
            $arti[(int)$r['ayat_id']] = (string)$r['teks'];
        }
    } catch (Throwable $e) {
        $arti = [];
    }

    $total  = 0;
    $muatan = [];
    foreach ($ayat as $a) {
        $aid   = (int)$a['id'];
        $semua = $per_ayat[$aid] ?? [];
        $total += (int)$a['jumlah_kata'];

        if (!empty($pot_ayat[$aid])) {
            foreach ($pot_ayat[$aid] as $pt) {
                $sub = array_values(array_filter($semua, function ($k) use ($pt) {
                    $x = (int)$k['urutan'];
                    return $x >= (int)$pt['kata_awal'] && $x <= (int)$pt['kata_akhir'];
                }));
                $terakhir = (int)$pt['urutan'] === count($pot_ayat[$aid]);
                $muatan[] = [
                    'id'       => $aid,
                    'nomor'    => (int)$a['nomor'],
                    'potongan' => (int)$pt['urutan'],
                    'dari'     => count($pot_ayat[$aid]),
                    'kata'     => muatan_kata($sub, $tingkat, $acak),
                    // Ayat panjang: arti hanya di potongan terakhir.
                    'arti'     => $terakhir ? ($arti[$aid] ?? null) : null,
                ];
            }
        } else {
            $muatan[] = [
                'id'    => $aid,
                'nomor' => (int)$a['nomor'],
                'kata'  => muatan_kata($semua, $tingkat, $acak),
                'arti'  => $arti[$aid] ?? null,
            ];
        }
    }
    return ['ayat' => $ayat, 'muatan' => $muatan, 'total' => $total];
}
