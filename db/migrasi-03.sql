-- TasmiMu migrasi 03 - beralih dari model lembaga ke model rumah
--
-- Lembaga, kelas, guru, dan wali dibuang. Penggantinya rumah, profil, dan
-- perangkat. Orang tua menggantikan peran guru sekaligus wali sekaligus.
--
-- Dasarnya bukan cuma kesederhanaan: UU 27/2022 Pasal 2 ayat (2) menyebut
-- undang-undang itu tidak berlaku untuk pemrosesan data pribadi oleh orang
-- perseorangan dalam kegiatan pribadi atau rumah tangga. Selama satu pasang
-- dipakai satu keluarga untuk anaknya sendiri, urusan persetujuan wali,
-- pengendali data, dan audit tidak berlaku. Tabel tetap memakai rumah_id
-- supaya satu server bisa menampung banyak rumah nanti, dan kalau itu terjadi
-- lapisan persetujuan tinggal dipasang kembali.
--
-- Tabel teks Al-Qur'an (surah, ayat, kata, potongan) TIDAK disentuh.

USE tasmimu;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS kesalahan_tasmi, tasmi, bukti, bantuan, sesi_ayat, sesi,
                     antrean_ulang, tingkat_siswa, target, persetujuan_wali,
                     wali_siswa, anggota_kelas, kelas, audit_akses,
                     pengguna, lembaga;
SET FOREIGN_KEY_CHECKS = 1;

