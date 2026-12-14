-- Local development schema, REBUILT FROM THE APPLICATION CODE. No server dump was
-- available, so types, lengths, indexes and defaults are estimates.
-- To use a real schema instead, replace this file with `mysqldump --no-data` output
-- then run "down -v" and "up -d" (see ../README.md).
CREATE DATABASE IF NOT EXISTS db_absen_qr;
CREATE DATABASE IF NOT EXISTS db_karyawan_qr;
CREATE DATABASE IF NOT EXISTS db_simrs;
GRANT ALL PRIVILEGES ON db_absen_qr.* TO 'absen'@'%';
GRANT ALL PRIVILEGES ON db_karyawan_qr.* TO 'absen'@'%';
GRANT ALL PRIVILEGES ON db_simrs.* TO 'absen'@'%';

USE db_karyawan_qr;

CREATE TABLE divisi (
  divisiid INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  namadiv VARCHAR(150) NOT NULL,
  st_aktif TINYINT NOT NULL DEFAULT 1,
  shift1 VARCHAR(11) NULL,
  shift2 VARCHAR(11) NULL,
  shift3 VARCHAR(11) NULL,
  jumat VARCHAR(11) NULL
);

CREATE TABLE tipe_pegawai (
  tipe_pegawai_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ket_tipe_pegawai VARCHAR(100) NOT NULL
);

CREATE TABLE karyawan (
  karyawanid INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nip VARCHAR(50) NULL,
  nik VARCHAR(16) NULL,
  nama VARCHAR(255) NOT NULL,
  nama_asli VARCHAR(255) NULL,
  divisiid INT NULL,
  jabatan VARCHAR(255) NULL,
  status_pegawai VARCHAR(20) NULL,
  jenispegawai VARCHAR(20) NULL,
  tipe_pegawai_id INT NULL,
  st_aktif TINYINT NULL DEFAULT 1,
  pin VARCHAR(255) NULL,
  pin_sha256 CHAR(64) NULL,
  mpin VARCHAR(20) NULL,
  token TEXT NULL,
  email VARCHAR(254) NULL,
  telpon VARCHAR(30) NULL,
  tgllahir DATE NULL,
  jeniskelamin VARCHAR(1) NULL,
  user_photo VARCHAR(255) NULL,
  nomor_sip VARCHAR(100) NULL,
  sip_berlaku_sampai DATE NULL,
  PEGAWAI_ID_SIMRS INT NULL,
  ST_AKSES_SIMRS TINYINT NULL,
  keterangan_nonaktif VARCHAR(255) NULL,
  tgl_nonaktif DATE NULL
);

CREATE TABLE payroll_p3k (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nip VARCHAR(50) NULL,
  jabatan VARCHAR(255) NULL,
  pendidikan VARCHAR(100) NULL,
  gt VARCHAR(50) NULL,
  tmt VARCHAR(30) NULL,
  tgl_perhitungan DATE NULL,
  tahun VARCHAR(4) NULL,
  bulan VARCHAR(20) NULL,
  golongan VARCHAR(30) NULL,
  koding VARCHAR(50) NULL,
  grade VARCHAR(30) NULL,
  insentif DECIMAL(15,2) NULL,
  gapok_p3k DECIMAL(15,2) NULL,
  uang_makan DECIMAL(15,2) NULL,
  tunjangan_beras DECIMAL(15,2) NULL,
  tunjangan_bpjs_kesehatan DECIMAL(15,2) NULL,
  tunjangan_bpjs_tk DECIMAL(15,2) NULL,
  bruto DECIMAL(15,2) NULL,
  pembayaran_bpjs_kesehatan DECIMAL(15,2) NULL,
  pembayaran_bpjs_tk DECIMAL(15,2) NULL,
  pendapatan_bpjs DECIMAL(15,2) NULL,
  potongan_uang_makan DECIMAL(15,2) NULL,
  total_potongan DECIMAL(15,2) NULL,
  pendapatan_setelah_potongan DECIMAL(15,2) NULL,
  pajak DECIMAL(15,2) NULL,
  netto DECIMAL(15,2) NULL,
  dplk_bri DECIMAL(15,2) NULL,
  sewa_lahan_asset DECIMAL(15,2) NULL,
  take_home_pay DECIMAL(15,2) NULL,
  pajak_insertif DECIMAL(15,2) NULL,
  iuran_bpjskes DECIMAL(15,2) NULL,
  iuran_bpjskesrs DECIMAL(15,2) NULL
);

