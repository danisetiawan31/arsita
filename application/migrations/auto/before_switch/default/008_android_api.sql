-- Tables of the Android API (arsita-api), attendance database (db_absen_qr). The QR columns it also needs are in
-- 006_qr_claim_schema.sql and 007_qr_shared_window.sql; PIN throttling uses the tables of 002 and 003.
-- Where the API's own migration already made them, these statements change nothing.
CREATE TABLE IF NOT EXISTS android_sessions (
  token_hash BINARY(32) PRIMARY KEY,
  karyawan_id INT NOT NULL,
  device_id VARCHAR(128) NOT NULL,
  login_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  INDEX (karyawan_id), INDEX (expires_at)
) ENGINE=InnoDB;

-- Payslip PIN attempts. The web and the API count in the same rows, so the limit is shared.
CREATE TABLE IF NOT EXISTS android_pin_attempts (
  bucket BINARY(32) PRIMARY KEY,
  started_at DATETIME NOT NULL,
  attempts INT NOT NULL,
  INDEX (started_at)
) ENGINE=InnoDB;
