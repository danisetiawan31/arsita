-- Fake data for local development. See ../README.md for the logins.
USE db_karyawan_qr;
INSERT INTO divisi (divisiid, namadiv, shift1, shift2, shift3, jumat) VALUES
  (1, 'Poli Umum', '07:30-16:00', NULL, NULL, '07:30-16:30'),
  (2, 'Rawat Inap', '07:30-14:30', '14:00-21:30', '21:00-07:30', NULL);
INSERT INTO tipe_pegawai (tipe_pegawai_id, ket_tipe_pegawai) VALUES (1, 'Dokter'), (2, 'Perawat'), (3, 'Staf');
INSERT INTO karyawan (karyawanid, nip, nik, nama, nama_asli, divisiid, jabatan, status_pegawai, tipe_pegawai_id,
  pin, pin_sha256, mpin, jeniskelamin, PEGAWAI_ID_SIMRS) VALUES
  (1, '900000000000000001', '0000000000000001', 'dr. Contoh Satu', 'Contoh Satu', 1, 'Dokter Umum', 'PNS', 1,
   '$2y$12$wuwJVDUOPaDMpI064y1tyeTevxYIFUzHk91F2hgq40z93ycC0xCW6', SHA2('123456', 256), '123456', 'L', 1),
  (2, '900000000000000002', '0000000000000002', 'Contoh Dua', 'Contoh Dua', 2, 'Perawat', 'BLU', 2,
   '$2y$12$lb9gSeOyQjwq6F1oKC0n4uxHpx3pCBHbaw7MytXsbR3CeX.bGBeoK', SHA2('654321', 256), '654321', 'P', NULL);

USE db_absen_qr;
INSERT INTO tipe_pegawai SELECT * FROM db_karyawan_qr.tipe_pegawai;
INSERT INTO users (username, password, fullname, role, karyawan_id) VALUES
  ('admin', '$2y$12$na/tgck07YPQi69sgQAgiuYB9je3aGKNgFSc7Sg6.3aMcHlmPQiGS', 'Admin Lokal', 'admin', NULL),
  ('approver', '$2y$12$m9At.qFGGTFo2wNF7jFPx.eR9Tv5cP0hnbQMuByoOM6tAbr2t9N.W', 'Penyetuju Lokal', 'approver_simrs', NULL);
-- The radius covers the whole planet so attendance works from anywhere locally.
INSERT INTO attendance_locations (id, name, lat, lng, radius, is_active, st_aktif_simrs) VALUES
  (1, 'Lokasi Uji Lokal', -6.16404223, 106.63626194, 30000000, 1, 0),
  (10, 'Lokasi SIMRS Lokal', -6.16404223, 106.63626194, 30000000, 0, 1);

USE db_simrs;
INSERT INTO m_pegawai VALUES (1, '0000000000000001', '900000000000000001', 'dr. Contoh Satu', 1, 1, NULL);
INSERT INTO m_app_modul VALUES (1, 'Rawat Jalan');
INSERT INTO m_unit VALUES (1, 'Poliklinik');
INSERT INTO m_ruang VALUES (1, 'Poli Umum');
INSERT INTO m_app_user VALUES (1, 'contoh.dokter', 1, 1, 1, 1);
