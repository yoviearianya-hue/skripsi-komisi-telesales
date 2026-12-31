-- ============================================================================
-- MIGRATION 002: Tambah Kolom Status Input TMS pada qiscus_leads
-- Kompatibel dengan MariaDB 10.x (cPanel) & MySQL 8.x (Idempotent, TANPA DROP)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. tms_status ('Belum Input' | 'Sudah Input')
SET @c1 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'qiscus_leads' AND COLUMN_NAME = 'tms_status');
SET @s1 := IF(@c1 = 0, "ALTER TABLE `qiscus_leads` ADD COLUMN `tms_status` VARCHAR(24) NOT NULL DEFAULT 'Belum Input' AFTER `notes`", 'SELECT 1');
PREPARE st1 FROM @s1; EXECUTE st1; DEALLOCATE PREPARE st1;

-- 2. tms_updated_at
SET @c2 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'qiscus_leads' AND COLUMN_NAME = 'tms_updated_at');
SET @s2 := IF(@c2 = 0, 'ALTER TABLE `qiscus_leads` ADD COLUMN `tms_updated_at` DATETIME NULL AFTER `tms_status`', 'SELECT 1');
PREPARE st2 FROM @s2; EXECUTE st2; DEALLOCATE PREPARE st2;

-- 3. tms_updated_by
SET @c3 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'qiscus_leads' AND COLUMN_NAME = 'tms_updated_by');
SET @s3 := IF(@c3 = 0, 'ALTER TABLE `qiscus_leads` ADD COLUMN `tms_updated_by` INT(11) NULL AFTER `tms_updated_at`', 'SELECT 1');
PREPARE st3 FROM @s3; EXECUTE st3; DEALLOCATE PREPARE st3;

-- 4. Index idx_qiscus_tms_status
SET @i1 := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'qiscus_leads' AND INDEX_NAME = 'idx_qiscus_tms_status');
SET @si1 := IF(@i1 = 0, 'ALTER TABLE `qiscus_leads` ADD KEY `idx_qiscus_tms_status` (`tms_status`)', 'SELECT 1');
PREPARE sti1 FROM @si1; EXECUTE sti1; DEALLOCATE PREPARE sti1;
