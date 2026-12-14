-- Least-privilege MySQL/MariaDB grants for ARSITA application accounts.
-- Replace app host/password placeholders and execute as DBA on the database server.

CREATE USER IF NOT EXISTS 'arsita_app'@'%' IDENTIFIED BY 'CHANGE_ME_STRONG_DB_PASSWORD';

-- 1. Attendance & operational schema (read/write required)
GRANT SELECT, INSERT, UPDATE, DELETE ON `db_absen_qr`.* TO 'arsita_app'@'%';

-- 2. HR / employee master & payroll schema (read/write required for Master_Karyawan, payroll imports, profile & SIMRS verification updates)
GRANT SELECT, INSERT, UPDATE, DELETE ON `db_karyawan_qr`.* TO 'arsita_app'@'%';

-- 3. External SIMRS schema:
-- Audited writes on the `simrs` connection across application/:
--   * Profile_simrs_model::save_doctor_sip(): UPDATE m_pegawai SET SIP = ? WHERE PEGAWAI_ID = ? ...
-- All other `simrs` queries (Profile_simrs_model::source, Simrs_account_verification_model,
-- Simrs_doctor_login_model) are SELECT / SHOW COLUMNS reads only.
GRANT SELECT ON `db_simrs`.* TO 'arsita_app'@'%';
GRANT UPDATE (`SIP`) ON `db_simrs`.`m_pegawai` TO 'arsita_app'@'%';

FLUSH PRIVILEGES;
