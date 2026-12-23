<?php
declare(strict_types=1);
/**
 * TasmiMu - impor teks Al-Qur'an dari berkas Tanzil Project.
 *
 * Jalankan dari baris perintah:
 *     C:\xampp\php\php.exe tools\import_quran.php
 * atau lewat peramban: http://localhost/tasmimu/tools/import_quran.php
 *
 * Berkas yang dibaca dari folder data/ (lihat data/BACA-DULU.txt):
 *   quran-uthmani.txt       wajib, teks Uthmani berharakat
 *   quran-simple-clean.txt  wajib, teks tanpa harakat
 *   quran-data.xml          pilihan, untuk nama surah dan nomor juz
 *
 * Teks tidak diubah. Pemecahan jadi kata hanya untuk keperluan tampilan,
 * teks ayat utuh tetap disimpan apa adanya di kolom teks_uthmani.
 */

require_once __DIR__ . '/../inc/db.php';

// Impor menulis sekitar 78.000 baris, jadi batas waktu bawaan PHP dilepas
// supaya aman dijalankan dari peramban, bukan cuma dari baris perintah.
@set_time_limit(0);
@ini_set('memory_limit', '512M');
@ini_set('max_execution_time', '0');

$cli = PHP_SAPI === 'cli';
if (!$cli) {
    header('Content-Type: text/plain; charset=utf-8');
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
}
function out(string $s): void { echo $s . "\n"; @flush(); }

$dir = __DIR__ . '/../data';
$f_uth = $dir . '/quran-uthmani.txt';
$f_pol = $dir . '/quran-simple-clean.txt';
$f_xml = $dir . '/quran-data.xml';

foreach ([$f_uth, $f_pol] as $f) {
    if (!is_readable($f)) {
        out('GAGAL: berkas tidak ada atau tidak terbaca: ' . $f);
        out('Unduh dulu dari https://tanzil.net/download. Lihat data/BACA-DULU.txt.');
        exit(1);
    }
}

/** Baca berkas Tanzil format "surah|ayat|teks". @return array<string,string> */
function baca_tanzil(string $path): array
{
    $hasil = [];
    $fh = fopen($path, 'rb');
    if (!$fh) {
        return $hasil;
    }
    // Buang BOM kalau ada.
    $awal = fread($fh, 3);
    if ($awal !== "\xEF\xBB\xBF") {
        rewind($fh);
    }
    while (($baris = fgets($fh)) !== false) {
        $baris = trim($baris);
        if ($baris === '' || $baris[0] === '#') {
            continue;
        }
        $p = explode('|', $baris, 3);
        if (count($p) !== 3) {
            continue;
        }
        $s = (int)$p[0];
        $a = (int)$p[1];
        if ($s < 1 || $a < 1) {
            continue;
        }
        $hasil[$s . ':' . $a] = trim($p[2]);
    }
    fclose($fh);
    return $hasil;
}

out('Membaca berkas Tanzil...');
$uth = baca_tanzil($f_uth);
$pol = baca_tanzil($f_pol);
out('  quran-uthmani.txt       : ' . count($uth) . ' ayat');
out('  quran-simple-clean.txt  : ' . count($pol) . ' ayat');

// ---- pemeriksaan sebelum apa pun masuk basis data -------------------------
$galat = [];
if (count($uth) !== 6236) {
    $galat[] = 'Jumlah ayat teks Uthmani ' . count($uth) . ', seharusnya 6236.';
}
if (count($pol) !== 6236) {
    $galat[] = 'Jumlah ayat teks polos ' . count($pol) . ', seharusnya 6236.';
}
$beda = array_diff_key($uth, $pol);
if ($beda) {
    $galat[] = 'Ada ' . count($beda) . ' ayat yang ada di Uthmani tapi tidak di teks polos.';
}
$surah_set = [];
foreach ($uth as $k => $_) {
    $surah_set[(int)explode(':', $k)[0]] = true;
}
if (count($surah_set) !== 114) {
    $galat[] = 'Jumlah surah ' . count($surah_set) . ', seharusnya 114.';
}
if ($galat) {
    out('');
    out('BERHENTI. Berkas tidak lolos pemeriksaan, tidak ada yang diimpor:');
    foreach ($galat as $g) {
        out('  - ' . $g);
    }
    out('Unduh ulang dari tanzil.net dan pastikan memilih seluruh Al-Qur\'an.');
    exit(1);
}
out('Pemeriksaan jumlah: 114 surah, 6236 ayat. Lolos.');

