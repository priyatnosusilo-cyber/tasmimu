-- TasmiMu migrasi 02 - tahap 2 sampai 4
-- Jalankan lewat phpMyAdmin, tab Import, atau tempel di tab SQL.

USE tasmimu;

-- Potongan ayat panjang. Ayat juz 1 bisa puluhan kata, tidak muat satu layar
-- untuk anak SD. Pemotongan hanya jatuh pada tanda waqaf, tidak pernah di
-- tengah frasa. Hanya ayat panjang yang punya baris di sini.
CREATE TABLE IF NOT EXISTS potongan (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ayat_id     MEDIUMINT UNSIGNED NOT NULL,
  urutan      SMALLINT UNSIGNED NOT NULL,
  kata_awal   SMALLINT UNSIGNED NOT NULL,
  kata_akhir  SMALLINT UNSIGNED NOT NULL,
  jumlah_kata SMALLINT UNSIGNED NOT NULL,
  UNIQUE KEY uq_potongan (ayat_id, urutan),
  CONSTRAINT fk_potongan_ayat FOREIGN KEY (ayat_id) REFERENCES ayat(id)
) ENGINE=InnoDB;

-- Hubungan wali dengan anaknya. Wali hanya boleh melihat anaknya sendiri.
CREATE TABLE IF NOT EXISTS wali_siswa (
  wali_id   INT UNSIGNED NOT NULL,
  siswa_id  INT UNSIGNED NOT NULL,
  hubungan  VARCHAR(40) NOT NULL DEFAULT 'wali',
  PRIMARY KEY (wali_id, siswa_id),
  CONSTRAINT fk_ws_wali  FOREIGN KEY (wali_id)  REFERENCES pengguna(id),
  CONSTRAINT fk_ws_siswa FOREIGN KEY (siswa_id) REFERENCES pengguna(id)
) ENGINE=InnoDB;

