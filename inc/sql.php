<?php
declare(strict_types=1);
require_once __DIR__ . '/db.php';

/**
 * Pemecah dan pelari berkas migrasi, dipakai bersama oleh tools/migrasi.php
 * (baris perintah, aman di server) dan tools/jalankan_sql.php (peramban,
 * hanya untuk localhost dan tidak ikut naik ke server).
 */

/** Memecah berkas SQL jadi perintah, menghormati kutip tunggal dan ''. */
function pecah_sql(string $sql): array
{
    $keluar = [];
    $kini   = '';
    $dalam  = false;
    $n      = strlen($sql);

    for ($i = 0; $i < $n; $i++) {
        $c = $sql[$i];

        if ($dalam) {
            $kini .= $c;
            if ($c === "'") {
                if ($i + 1 < $n && $sql[$i + 1] === "'") {
                    $kini .= $sql[++$i];
                } else {
                    $dalam = false;
                }
            }
            continue;
        }

        if ($c === '-' && $i + 1 < $n && $sql[$i + 1] === '-') {
            while ($i < $n && $sql[$i] !== "\n") {
                $i++;
            }
            $kini .= "\n";
            continue;
        }

        if ($c === "'") {
            $dalam = true;
            $kini .= $c;
            continue;
        }

        if ($c === ';') {
            if (trim($kini) !== '') {
                $keluar[] = trim($kini);
            }
            $kini = '';
            continue;
        }

        $kini .= $c;
    }
    if (trim($kini) !== '') {
        $keluar[] = trim($kini);
    }
    return $keluar;
}

/** Galat yang aman diabaikan kalau berkas yang sama dijalankan dua kali. */
function galat_sudah_ada(string $pesan): bool
{
    foreach (['already exists', 'Duplicate column', 'Duplicate key name',
              'check that column/key exists'] as $tanda) {
        if (str_contains($pesan, $tanda)) {
            return true;
        }
    }
    return false;
}

/**
 * Menjalankan satu berkas. Mengembalikan [ok, lewat, gagal, baris laporan].
 * $tulis dipanggil per baris supaya pemanggilnya bebas mau dicetak ke layar
 * atau ke halaman.
 */
function jalankan_berkas_sql(string $jalur, callable $tulis): array
{
    $perintah = pecah_sql((string)file_get_contents($jalur));
    $db = db();
    $ok = $lewat = $gagal = 0;

    foreach ($perintah as $i => $q) {
        $judul = preg_replace('/\s+/', ' ', substr($q, 0, 62));
        try {
            $n = $db->exec($q);
            $ok++;
            $tulis(sprintf('%3d. OK     %s%s', $i + 1, $judul,
                   ($n !== false && $n > 0) ? "  [$n baris]" : ''));
        } catch (PDOException $e) {
            $pesan = $e->getMessage();
            if (galat_sudah_ada($pesan)) {
                $lewat++;
                $tulis(sprintf('%3d. LEWAT  %s  (sudah ada)', $i + 1, $judul));
                continue;
            }
            $gagal++;
            $tulis(sprintf("%3d. GAGAL  %s\n       %s", $i + 1, $judul, $pesan));
        }
    }
    return [$ok, $lewat, $gagal];
}