CREATE TABLE payroll_thl (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nip VARCHAR(50) NULL,
  jabatan VARCHAR(255) NULL,
  pendidikan VARCHAR(100) NULL,
  gt VARCHAR(50) NULL,
  tmt VARCHAR(30) NULL,
  tgl_perhitungan DATE NULL,
  tahun VARCHAR(4) NULL,
  bulan VARCHAR(20) NULL,
  golongan VARCHAR(30) NULL,
  koding VARCHAR(50) NULL,
  grade VARCHAR(30) NULL,
  insentif DECIMAL(15,2) NULL,
  gapok_p3k DECIMAL(15,2) NULL,
  uang_makan DECIMAL(15,2) NULL,
  tunjangan_beras DECIMAL(15,2) NULL,
  tunjangan_bpjs_kesehatan DECIMAL(15,2) NULL,
  tunjangan_bpjs_tk DECIMAL(15,2) NULL,
  bruto DECIMAL(15,2) NULL,
  pembayaran_bpjs_kesehatan DECIMAL(15,2) NULL,
  pembayaran_bpjs_tk DECIMAL(15,2) NULL,
  pendapatan_bpjs DECIMAL(15,2) NULL,
  potongan_uang_makan DECIMAL(15,2) NULL,
  total_potongan DECIMAL(15,2) NULL,
  pendapatan_setelah_potongan DECIMAL(15,2) NULL,
  pajak DECIMAL(15,2) NULL,
  netto DECIMAL(15,2) NULL,
  dplk_bri DECIMAL(15,2) NULL,
  sewa_lahan_asset DECIMAL(15,2) NULL,
  take_home_pay DECIMAL(15,2) NULL,
  pajak_insertif DECIMAL(15,2) NULL,
  iuran_bpjskes DECIMAL(15,2) NULL,
  iuran_bpjskesrs DECIMAL(15,2) NULL
);

CREATE TABLE payroll_pns (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nip VARCHAR(50) NULL,
  nama_karyawan VARCHAR(255) NULL,
  jabatan VARCHAR(255) NULL,
  tgl_perhitungan DATE NULL,
  tahun VARCHAR(4) NULL,
  bulan VARCHAR(20) NULL,
  golongan VARCHAR(30) NULL,
  grade VARCHAR(30) NULL,
  gaji_pokok DECIMAL(15,2) NULL,
  tunjangan_istri_suami DECIMAL(15,2) NULL,
  tunjangan_anak DECIMAL(15,2) NULL,
  tunjangan_umum DECIMAL(15,2) NULL,
  tunjangan_fungsional DECIMAL(15,2) NULL,
  tunjangan_kompetensi DECIMAL(15,2) NULL,
  pembulatan DECIMAL(15,2) NULL,
  tunjangan_beras DECIMAL(15,2) NULL,
  tunj_pajak_penghasilan DECIMAL(15,2) NULL,
  uang_makan DECIMAL(15,2) NULL,
  remunerasi DECIMAL(15,2) NULL,
  pajak_remunerasi DECIMAL(15,2) NULL,
  sewa_lahan DECIMAL(15,2) NULL,
  p_umakan DECIMAL(15,2) NULL,
  bpjs DECIMAL(15,2) NULL,
  bpjs_kel DECIMAL(15,2) NULL,
  srd DECIMAL(15,2) NULL,
  p_peng DECIMAL(15,2) NULL,
  iuran DECIMAL(15,2) NULL,
  insentif DECIMAL(15,2) NULL,
  gapok_p3k DECIMAL(15,2) NULL,
  tunjangan_bpjs_kesehatan DECIMAL(15,2) NULL,
  tunjangan_bpjs_tk DECIMAL(15,2) NULL,
  pembayaran_bpjs_kesehatan DECIMAL(15,2) NULL,
  pembayaran_bpjs_tk DECIMAL(15,2) NULL,
  pajak DECIMAL(15,2) NULL,
  pajak_insertif DECIMAL(15,2) NULL,
  dplk_bri DECIMAL(15,2) NULL,
  sewa_lahan_asset DECIMAL(15,2) NULL
);


USE db_absen_qr;

CREATE TABLE users (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NULL,
  username VARCHAR(100) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  pin VARCHAR(255) NULL,
  fullname VARCHAR(255) NULL,
  role ENUM('admin','user','approver_simrs') NULL,
  token TEXT NULL,
  mfa_secret VARCHAR(64) NULL,
  mfa_enabled TINYINT NOT NULL DEFAULT 0,
  created_at DATETIME NULL
);

