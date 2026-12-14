-- Least-privilege MySQL/MariaDB grants for ARSITA application accounts.
-- Replace app host/password placeholders and execute as DBA on the database server.

CREATE USER IF NOT EXISTS 'arsita_app'@'%' IDENTIFIED BY 'CHANGE_ME_STRONG_DB_PASSWORD';

-- 1. Attendance & operational schema (read/write required)
GRANT SELECT, INSERT, UPDATE, DELETE ON `db_absen_qr`.* TO 'arsita_app'@'%';

-- 2. HR / employee master & payroll schema (read/write required for Master_Karyawan, payroll imports, profile & SIMRS verification updates)
GRANT SELECT, INSERT, UPDATE, DELETE ON `db_karyawan_qr`.* TO 'arsita_app'@'%';

-- 3. External SIMRS schema (strictly read-only; verified zero writes in ARSITA codebase)
REVOKE ALL PRIVILEGES ON `db_simrs`.* FROM 'arsita_app'@'%';
GRANT SELECT ON `db_simrs`.* TO 'arsita_app'@'%';

FLUSH PRIVILEGES;
