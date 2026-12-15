-- Approves the employees who exist at switch time for salary slips.
-- Recorded after it runs, so it never approves later NIP or status changes.
UPDATE karyawan
   SET slip_verified = 1, slip_verified_at = NOW()
 WHERE slip_verified = 0;
