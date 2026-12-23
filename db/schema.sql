-- TasmiMu - skema MariaDB tahap 1
-- Jalankan sekali:  mysql -u root < db/schema.sql
-- Teks Al-Qur'an TIDAK ada di berkas ini. Teks diimpor dari Tanzil Project
-- lewat tools/import_quran.php. Lihat data/BACA-DULU.txt.

SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS tasmimu
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tasmimu;

-- ---------------------------------------------------------------- lembaga
CREATE TABLE IF NOT EXISTS lembaga (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  kode        VARCHAR(40)  NOT NULL,
  nama        VARCHAR(160) NOT NULL,
  rekam_suara TINYINT(1)   NOT NULL DEFAULT 0,  -- saklar tahap 3, mati bawaan
  dibuat      DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_lembaga_kode (kode)
) ENGINE=InnoDB;

-- --------------------------------------------------------------- pengguna
CREATE TABLE IF NOT EXISTS pengguna (
  id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lembaga_id      INT UNSIGNED NOT NULL,
  nama            VARCHAR(120) NOT NULL,
  username        VARCHAR(60)  NOT NULL,
  kata_sandi_hash VARCHAR(255) NOT NULL,
  peran           ENUM('siswa','guru','wali','admin') NOT NULL,
  aktif           TINYINT(1)   NOT NULL DEFAULT 1,
  dibuat          DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_pengguna (lembaga_id, username),
  KEY idx_pengguna_peran (lembaga_id, peran),
  CONSTRAINT fk_pengguna_lembaga FOREIGN KEY (lembaga_id) REFERENCES lembaga(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------------ kelas
CREATE TABLE IF NOT EXISTS kelas (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lembaga_id INT UNSIGNED NOT NULL,
  nama       VARCHAR(80)  NOT NULL,
  guru_id    INT UNSIGNED NULL,
  CONSTRAINT fk_kelas_lembaga FOREIGN KEY (lembaga_id) REFERENCES lembaga(id),
  CONSTRAINT fk_kelas_guru    FOREIGN KEY (guru_id)    REFERENCES pengguna(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS anggota_kelas (
  kelas_id INT UNSIGNED NOT NULL,
  siswa_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (kelas_id, siswa_id),
  CONSTRAINT fk_ak_kelas FOREIGN KEY (kelas_id) REFERENCES kelas(id),
  CONSTRAINT fk_ak_siswa FOREIGN KEY (siswa_id) REFERENCES pengguna(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------ teks Al-Qur'an
-- Sumber: Tanzil Project (tanzil.net), lisensi Creative Commons Attribution 3.0.
-- Teks disimpan apa adanya, tidak diubah. Pemecahan jadi kata hanya untuk tampilan.
CREATE TABLE IF NOT EXISTS surah (
  id          SMALLINT UNSIGNED PRIMARY KEY,
  nama_latin  VARCHAR(60)  NOT NULL,
  nama_arab   VARCHAR(80)  NOT NULL DEFAULT '',
  jumlah_ayat SMALLINT UNSIGNED NOT NULL,
  -- Basmalah dipisah ke sini untuk surah selain Al-Fatihah dan At-Taubah,
  -- karena di mushaf ia kepala surah, bukan bagian ayat 1.
  basmalah    VARCHAR(160) NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS ayat (
  id           MEDIUMINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  surah_id     SMALLINT UNSIGNED NOT NULL,
  nomor        SMALLINT UNSIGNED NOT NULL,
  juz          TINYINT UNSIGNED NULL,
  teks_uthmani TEXT NOT NULL,
  teks_polos   TEXT NOT NULL,
  jumlah_kata  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  UNIQUE KEY uq_ayat (surah_id, nomor),
  KEY idx_ayat_juz (juz)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS kata (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ayat_id    MEDIUMINT UNSIGNED NOT NULL,
  urutan     SMALLINT UNSIGNED NOT NULL,
  teks       VARCHAR(160) NOT NULL,
  teks_polos VARCHAR(160) NOT NULL,
  huruf_awal VARCHAR(12)  NOT NULL,
  -- 'waqaf' untuk tanda waqaf dan sajdah yang berdiri sebagai token sendiri.
  -- Tanda ini tidak pernah ditutup dan tidak ikut dihitung sebagai bantuan.
  jenis      ENUM('kata','waqaf') NOT NULL DEFAULT 'kata',
  UNIQUE KEY uq_kata (ayat_id, urutan),
  CONSTRAINT fk_kata_ayat FOREIGN KEY (ayat_id) REFERENCES ayat(id)
) ENGINE=InnoDB;

-- ------------------------------------------------- tingkat per siswa per juz
-- Tingkat disimpan per juz, bukan satu angka per siswa:
-- anak yang tingkat 5 di juz 30 wajar mulai dari tingkat 1 di juz 1.
CREATE TABLE IF NOT EXISTS tingkat_siswa (
  siswa_id   INT UNSIGNED NOT NULL,
  juz        TINYINT UNSIGNED NOT NULL,
  tingkat    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  diperbarui DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (siswa_id, juz),
  CONSTRAINT fk_tingkat_siswa FOREIGN KEY (siswa_id) REFERENCES pengguna(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------------------- sesi
CREATE TABLE IF NOT EXISTS sesi (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siswa_id       INT UNSIGNED NOT NULL,
  mulai          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  selesai        DATETIME NULL,
  tingkat        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  surah_id       SMALLINT UNSIGNED NOT NULL,
  ayat_awal      SMALLINT UNSIGNED NOT NULL,
  ayat_akhir     SMALLINT UNSIGNED NOT NULL,
  jumlah_kata    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  jumlah_bantuan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  status         ENUM('berjalan','selesai','batal') NOT NULL DEFAULT 'berjalan',
  KEY idx_sesi_siswa (siswa_id, mulai),
  CONSTRAINT fk_sesi_siswa FOREIGN KEY (siswa_id) REFERENCES pengguna(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS sesi_ayat (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sesi_id        INT UNSIGNED NOT NULL,
  ayat_id        MEDIUMINT UNSIGNED NOT NULL,
  detik          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  jumlah_bantuan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  macet          TINYINT(1) NOT NULL DEFAULT 0,
  UNIQUE KEY uq_sesi_ayat (sesi_id, ayat_id),
  KEY idx_sesi_ayat_sesi (sesi_id),
  CONSTRAINT fk_sa_sesi FOREIGN KEY (sesi_id) REFERENCES sesi(id),
  CONSTRAINT fk_sa_ayat FOREIGN KEY (ayat_id) REFERENCES ayat(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS bantuan (
  id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sesi_id INT UNSIGNED NOT NULL,
  ayat_id MEDIUMINT UNSIGNED NOT NULL,
  kata_id INT UNSIGNED NOT NULL,
  waktu   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_bantuan_sesi (sesi_id),
  KEY idx_bantuan_ayat (ayat_id),
  CONSTRAINT fk_bantuan_sesi FOREIGN KEY (sesi_id) REFERENCES sesi(id)
) ENGINE=InnoDB;