// ---- metadata pilihan ------------------------------------------------------
$nama_surah = [];   // id => [latin, arab]
$juz_mulai  = [];   // index => [surah, ayat]
if (is_readable($f_xml)) {
    $xml = @simplexml_load_file($f_xml);
    if ($xml !== false) {
        foreach ($xml->xpath('//sura') ?: [] as $s) {
            $i = (int)$s['index'];
            if ($i >= 1 && $i <= 114) {
                $nama_surah[$i] = [(string)($s['tname'] ?? ''), (string)($s['name'] ?? '')];
            }
        }
        foreach ($xml->xpath('//juz') ?: [] as $j) {
            $i = (int)$j['index'];
            if ($i >= 1 && $i <= 30) {
                $juz_mulai[$i] = [(int)$j['sura'], (int)$j['aya']];
            }
        }
        out('quran-data.xml: ' . count($nama_surah) . ' nama surah, ' . count($juz_mulai) . ' batas juz.');
    } else {
        out('quran-data.xml ada tapi gagal dibaca, dilewati.');
    }
} else {
    out('quran-data.xml tidak ada. Nama surah diisi sementara, kolom juz dikosongkan.');
}

// ---- urutan ayat dan nomor juz --------------------------------------------
$kunci = array_keys($uth);
usort($kunci, function ($a, $b) {
    [$sa, $aa] = array_map('intval', explode(':', $a));
    [$sb, $ab] = array_map('intval', explode(':', $b));
    return $sa === $sb ? $aa <=> $ab : $sa <=> $sb;
});

$juz_untuk = [];
if ($juz_mulai) {
    ksort($juz_mulai);
    $batas = [];
    foreach ($juz_mulai as $i => $sa) {
        $batas[] = ['juz' => $i, 's' => $sa[0], 'a' => $sa[1]];
    }
    $n = 0;
    foreach ($kunci as $k) {
        [$s, $a] = array_map('intval', explode(':', $k));
        while (isset($batas[$n + 1])
               && ($s > $batas[$n + 1]['s'] || ($s === $batas[$n + 1]['s'] && $a >= $batas[$n + 1]['a']))) {
            $n++;
        }
        $juz_untuk[$k] = $batas[$n]['juz'];
    }
}

// ---- penyesuaian bentuk teks ----------------------------------------------
// 1. Basmalah. Pada berkas Tanzil, basmalah ikut menempel di awal ayat 1 setiap
//    surah kecuali At-Taubah. Di mushaf ia kepala surah, bukan bagian ayat 1,
//    kecuali pada Al-Fatihah yang memang menghitungnya sebagai ayat 1. Jadi
//    basmalah dipindah ke kolom surah.basmalah, teksnya tetap utuh, hanya
//    ditaruh pada tempatnya.
const BASMALAH_POLOS = ['بسم', 'الله', 'الرحمن', 'الرحيم'];

function potong_basmalah(int $s, array $w_uth, array $w_pol): array
{
    if ($s === 1 || $s === 9) {
        return [null, $w_uth, $w_pol];
    }
    if (count($w_pol) <= 4 || array_slice($w_pol, 0, 4) !== BASMALAH_POLOS) {
        return [null, $w_uth, $w_pol];
    }
    $bas = implode(' ', array_slice($w_uth, 0, 4));
    return [$bas, array_slice($w_uth, 4), array_slice($w_pol, 4)];
}

// 2. Penyejajaran kata. Ejaan Uthmani menyatukan ya nida dengan kata
//    sesudahnya (misal satu token), sedangkan ejaan sederhana memisahnya jadi
//    dua token. Kalau jumlahnya beda, token sambungan itu digabung kembali
//    supaya kata polos sejajar dengan kata Uthmani. Teks ayat yang disimpan
//    tidak ikut berubah, ini hanya soal pemenggalan untuk tampilan.
const SAMBUNGAN = ['يا', 'ويا', 'ها', 'فيا', 'وها', 'فها'];

function sejajarkan(array $w_pol): array
{
    $hasil = [];
    $n = count($w_pol);
    for ($i = 0; $i < $n; $i++) {
        if (in_array($w_pol[$i], SAMBUNGAN, true) && $i + 1 < $n) {
            $hasil[] = $w_pol[$i] . $w_pol[$i + 1];
            $i++;
        } else {
            $hasil[] = $w_pol[$i];
        }
    }
    return $hasil;
}

// 3. Tanda waqaf dan sajdah berdiri sebagai token sendiri di teks Tanzil.
//    Ditandai supaya tidak dihitung sebagai kata dan tidak pernah ditutup.
function cuma_tanda(string $t): bool
{
    return (bool)preg_match('/^[\x{0615}-\x{061A}\x{06D6}-\x{06ED}\x{08F0}-\x{08FF}]+$/u', $t);
}

