-- Arti (terjemahan) per ayat, ditampilkan kecil di bawah ayat saat murajaah.
-- Diisi lewat tools/import_terjemah.php dari berkas di folder data/.
-- Kredit sumbernya disimpan di setelan 'terjemah_kredit' dan tampil di kaki
-- halaman, sesuai syarat penerbit terjemahan.

CREATE TABLE IF NOT EXISTS terjemah (
  ayat_id INT UNSIGNED NOT NULL PRIMARY KEY,
  teks    TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
