-- Urutan potongan target: urut (melanjutkan) atau acak (merata, yang paling
-- jarang dimurajaah lebih dulu).
ALTER TABLE target
  ADD COLUMN urutan ENUM('urut','acak') NOT NULL DEFAULT 'urut' AFTER potongan;
