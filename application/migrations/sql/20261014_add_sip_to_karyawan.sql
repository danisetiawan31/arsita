-- Jalankan manual satu kali pada database karyawan.
-- Cek dahulu; jika kedua kolom sudah ada, ALTER TABLE tidak perlu dijalankan.
SHOW COLUMNS FROM db_karyawan_qr.karyawan LIKE 'nomor_sip';
SHOW COLUMNS FROM db_karyawan_qr.karyawan LIKE 'sip_berlaku_sampai';

-- Penambahan kolom tidak mengubah nilai data karyawan yang sudah tersimpan.
ALTER TABLE db_karyawan_qr.karyawan
    ADD COLUMN nomor_sip VARCHAR(100) NULL DEFAULT NULL,
    ADD COLUMN sip_berlaku_sampai DATE NULL DEFAULT NULL;