-- --------------------------------------------------------------------- rumah
CREATE TABLE rumah (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  nama     VARCHAR(120) NOT NULL,
  pin_hash VARCHAR(255) NOT NULL,
  rekam_suara TINYINT(1) NOT NULL DEFAULT 0,
  bunyi       TINYINT(1) NOT NULL DEFAULT 1,
  dibuat   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

-- -------------------------------------------------------------------- profil
-- Anak tidak punya kata sandi. Masuk cukup mengetuk wajahnya di pemilih profil.
-- Yang dijaga PIN hanya area orang tua.
CREATE TABLE profil (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rumah_id  INT UNSIGNED NOT NULL,
  nama      VARCHAR(80)  NOT NULL,
  jenis     ENUM('anak','ortu') NOT NULL DEFAULT 'anak',
  avatar    VARCHAR(16)  NOT NULL DEFAULT '',
  warna     VARCHAR(16)  NOT NULL DEFAULT '#0E7180',
  target_sesi TINYINT UNSIGNED NOT NULL DEFAULT 6,
  aktif     TINYINT(1)   NOT NULL DEFAULT 1,
  urutan    SMALLINT UNSIGNED NOT NULL DEFAULT 100,
  dibuat    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_profil_rumah (rumah_id, aktif, urutan),
  CONSTRAINT fk_profil_rumah FOREIGN KEY (rumah_id) REFERENCES rumah(id)
) ENGINE=InnoDB;

-- ----------------------------------------------------------------- perangkat
-- Token panjang umur, supaya aplikasi tidak menanyakan apa pun tiap dibuka.
-- Yang disimpan hash-nya, bukan tokennya.
CREATE TABLE perangkat (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rumah_id    INT UNSIGNED NOT NULL,
  token_hash  CHAR(64) NOT NULL,
  nama        VARCHAR(80) NOT NULL DEFAULT 'Perangkat',
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  terakhir    DATETIME NULL,
  kedaluwarsa DATE NOT NULL,
  UNIQUE KEY uq_token (token_hash),
  KEY idx_perangkat_rumah (rumah_id),
  CONSTRAINT fk_perangkat_rumah FOREIGN KEY (rumah_id) REFERENCES rumah(id)
) ENGINE=InnoDB;

-- ------------------------------------------------------- tingkat per anak/juz
CREATE TABLE tingkat_anak (
  profil_id  INT UNSIGNED NOT NULL,
  juz        TINYINT UNSIGNED NOT NULL,
  tingkat    TINYINT UNSIGNED NOT NULL DEFAULT 0,
  diperbarui DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (profil_id, juz),
  CONSTRAINT fk_tingkat_profil FOREIGN KEY (profil_id) REFERENCES profil(id)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------- sesi
CREATE TABLE sesi (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  profil_id      INT UNSIGNED NOT NULL,
  mulai          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  selesai        DATETIME NULL,
  tingkat        TINYINT UNSIGNED NOT NULL DEFAULT 0,
  surah_id       SMALLINT UNSIGNED NOT NULL,
  ayat_awal      SMALLINT UNSIGNED NOT NULL,
  ayat_akhir     SMALLINT UNSIGNED NOT NULL,
  jumlah_kata    SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  jumlah_bantuan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  detik          INT UNSIGNED NOT NULL DEFAULT 0,
  laju_wajar     TINYINT(1) NOT NULL DEFAULT 1,
  status         ENUM('berjalan','selesai','batal') NOT NULL DEFAULT 'berjalan',
  asal           ENUM('bebas','target','antrean') NOT NULL DEFAULT 'bebas',
  KEY idx_sesi_profil (profil_id, mulai),
  CONSTRAINT fk_sesi_profil FOREIGN KEY (profil_id) REFERENCES profil(id)
) ENGINE=InnoDB;

-- Waktu nyata per ayat, bukan lagi lama sesi dibagi rata. Kolom lama memang
-- menyesatkan: guru bisa membacanya sebagai "ayat ini lama" padahal bukan.
CREATE TABLE sesi_ayat (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sesi_id        INT UNSIGNED NOT NULL,
  ayat_id        MEDIUMINT UNSIGNED NOT NULL,
  detik          SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  detik_terukur  TINYINT(1) NOT NULL DEFAULT 0,
  jumlah_bantuan SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  macet          TINYINT(1) NOT NULL DEFAULT 0,
  aku_rasa       ENUM('lancar','ragu','ulangi') NULL,
  UNIQUE KEY uq_sesi_ayat (sesi_id, ayat_id),
  CONSTRAINT fk_sa_sesi FOREIGN KEY (sesi_id) REFERENCES sesi(id),
  CONSTRAINT fk_sa_ayat FOREIGN KEY (ayat_id) REFERENCES ayat(id)
) ENGINE=InnoDB;

CREATE TABLE bantuan (
  id      INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sesi_id INT UNSIGNED NOT NULL,
  ayat_id MEDIUMINT UNSIGNED NOT NULL,
  kata_id INT UNSIGNED NOT NULL,
  waktu   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_bantuan_sesi (sesi_id),
  KEY idx_bantuan_ayat (ayat_id),
  CONSTRAINT fk_bantuan_sesi FOREIGN KEY (sesi_id) REFERENCES sesi(id)
) ENGINE=InnoDB;

CREATE TABLE antrean_ulang (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  profil_id      INT UNSIGNED NOT NULL,
  ayat_id        MEDIUMINT UNSIGNED NOT NULL,
  tahap          TINYINT UNSIGNED NOT NULL DEFAULT 1,
  jatuh_tempo    DATE NOT NULL,
  terakhir_macet DATE NOT NULL,
  jumlah_macet   SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  UNIQUE KEY uq_antrean (profil_id, ayat_id),
  KEY idx_antrean_tempo (profil_id, jatuh_tempo),
  CONSTRAINT fk_antrean_profil FOREIGN KEY (profil_id) REFERENCES profil(id),
  CONSTRAINT fk_antrean_ayat   FOREIGN KEY (ayat_id)   REFERENCES ayat(id)
) ENGINE=InnoDB;

CREATE TABLE target (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rumah_id    INT UNSIGNED NOT NULL,
  profil_id   INT UNSIGNED NOT NULL,
  surah_id    SMALLINT UNSIGNED NOT NULL,
  ayat_awal   SMALLINT UNSIGNED NOT NULL,
  ayat_akhir  SMALLINT UNSIGNED NOT NULL,
  tingkat_min TINYINT UNSIGNED NOT NULL DEFAULT 2,
  tenggat     DATE NULL,
  aktif       TINYINT(1) NOT NULL DEFAULT 1,
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_target_profil (profil_id, aktif),
  CONSTRAINT fk_target_rumah  FOREIGN KEY (rumah_id)  REFERENCES rumah(id),
  CONSTRAINT fk_target_profil FOREIGN KEY (profil_id) REFERENCES profil(id)
) ENGINE=InnoDB;

-- Tasmi jadi "simakan": disimak ayah atau ibu, bukan guru lembaga.
CREATE TABLE simakan (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  profil_id  INT UNSIGNED NOT NULL,
  oleh       INT UNSIGNED NOT NULL,
  tanggal    DATE NOT NULL,
  surah_id   SMALLINT UNSIGNED NOT NULL,
  ayat_awal  SMALLINT UNSIGNED NOT NULL,
  ayat_akhir SMALLINT UNSIGNED NOT NULL,
  hasil      ENUM('lancar','kurang','mengulang') NOT NULL,
  catatan    TEXT NULL,
  dibuat     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_simakan_profil (profil_id, tanggal),
  CONSTRAINT fk_simakan_profil FOREIGN KEY (profil_id) REFERENCES profil(id),
  CONSTRAINT fk_simakan_oleh   FOREIGN KEY (oleh)      REFERENCES profil(id)
) ENGINE=InnoDB;

CREATE TABLE kesalahan_simakan (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  simakan_id INT UNSIGNED NOT NULL,
  ayat_id    MEDIUMINT UNSIGNED NOT NULL,
  jenis      ENUM('lupa','tertukar','makhraj','tajwid','waqaf') NOT NULL,
  KEY idx_ks_simakan (simakan_id),
  CONSTRAINT fk_ks_simakan FOREIGN KEY (simakan_id) REFERENCES simakan(id),
  CONSTRAINT fk_ks_ayat    FOREIGN KEY (ayat_id)    REFERENCES ayat(id)
) ENGINE=InnoDB;

CREATE TABLE bukti (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sesi_id     INT UNSIGNED NOT NULL,
  profil_id   INT UNSIGNED NOT NULL,
  ayat_id     MEDIUMINT UNSIGNED NULL,
  berkas      VARCHAR(160) NOT NULL,
  ukuran      INT UNSIGNED NOT NULL DEFAULT 0,
  detik       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  kedaluwarsa DATE NOT NULL,
  KEY idx_bukti_sesi (sesi_id),
  KEY idx_bukti_hapus (kedaluwarsa),
  CONSTRAINT fk_bukti_sesi   FOREIGN KEY (sesi_id)   REFERENCES sesi(id),
  CONSTRAINT fk_bukti_profil FOREIGN KEY (profil_id) REFERENCES profil(id)
) ENGINE=InnoDB;

-- Lencana dan rentetan hari, bahan layar selesai sesi.
CREATE TABLE lencana (
  id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  profil_id INT UNSIGNED NOT NULL,
  kode      VARCHAR(60) NOT NULL,
  judul     VARCHAR(120) NOT NULL,
  didapat   DATE NOT NULL,
  UNIQUE KEY uq_lencana (profil_id, kode),
  CONSTRAINT fk_lencana_profil FOREIGN KEY (profil_id) REFERENCES profil(id)
) ENGINE=InnoDB;
