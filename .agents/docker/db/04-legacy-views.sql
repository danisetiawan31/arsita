-- Presensi Manual joins employee tables without naming their database, so it
-- expects them in db_absen_qr. These views stand in for that.
USE db_absen_qr;
CREATE VIEW karyawan AS SELECT * FROM db_karyawan_qr.karyawan;
CREATE VIEW divisi AS SELECT * FROM db_karyawan_qr.divisi;
