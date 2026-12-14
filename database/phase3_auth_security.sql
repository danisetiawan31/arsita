-- Run against db_absen_qr:
CREATE TABLE IF NOT EXISTS pin_login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  device_id VARCHAR(100) NOT NULL,
  attempted_at DATETIME NOT NULL,
  KEY idx_pin_attempts_ip_time (ip_address, attempted_at),
  KEY idx_pin_attempts_dev_time (device_id, attempted_at),
  KEY idx_pin_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admin_login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  ip_address VARCHAR(45) NOT NULL,
  identifier VARCHAR(100) NOT NULL,
  step_type VARCHAR(20) NOT NULL DEFAULT 'password',
  attempted_at DATETIME NOT NULL,
  KEY idx_admin_attempts_ip_time (ip_address, step_type, attempted_at),
  KEY idx_admin_attempts_id_time (identifier, step_type, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS last_otp_step BIGINT NULL AFTER mfa_enabled,
  ADD COLUMN IF NOT EXISTS mfa_enroll_token_hash CHAR(64) NULL AFTER last_otp_step,
  ADD COLUMN IF NOT EXISTS mfa_enroll_expires_at DATETIME NULL AFTER mfa_enroll_token_hash;

-- Run against db_karyawan_qr:
-- ALTER TABLE karyawan
--   ADD COLUMN IF NOT EXISTS pin_hmac CHAR(64) NULL AFTER pin_sha256,
--   ADD KEY idx_karyawan_pin_hmac (pin_hmac);