-- Persetujuan wali. Menurut Pasal 25 UU 27/2022, pemrosesan data anak wajib
-- mendapat persetujuan orang tua atau wali. Guru yang mengumpulkan dan
-- memasukkan, wali yang menandatangani, lembaga yang jadi pengendali data.
CREATE TABLE IF NOT EXISTS persetujuan_wali (
  id           INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siswa_id     INT UNSIGNED NOT NULL,
  wali_nama    VARCHAR(120) NOT NULL,
  cakupan      ENUM('data','suara') NOT NULL DEFAULT 'data',
  cara         ENUM('kertas','lisan','daring') NOT NULL DEFAULT 'kertas',
  tanggal      DATE NOT NULL,
  dicatat_oleh INT UNSIGNED NOT NULL,
  catatan      VARCHAR(255) NULL,
  dicabut      DATE NULL,
  dibuat       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_persetujuan (siswa_id, cakupan, dicabut),
  CONSTRAINT fk_pw_siswa FOREIGN KEY (siswa_id)     REFERENCES pengguna(id),
  CONSTRAINT fk_pw_guru  FOREIGN KEY (dicatat_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB;

-- Target hafalan dari guru, untuk satu kelas atau satu siswa.
CREATE TABLE IF NOT EXISTS target (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lembaga_id  INT UNSIGNED NOT NULL,
  kelas_id    INT UNSIGNED NULL,
  siswa_id    INT UNSIGNED NULL,
  surah_id    SMALLINT UNSIGNED NOT NULL,
  ayat_awal   SMALLINT UNSIGNED NOT NULL,
  ayat_akhir  SMALLINT UNSIGNED NOT NULL,
  tingkat_min TINYINT UNSIGNED NOT NULL DEFAULT 2,
  tenggat     DATE NULL,
  aktif       TINYINT(1) NOT NULL DEFAULT 1,
  dibuat_oleh INT UNSIGNED NOT NULL,
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_target_kelas (kelas_id, aktif),
  KEY idx_target_siswa (siswa_id, aktif),
  CONSTRAINT fk_target_lembaga FOREIGN KEY (lembaga_id)  REFERENCES lembaga(id),
  CONSTRAINT fk_target_guru    FOREIGN KEY (dibuat_oleh) REFERENCES pengguna(id)
) ENGINE=InnoDB;

-- Antrean ulang. Ayat yang macet muncul lagi besok, lalu jaraknya melebar.
-- Tahap 1 besok, 2 tiga hari, 3 sepekan, 4 dua pekan, 5 sebulan lalu keluar.
CREATE TABLE IF NOT EXISTS antrean_ulang (
  id             INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siswa_id       INT UNSIGNED NOT NULL,
  ayat_id        MEDIUMINT UNSIGNED NOT NULL,
  tahap          TINYINT UNSIGNED NOT NULL DEFAULT 1,
  jatuh_tempo    DATE NOT NULL,
  terakhir_macet DATE NOT NULL,
  jumlah_macet   SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  UNIQUE KEY uq_antrean (siswa_id, ayat_id),
  KEY idx_antrean_tempo (siswa_id, jatuh_tempo),
  CONSTRAINT fk_antrean_siswa FOREIGN KEY (siswa_id) REFERENCES pengguna(id),
  CONSTRAINT fk_antrean_ayat  FOREIGN KEY (ayat_id)  REFERENCES ayat(id)
) ENGINE=InnoDB;

-- Penilaian tasmi oleh guru. Memakai hitungan kesalahan, bukan nilai seratus.
CREATE TABLE IF NOT EXISTS tasmi (
  id         INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  siswa_id   INT UNSIGNED NOT NULL,
  guru_id    INT UNSIGNED NOT NULL,
  tanggal    DATE NOT NULL,
  surah_id   SMALLINT UNSIGNED NOT NULL,
  ayat_awal  SMALLINT UNSIGNED NOT NULL,
  ayat_akhir SMALLINT UNSIGNED NOT NULL,
  hasil      ENUM('lancar','kurang','mengulang') NOT NULL,
  catatan    TEXT NULL,
  dibuat     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tasmi_siswa (siswa_id, tanggal),
  CONSTRAINT fk_tasmi_siswa FOREIGN KEY (siswa_id) REFERENCES pengguna(id),
  CONSTRAINT fk_tasmi_guru  FOREIGN KEY (guru_id)  REFERENCES pengguna(id)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS kesalahan_tasmi (
  id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tasmi_id INT UNSIGNED NOT NULL,
  ayat_id  MEDIUMINT UNSIGNED NOT NULL,
  jenis    ENUM('lupa','tertukar','makhraj','tajwid','waqaf') NOT NULL,
  KEY idx_kt_tasmi (tasmi_id),
  CONSTRAINT fk_kt_tasmi FOREIGN KEY (tasmi_id) REFERENCES tasmi(id),
  CONSTRAINT fk_kt_ayat  FOREIGN KEY (ayat_id)  REFERENCES ayat(id)
) ENGINE=InnoDB;

-- Bukti rekaman suara. Hanya terisi kalau lembaga menyalakan saklarnya dan
-- wali sudah memberi persetujuan cakupan 'suara'. Berkas disimpan di luar
-- akar web dan dihapus otomatis setelah kedaluwarsa.
CREATE TABLE IF NOT EXISTS bukti (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  sesi_id     INT UNSIGNED NOT NULL,
  siswa_id    INT UNSIGNED NOT NULL,
  ayat_id     MEDIUMINT UNSIGNED NULL,
  berkas      VARCHAR(160) NOT NULL,
  ukuran      INT UNSIGNED NOT NULL DEFAULT 0,
  detik       SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  dibuat      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  kedaluwarsa DATE NOT NULL,
  KEY idx_bukti_sesi (sesi_id),
  KEY idx_bukti_hapus (kedaluwarsa),
  CONSTRAINT fk_bukti_sesi  FOREIGN KEY (sesi_id)  REFERENCES sesi(id),
  CONSTRAINT fk_bukti_siswa FOREIGN KEY (siswa_id) REFERENCES pengguna(id)
) ENGINE=InnoDB;

-- Catatan siapa membuka apa. Wajib ada sejak awal, bukan tambahan nanti.
CREATE TABLE IF NOT EXISTS audit_akses (
  id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  pengguna_id INT UNSIGNED NULL,
  aksi        VARCHAR(40) NOT NULL,
  objek       VARCHAR(40) NOT NULL,
  objek_id    INT UNSIGNED NULL,
  ip          VARCHAR(45) NULL,
  waktu       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_audit_waktu (waktu),
  KEY idx_audit_pengguna (pengguna_id, waktu)
) ENGINE=InnoDB;

-- Sesi perlu tahu dari mana datangnya dan berapa potongan yang dikerjakan.
ALTER TABLE sesi
  ADD COLUMN asal ENUM('bebas','target','antrean') NOT NULL DEFAULT 'bebas' AFTER status;
