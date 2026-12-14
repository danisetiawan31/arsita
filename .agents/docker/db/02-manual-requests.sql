-- Run this file manually against db_absen_qr before enabling manual SIMRS requests.
-- This table stores manual decisions separately from QR nonces and QR scan logs.
USE db_absen_qr;

CREATE TABLE IF NOT EXISTS simrs_access_manual_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    login_ref CHAR(64) NOT NULL,
    karyawan_id INT NOT NULL,
    pegawai_id_simrs INT NOT NULL,
    simrs_user_id INT NOT NULL,
    modul_id INT NOT NULL,
    nama_user VARCHAR(150) NOT NULL,
    nama_dokter VARCHAR(255) NOT NULL,
    nama_modul VARCHAR(255) NULL,
    unit_id INT NULL,
    ruang_id INT NULL,
    nama_unit VARCHAR(255) NULL,
    nama_ruang VARCHAR(255) NULL,
    st_akses_simrs TINYINT NULL,
    reason VARCHAR(500) NOT NULL,
    status VARCHAR(16) NOT NULL DEFAULT 'pending',
    requested_at DATETIME NOT NULL,
    request_expires_at DATETIME NOT NULL,
    source_ip VARCHAR(45) NULL,
    decided_by_user_id INT NULL,
    decided_by_name VARCHAR(255) NULL,
    decided_at DATETIME NULL,
    decision_note VARCHAR(500) NULL,
    access_expires_at DATETIME NULL,
    consumed_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_simrs_manual_login_ref (login_ref),
    KEY idx_simrs_manual_pending (status, request_expires_at),
    KEY idx_simrs_manual_history (karyawan_id, consumed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Allowed status values are pending, approved, rejected, cancelled, consumed.
-- ST_AKSES_SIMRS snapshots are 1 or NULL. Decisions and state transitions are
-- validated by the applications; this SQL does not approve or alter any requests.