// ---- tulis ke basis data ---------------------------------------------------
$pdo = db();
$pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
$pdo->exec('TRUNCATE TABLE kata');
$pdo->exec('TRUNCATE TABLE ayat');
$pdo->exec('TRUNCATE TABLE surah');
$pdo->exec('SET FOREIGN_KEY_CHECKS = 1');

$jml_ayat_surah = [];
foreach ($kunci as $k) {
    $s = (int)explode(':', $k)[0];
    $jml_ayat_surah[$s] = ($jml_ayat_surah[$s] ?? 0) + 1;
}

$st_surah = $pdo->prepare(
    'INSERT INTO surah (id, nama_latin, nama_arab, jumlah_ayat, basmalah) VALUES (?,?,?,?,?)'
);
$n_basmalah = 0;
foreach ($jml_ayat_surah as $id => $jml) {
    $nm  = $nama_surah[$id] ?? ['Surah ' . $id, ''];
    $k1  = $id . ':1';
    [$bas] = potong_basmalah(
        $id,
        preg_split('/\s+/u', $uth[$k1] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [],
        preg_split('/\s+/u', $pol[$k1] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: []
    );
    if ($bas !== null) {
        $n_basmalah++;
    }
    $st_surah->execute([$id, $nm[0] !== '' ? $nm[0] : 'Surah ' . $id, $nm[1], $jml, $bas]);
}
out('Surah ditulis: ' . count($jml_ayat_surah) . ', basmalah dipisah pada ' . $n_basmalah . ' surah.');

$st_ayat = $pdo->prepare(
    'INSERT INTO ayat (surah_id, nomor, juz, teks_uthmani, teks_polos, jumlah_kata) VALUES (?,?,?,?,?,?)'
);
$st_kata = $pdo->prepare(
    'INSERT INTO kata (ayat_id, urutan, teks, teks_polos, huruf_awal, jenis) VALUES (?,?,?,?,?,?)'
);

$tak_sejajar = [];
$n_kata  = 0;
$n_tanda = 0;
$pdo->beginTransaction();
foreach ($kunci as $k) {
    [$s, $a] = array_map('intval', explode(':', $k));

    $w_uth = preg_split('/\s+/u', $uth[$k], -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $w_pol = preg_split('/\s+/u', $pol[$k] ?? '', -1, PREG_SPLIT_NO_EMPTY) ?: [];

    if ($a === 1) {
        [, $w_uth, $w_pol] = potong_basmalah($s, $w_uth, $w_pol);
    }

    // Sejajarkan dulu kalau jumlahnya beda. Kalau masih beda juga, jangan
    // mengarang: pakai kata Uthmani untuk dua-duanya, lalu laporkan ayatnya.
    if (count($w_uth) !== count($w_pol)) {
        $coba = sejajarkan($w_pol);
        if (count($coba) === count($w_uth)) {
            $w_pol = $coba;
        } else {
            $tak_sejajar[] = $s . ':' . $a;
            $w_pol = $w_uth;
        }
    }

    $t_uth = implode(' ', $w_uth);
    $t_pol = implode(' ', $w_pol);

    $jml_kata_nyata = 0;
    foreach ($w_uth as $kata) {
        if (!cuma_tanda($kata)) {
            $jml_kata_nyata++;
        }
    }

    $st_ayat->execute([$s, $a, $juz_untuk[$k] ?? null, $t_uth, $t_pol, $jml_kata_nyata]);
    $ayat_id = (int)$pdo->lastInsertId();

    foreach ($w_uth as $i => $kata) {
        $plain = $w_pol[$i] ?? $kata;
        $tanda = cuma_tanda($kata);
        $awal  = $tanda ? $kata : mb_substr($plain, 0, 1, 'UTF-8');
        $st_kata->execute([$ayat_id, $i + 1, $kata, $plain, $awal, $tanda ? 'waqaf' : 'kata']);
        if ($tanda) {
            $n_tanda++;
        } else {
            $n_kata++;
        }
    }
}
$pdo->commit();

out('Ayat ditulis: ' . count($kunci));
out('Kata ditulis: ' . $n_kata);
out('Tanda waqaf dan sajdah: ' . $n_tanda . ' (tidak dihitung sebagai kata)');
if ($tak_sejajar) {
    out('');
    out('CATATAN: ' . count($tak_sejajar) . ' ayat punya jumlah kata berbeda antara teks');
    out('Uthmani dan teks polos. Untuk ayat itu kata polosnya memakai kata Uthmani,');
    out('jadi mode gundul di ayat tersebut akan tampil berharakat. Daftarnya:');
    out('  ' . implode(', ', array_slice($tak_sejajar, 0, 40))
        . (count($tak_sejajar) > 40 ? ' ...' : ''));
}
out('');
out('Selesai. Jalankan tools/cek_impor.php untuk memeriksa hasilnya.');