CREATE TABLE tipe_pegawai (
  tipe_pegawai_id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ket_tipe_pegawai VARCHAR(100) NOT NULL
);

CREATE TABLE attendance (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NOT NULL,
  event_id VARCHAR(100) NULL,
  scanned_at DATETIME NOT NULL,
  meta TEXT NULL,
  status VARCHAR(20) NOT NULL,
  type VARCHAR(20) NULL,
  reason VARCHAR(500) NULL,
  KEY (karyawan_id, scanned_at)
);

CREATE TABLE attendance_locations (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  lat DECIMAL(11,8) NOT NULL,
  lng DECIMAL(11,8) NOT NULL,
  radius INT NOT NULL,
  is_active TINYINT NULL DEFAULT 1,
  st_aktif_simrs TINYINT NULL
);

CREATE TABLE user_devices (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NULL,
  user_id INT NULL,
  device_id VARCHAR(255) NOT NULL,
  user_agent TEXT NULL,
  ip VARCHAR(45) NULL,
  last_seen DATETIME NULL,
  created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE q_nonces (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nonce VARCHAR(64) NOT NULL UNIQUE,
  created_at DATETIME NULL,
  expired_at DATETIME NOT NULL,
  used_at DATETIME NULL
);

CREATE TABLE fake_gps_logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NOT NULL,
  device_id VARCHAR(255) NULL,
  lat DECIMAL(11,8) NULL,
  lng DECIMAL(11,8) NULL,
  accuracy DECIMAL(12,2) NULL,
  provider VARCHAR(30) NULL,
  created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  score INT NULL,
  reasons VARCHAR(255) NULL,
  ip_address VARCHAR(45) NULL,
  user_agent TEXT NULL
);

CREATE TABLE fake_gps_blacklist (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NOT NULL,
  device_id VARCHAR(255) NULL,
  lat DECIMAL(11,8) NULL,
  lng DECIMAL(11,8) NULL,
  accuracy DECIMAL(12,2) NULL,
  provider VARCHAR(30) NULL,
  created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  total_score INT NULL,
  reason VARCHAR(255) NULL,
  is_active TINYINT NOT NULL DEFAULT 1,
  updated_at DATETIME NULL,
  expired_at DATETIME NULL
);

CREATE TABLE tracking_logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NOT NULL,
  lat DECIMAL(11,8) NULL,
  lng DECIMAL(11,8) NULL,
  accuracy DECIMAL(12,2) NULL,
  created_at DATETIME NULL
);

CREATE TABLE cuti (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NOT NULL,
  tipe_cuti VARCHAR(100) NOT NULL,
  tgl_mulai DATE NOT NULL,
  tgl_selesai DATE NOT NULL,
  alasan TEXT NULL,
  status VARCHAR(20) NOT NULL DEFAULT 'Menunggu',
  alasan_ditolak TEXT NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL
);

CREATE TABLE jadwal_kerja (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NOT NULL,
  divisi_id INT NULL,
  tanggal DATE NOT NULL,
  shift VARCHAR(10) NULL,
  jam_masuk VARCHAR(8) NULL,
  jam_pulang VARCHAR(8) NULL,
  created_by INT NULL,
  created_at DATETIME NULL,
  updated_at DATETIME NULL
);

CREATE TABLE jadwal_override (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NOT NULL,
  tanggal DATE NOT NULL,
  jam_masuk VARCHAR(8) NULL,
  jam_pulang VARCHAR(8) NULL,
  is_libur TINYINT NOT NULL DEFAULT 0,
  keterangan VARCHAR(255) NULL,
  created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE TABLE q_nonces_simrs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  nonce VARCHAR(64) NOT NULL UNIQUE,
  created_at DATETIME NULL DEFAULT CURRENT_TIMESTAMP,
  expired_at DATETIME NOT NULL,
  used_at DATETIME NULL
);

CREATE TABLE simrs_access_logs (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  login_ref CHAR(64) NOT NULL UNIQUE,
  nonce_id INT NULL,
  karyawan_id INT NOT NULL,
  pegawai_id_simrs INT NOT NULL,
  simrs_user_id INT NULL,
  nama_user VARCHAR(150) NULL,
  nama_dokter VARCHAR(255) NULL,
  modul_id INT NULL,
  nama_modul VARCHAR(255) NULL,
  unit_id INT NULL,
  nama_unit VARCHAR(255) NULL,
  ruang_id INT NULL,
  nama_ruang VARCHAR(255) NULL,
  st_akses_simrs TINYINT NULL,
  location_id INT NULL,
  nama_lokasi VARCHAR(150) NULL,
  radius_m INT NULL,
  scan_lat DECIMAL(11,8) NULL,
  scan_lng DECIMAL(11,8) NULL,
  accuracy_m DECIMAL(12,2) NULL,
  distance_m DECIMAL(14,2) NULL,
  device_id VARCHAR(255) NULL,
  ip_address VARCHAR(45) NULL,
  login_at DATETIME NOT NULL
);

