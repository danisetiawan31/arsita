-- A QR on the screen is shared for a short window (15 s, at most 10 s after the first scan).
-- Each employee's scan is a row of its own under the shown QR (parent_nonce_id), so scans never wait for each other.
-- One employee can claim one QR once. The columns used_by_karyawan_id and the rest of the QR claim come from the
-- Rust migration 0001_android.sql: this file is meant to run after it and stops with an error if they are missing.
ALTER TABLE q_nonces
  ADD COLUMN IF NOT EXISTS parent_nonce_id BIGINT UNSIGNED NULL,
  ADD UNIQUE INDEX IF NOT EXISTS uq_claim_per_employee (parent_nonce_id, used_by_karyawan_id);
