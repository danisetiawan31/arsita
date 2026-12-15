-- A screen key belongs to one attendance location. Keys made before this have none and no longer work.
ALTER TABLE liveqr_kiosks
  ADD COLUMN IF NOT EXISTS location_id INT UNSIGNED NULL AFTER name,
  ADD INDEX IF NOT EXISTS idx_liveqr_kiosk_location (location_id);
