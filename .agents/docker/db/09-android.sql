-- Same as application/migrations/auto/before_switch/default/008 and 009.
USE db_absen_qr;

CREATE TABLE IF NOT EXISTS android_sessions (
  token_hash BINARY(32) PRIMARY KEY,
  karyawan_id INT NOT NULL,
  device_id VARCHAR(128) NOT NULL,
  login_at DATETIME NOT NULL,
  expires_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  INDEX (karyawan_id), INDEX (expires_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS android_pin_attempts (
  bucket BINARY(32) PRIMARY KEY,
  started_at DATETIME NOT NULL,
  attempts INT NOT NULL,
  INDEX (started_at)
) ENGINE=InnoDB;

ALTER TABLE user_devices ADD UNIQUE KEY IF NOT EXISTS karyawan_id (karyawan_id);
