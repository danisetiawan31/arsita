-- Same as application/migrations/auto/before_switch/default/006_qr_claim_schema.sql and
-- 007_qr_shared_window.sql. Without these the QR screen and the scan answer 503.
USE db_absen_qr;

ALTER TABLE q_nonces
  ADD COLUMN IF NOT EXISTS location_id INT NULL,
  ADD COLUMN IF NOT EXISTS used_by_karyawan_id INT NULL,
  ADD COLUMN IF NOT EXISTS used_device_id VARCHAR(128) NULL,
  ADD COLUMN IF NOT EXISTS request_hash BINARY(32) NULL;

CREATE TABLE IF NOT EXISTS kiosk_active_qr (
  kiosk_id VARCHAR(64) PRIMARY KEY,
  nonce_id INT NOT NULL UNIQUE
) ENGINE=InnoDB;

ALTER TABLE attendance
  ADD COLUMN IF NOT EXISTS nonce_id INT NULL,
  ADD UNIQUE INDEX IF NOT EXISTS uq_attendance_nonce (nonce_id);

ALTER TABLE q_nonces
  ADD COLUMN IF NOT EXISTS parent_nonce_id BIGINT UNSIGNED NULL,
  ADD UNIQUE INDEX IF NOT EXISTS uq_claim_per_employee (parent_nonce_id, used_by_karyawan_id);
