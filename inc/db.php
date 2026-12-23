<?php
declare(strict_types=1);

function cfg(): array
{
    static $cfg = null;
    if ($cfg === null) {
        $cfg = require __DIR__ . '/../config.php';
    }
    return $cfg;
}

/**
 * Zona waktu aplikasi, dipasang sekali untuk PHP dan untuk MySQL.
 *
 * Tanpa ini PHP dan MySQL memakai jam bawaan mesinnya masing-masing, dan
 * keduanya belum tentu WIB. Kalau server memakai UTC, dari 00.00 sampai
 * 07.00 WIB aplikasi menganggap masih kemarin: sesi setelah Subuh, jam
 * murajaah yang paling umum, terhitung untuk hari kemarin, dan target harian
 * serta rentetan hari jadi salah.
 */
function zona_waktu(): string
{
    $z = (string)(cfg()['zona'] ?? 'Asia/Jakarta');
    return in_array($z, timezone_identifiers_list(), true) ? $z : 'Asia/Jakarta';
}
date_default_timezone_set(zona_waktu());

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg()['db'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['nama']);
        $pdo = new PDO($dsn, $c['user'], $c['sandi'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
        // Selisih angka, bukan nama zona, supaya tidak bergantung pada tabel
        // zona waktu MySQL yang sering kosong. Indonesia tidak memakai jam
        // musim panas, jadi selisihnya tetap.
        $pdo->exec("SET time_zone = '" . (new DateTime('now'))->format('P') . "'");
    }
    return $pdo;
}

/** @return array<int,array<string,mixed>> */
function ambil(string $sql, array $p = []): array
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->fetchAll();
}

function ambil1(string $sql, array $p = []): ?array
{
    $r = ambil($sql, $p);
    return $r[0] ?? null;
}

function jalan(string $sql, array $p = []): int
{
    $st = db()->prepare($sql);
    $st->execute($p);
    return $st->rowCount();
}

function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
