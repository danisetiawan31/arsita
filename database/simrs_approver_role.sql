-- ARSITA, server 192.168.1.8, database db_absen_qr.
-- Extend the existing role options; existing accounts keep their current role.
ALTER TABLE `db_absen_qr`.`users`
    MODIFY COLUMN `role` ENUM('admin', 'user', 'approver_simrs')
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL;

-- Assign the role through User Management: Penyetuju Akses SIMRS.
-- Do not bulk-update existing accounts.
