<?php
declare(strict_types=1);
/**
 * Memecah ayat panjang menjadi potongan, untuk dipakai sebagai satuan tampilan
 * dan satuan rasio bantuan. Target dan antrean ulang tetap per ayat, supaya
 * guru tidak perlu memikirkan potongan sama sekali.
 *
 * Aturannya satu: potongan hanya boleh berakhir pada tanda waqaf. Memotong di
 * tengah frasa mengubah cara membacanya, jadi batas potongan ikut mushaf,
 * bukan ikut lebar layar. Ayat yang panjang tapi tidak punya tanda waqaf sama
 * sekali dibiarkan utuh, lebih baik menggulung layar daripada salah potong.
 *
 * Buka: http://localhost/tasmimu/tools/potong_ayat.php
 */

require_once __DIR__ . '/../inc/db.php';

@set_time_limit(0);
@ini_set('memory_limit', '512M');
if (PHP_SAPI !== 'cli') {
    header('Content-Type: text/plain; charset=utf-8');
    while (ob_get_level() > 0) { ob_end_flush(); }
}
function out(string $s): void { echo $s . "\n"; @flush(); }

const AMBANG   = 15;   // ayat lebih dari sekian kata dipecah
const IDEAL    = 10;   // panjang potongan yang dituju
const MIN_SISA = 4;    // potongan terakhir jangan terlalu pendek

$pdo = db();
$pdo->exec('DELETE FROM potongan');

$ayat = ambil(
    'SELECT id, surah_id, nomor, jumlah_kata FROM ayat WHERE jumlah_kata > ? ORDER BY id',
    [AMBANG]
);
out('Ayat lebih dari ' . AMBANG . ' kata: ' . count($ayat));

$st = $pdo->prepare(
    'INSERT INTO potongan (ayat_id, urutan, kata_awal, kata_akhir, jumlah_kata) VALUES (?,?,?,?,?)'
);

$n_potongan = 0;
$utuh = [];
$pdo->beginTransaction();

foreach ($ayat as $a) {
    $kata = ambil('SELECT urutan, jenis FROM kata WHERE ayat_id = ? ORDER BY urutan', [$a['id']]);

    // Titik potong yang boleh dipakai: tepat sesudah tanda waqaf.
    $boleh = [];
    foreach ($kata as $k) {
        if ($k['jenis'] === 'waqaf') {
            $boleh[] = (int)$k['urutan'];
        }
    }
    if (!$boleh) {
        $utuh[] = $a['surah_id'] . ':' . $a['nomor'];
        continue;
    }

    $akhir_kata = (int)end($kata)['urutan'];
    $mulai  = 1;
    $urutan = 1;
    $hitung = 0;   // kata sebenarnya, bukan tanda

    $potong_di = [];
    foreach ($kata as $k) {
        if ($k['jenis'] !== 'waqaf') {
            $hitung++;
        }
        if ($k['jenis'] === 'waqaf' && $hitung >= IDEAL) {
            $potong_di[] = (int)$k['urutan'];
            $hitung = 0;
        }
    }
    if (!$potong_di) {
        // Ada tanda waqaf tapi tidak ada yang jatuh pada panjang ideal.
        // Pakai tanda waqaf yang paling dekat ke tengah ayat.
        $tengah = (int)round($akhir_kata / 2);
        usort($boleh, fn($x, $y) => abs($x - $tengah) <=> abs($y - $tengah));
        $potong_di = [$boleh[0]];
    }

    // Jangan tinggalkan ekor yang terlalu pendek.
    $terakhir = end($potong_di);
    if ($akhir_kata - $terakhir < MIN_SISA) {
        array_pop($potong_di);
    }
    if (!$potong_di) {
        $utuh[] = $a['surah_id'] . ':' . $a['nomor'];
        continue;
    }

    $batas = $potong_di;
    $batas[] = $akhir_kata;
    foreach ($batas as $b) {
        $jml = 0;
        foreach ($kata as $k) {
            $uk = (int)$k['urutan'];
            if ($uk >= $mulai && $uk <= $b && $k['jenis'] !== 'waqaf') {
                $jml++;
            }
        }
        if ($jml > 0) {
            $st->execute([$a['id'], $urutan, $mulai, $b, $jml]);
            $n_potongan++;
            $urutan++;
        }
        $mulai = $b + 1;
    }
}
$pdo->commit();

out('Potongan dibuat: ' . $n_potongan);
out('Ayat panjang yang dibiarkan utuh karena tidak ada tanda waqaf: ' . count($utuh));
if ($utuh) {
    out('  ' . implode(', ', array_slice($utuh, 0, 30)) . (count($utuh) > 30 ? ' ...' : ''));
}

$cek = ambil1(
    'SELECT COUNT(DISTINCT ayat_id) AS ayat, MAX(jumlah_kata) AS terpanjang,
            ROUND(AVG(jumlah_kata),1) AS rata
       FROM potongan'
);
out('');
out('Ayat yang terpecah : ' . (int)$cek['ayat']);
out('Potongan terpanjang: ' . (int)$cek['terpanjang'] . ' kata');
out('Rata-rata potongan : ' . $cek['rata'] . ' kata');

// Periksa tidak ada kata yang hilang atau dobel.
$salah = ambil(
    'SELECT p.ayat_id, a.surah_id, a.nomor, a.jumlah_kata, SUM(p.jumlah_kata) AS jml
       FROM potongan p JOIN ayat a ON a.id = p.ayat_id
      GROUP BY p.ayat_id, a.surah_id, a.nomor, a.jumlah_kata
     HAVING SUM(p.jumlah_kata) <> a.jumlah_kata'
);
out('');
out($salah
    ? 'MASALAH: ' . count($salah) . ' ayat jumlah katanya tidak utuh setelah dipecah.'
    : 'Semua ayat yang dipecah jumlah katanya tetap utuh.');
foreach (array_slice($salah, 0, 10) as $s) {
    out('  ' . $s['surah_id'] . ':' . $s['nomor'] . ' ayat=' . $s['jumlah_kata'] . ' potongan=' . $s['jml']);
}