CREATE TABLE simrs_login_requests (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  login_ref CHAR(64) NOT NULL UNIQUE,
  flow_mode VARCHAR(20) NOT NULL,
  browser_token_hash CHAR(64) NULL,
  status VARCHAR(30) NOT NULL,
  created_at DATETIME NULL,
  expires_at DATETIME NULL,
  nonce_id INT NULL,
  karyawan_id INT NULL,
  pegawai_id_simrs INT NULL,
  simrs_user_id INT NULL,
  nama_user VARCHAR(150) NULL,
  nama_dokter VARCHAR(255) NULL,
  modul_id INT NULL,
  nama_modul VARCHAR(255) NULL,
  unit_id INT NULL,
  nama_unit VARCHAR(255) NULL,
  ruang_id INT NULL,
  nama_ruang VARCHAR(255) NULL,
  st_akses_simrs TINYINT NULL,
  location_id INT NULL,
  nama_lokasi VARCHAR(150) NULL,
  radius_m INT NULL,
  scan_lat DECIMAL(11,8) NULL,
  scan_lng DECIMAL(11,8) NULL,
  accuracy_m DECIMAL(12,2) NULL,
  distance_m DECIMAL(14,2) NULL,
  device_id VARCHAR(255) NULL,
  claim_expires_at DATETIME NULL,
  desktop_ip VARCHAR(45) NULL,
  desktop_user_agent TEXT NULL,
  phone_ip VARCHAR(45) NULL,
  expected_session_id INT NULL,
  takeover_confirmed TINYINT NOT NULL DEFAULT 0,
  approved_at DATETIME NULL,
  simrs_login_id INT NULL,
  error_code VARCHAR(50) NULL
);

CREATE TABLE simrs_active_sessions (
  id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  login_ref CHAR(64) NOT NULL,
  karyawan_id INT NOT NULL,
  pegawai_id_simrs INT NOT NULL,
  simrs_user_id INT NULL,
  nama_user VARCHAR(150) NULL,
  nama_dokter VARCHAR(255) NULL,
  modul_id INT NULL,
  nama_modul VARCHAR(255) NULL,
  unit_id INT NULL,
  nama_unit VARCHAR(255) NULL,
  ruang_id INT NULL,
  nama_ruang VARCHAR(255) NULL,
  st_akses_simrs TINYINT NULL,
  login_method VARCHAR(20) NOT NULL DEFAULT 'qr',
  status VARCHAR(20) NOT NULL DEFAULT 'active',
  active_slot TINYINT NULL,
  client_ip VARCHAR(45) NULL,
  client_user_agent TEXT NULL,
  logged_in_at DATETIME NOT NULL,
  last_seen_at DATETIME NULL,
  expires_at DATETIME NULL,
  logout_at DATETIME NULL,
  logout_reason VARCHAR(50) NULL,
  UNIQUE KEY (pegawai_id_simrs, active_slot)
);


-- Only the SIMRS tables and columns this application reads.
USE db_simrs;

CREATE TABLE m_pegawai (
  PEGAWAI_ID INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  NIK VARCHAR(16) NULL,
  NIP VARCHAR(50) NULL,
  NAMA_PEGAWAI VARCHAR(255) NOT NULL,
  AKTIF TINYINT NOT NULL DEFAULT 1,
  TIPE_PEGAWAI_ID INT NULL,
  SIP VARCHAR(100) NULL
);

CREATE TABLE m_app_modul (
  MODUL_ID INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  NAMA_MODUL VARCHAR(255) NOT NULL
);

CREATE TABLE m_unit (
  UNIT_ID INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  NAMA_UNIT VARCHAR(255) NOT NULL
);

CREATE TABLE m_ruang (
  RUANG_ID INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  NAMA_RUANG VARCHAR(255) NOT NULL
);

CREATE TABLE m_app_user (
  USER_ID INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  NAMA_USER VARCHAR(150) NOT NULL,
  PEGAWAI_ID INT NOT NULL,
  MODUL_ID INT NOT NULL,
  UNIT_ID INT NULL,
  RUANG_ID INT NULL
);
