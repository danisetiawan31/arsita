-- What the QR claim needs in the attendance database (db_absen_qr): who claimed a QR, the
-- QR the screen shows now, and the QR a record came from (one record per QR claim).
-- Every statement is safe to run again. The same columns and table come from the Android API's
-- own migration (0001_android.sql); whichever runs first, the other finds them in place.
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
