USE db_absen_qr;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS created_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS pin_reset_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  karyawan_id INT NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  KEY idx_pin_reset_user_time (karyawan_id, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

USE db_karyawan_qr;

ALTER TABLE karyawan
  ADD COLUMN IF NOT EXISTS slip_verified TINYINT(1) NOT NULL DEFAULT 1 AFTER status_pegawai,
  ADD COLUMN IF NOT EXISTS slip_verified_at DATETIME NULL AFTER slip_verified,
  ADD COLUMN IF NOT EXISTS slip_verified_by INT NULL AFTER slip_verified_at;

ALTER TABLE karyawan
  ALTER COLUMN slip_verified SET DEFAULT 0;

