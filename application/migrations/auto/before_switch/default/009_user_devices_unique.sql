-- One device row per employee (db_absen_qr). Before running this on a server, both checks must pass:
--
--   SELECT karyawan_id, COUNT(*) FROM user_devices
--    WHERE karyawan_id IS NOT NULL GROUP BY karyawan_id HAVING COUNT(*) > 1;
--     must return no rows. Choosing which duplicate to delete is a person's decision.
--   SHOW INDEX FROM user_devices;
--     a key named karyawan_id that is NOT unique would be kept as it is, because only the name is compared.
ALTER TABLE user_devices ADD UNIQUE KEY IF NOT EXISTS karyawan_id (karyawan_id);
