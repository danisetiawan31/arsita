-- Run against db_karyawan_qr:
-- First creation initializes existing employees with slip_verified = 1 (preserving salary slip downloads
-- across cutover), then sets the default to 0 for future new/self-edited rows. On re-runs, ADD COLUMN IF NOT EXISTS
-- leaves existing 0/1 row states untouched so unverified rows stay unverified.
ALTER TABLE karyawan
  ADD COLUMN IF NOT EXISTS slip_verified TINYINT(1) NOT NULL DEFAULT 1 AFTER status_pegawai,
  ADD COLUMN IF NOT EXISTS slip_verified_at DATETIME NULL AFTER slip_verified,
  ADD COLUMN IF NOT EXISTS slip_verified_by INT NULL AFTER slip_verified_at;

ALTER TABLE karyawan
  ALTER COLUMN slip_verified SET DEFAULT 0;
