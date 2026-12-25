-- Penilaian sendiri (self assessment) disimpan di tabel verifikasi yang sama,
-- dibedakan dengan kolom sumber. Untuk penilaian sendiri, penyimak_id = orangnya sendiri.
ALTER TABLE verifikasi
  ADD COLUMN sumber ENUM('ortu','mandiri') NOT NULL DEFAULT 'ortu' AFTER penyimak_id;
