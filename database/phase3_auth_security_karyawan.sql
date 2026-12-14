-- Run against db_karyawan_qr:
-- Prerequisite: verify karyawan.pin_sha256 accepts NULL before running (`SHOW COLUMNS FROM karyawan LIKE 'pin_sha256'`),
-- because PIN login upgrades write pin_hmac and set pin_sha256 = NULL. Note that after a code rollback, old code
-- without pin_hmac support cannot authenticate upgraded users via pin_sha256.
ALTER TABLE karyawan
  ADD COLUMN IF NOT EXISTS pin_hmac CHAR(64) NULL AFTER pin_sha256,
  ADD INDEX IF NOT EXISTS idx_karyawan_pin_hmac (pin_hmac);
