-- ============================================================================
-- MIGRATION 003: Tambah Kolom Soft-Archive Resign & Link Google Sheet pada users
-- Kompatibel dengan MariaDB 10.x (cPanel) & MySQL 8.x (Idempotent, TANPA DROP)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. is_archived (0 = tampil di daftar aktif/nonaktif, 1 = sudah resign / arsip; data historis tetap utuh)
SET @u1 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'is_archived');
SET @s1 := IF(@u1 = 0, 'ALTER TABLE `users` ADD COLUMN `is_archived` TINYINT(1) NOT NULL DEFAULT 0 AFTER `must_change_password`', 'SELECT 1');
PREPARE st1 FROM @s1; EXECUTE st1; DEALLOCATE PREPARE st1;

-- 2. archived_at
SET @u2 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'archived_at');
SET @s2 := IF(@u2 = 0, 'ALTER TABLE `users` ADD COLUMN `archived_at` DATETIME NULL AFTER `is_archived`', 'SELECT 1');
PREPARE st2 FROM @s2; EXECUTE st2; DEALLOCATE PREPARE st2;

-- 3. archived_by
SET @u3 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'archived_by');
SET @s3 := IF(@u3 = 0, 'ALTER TABLE `users` ADD COLUMN `archived_by` INT(11) NULL AFTER `archived_at`', 'SELECT 1');
PREPARE st3 FROM @s3; EXECUTE st3; DEALLOCATE PREPARE st3;

-- 4. resign_reason
SET @u4 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'resign_reason');
SET @s4 := IF(@u4 = 0, 'ALTER TABLE `users` ADD COLUMN `resign_reason` VARCHAR(255) NULL AFTER `archived_by`', 'SELECT 1');
PREPARE st4 FROM @s4; EXECUTE st4; DEALLOCATE PREPARE st4;

-- 5. gsheet_url (Link Google Sheet lead masing-masing staff)
SET @u5 := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'gsheet_url');
SET @s5 := IF(@u5 = 0, 'ALTER TABLE `users` ADD COLUMN `gsheet_url` VARCHAR(500) NULL AFTER `resign_reason`', 'SELECT 1');
PREPARE st5 FROM @s5; EXECUTE st5; DEALLOCATE PREPARE st5;
