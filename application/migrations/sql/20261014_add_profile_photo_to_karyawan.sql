-- Jalankan satu kali pada database db_karyawan_qr.
-- Periksa dahulu apakah kolom user_photo sudah tersedia.
SHOW COLUMNS FROM db_karyawan_qr.karyawan LIKE 'user_photo';

ALTER TABLE db_karyawan_qr.karyawan
    ADD COLUMN user_photo VARCHAR(255) NULL DEFAULT NULL;
