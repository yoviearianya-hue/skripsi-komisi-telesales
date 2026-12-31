-- ============================================================================
-- MIGRATION 001: ALFA WOLF SQUAD + laporantelesalesoxygen.my.id UNIFIED SCHEMA
-- Kompatibel penuh dengan MariaDB 10.x (cPanel) & MySQL 8.x
-- Idempotent (CREATE TABLE IF NOT EXISTS, TANPA DROP TABLE tabel existing)
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Tabel Users Terpadu (Admin / Team Leader + 12 Staff Telesales)
CREATE TABLE IF NOT EXISTS `users` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(60) NOT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `full_name` VARCHAR(120) NOT NULL,
  `initials` VARCHAR(10) NOT NULL,
  `role` ENUM('admin','staff') NOT NULL DEFAULT 'staff',
  `agent_key` VARCHAR(120) NULL,
  `leader_scope` VARCHAR(120) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `must_change_password` TINYINT(1) NOT NULL DEFAULT 1,
  `is_archived` TINYINT(1) NOT NULL DEFAULT 0,
  `archived_at` DATETIME NULL,
  `archived_by` INT(11) NULL,
  `resign_reason` VARCHAR(255) NULL,
  `gsheet_url` VARCHAR(500) NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_users_username` (`username`),
  KEY `idx_users_role_active` (`role`, `is_active`),
  KEY `idx_users_agent_key` (`agent_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Tabel Absensi Tim (Auto-record saat login pertama hari berjalan WIB)
CREATE TABLE IF NOT EXISTS `attendance` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NOT NULL,
  `work_date` DATE NOT NULL,
  `login_time` TIME NULL,
  `schedule_label` VARCHAR(40) NOT NULL DEFAULT '08:30-17:30 WIB',
  `status` ENUM('Hadir','Terlambat','Izin','Sakit','Alpha') NOT NULL DEFAULT 'Hadir',
  `notes` VARCHAR(255) NULL,
  `updated_by` INT(11) NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_attendance_user_date` (`user_id`, `work_date`),
  KEY `idx_attendance_work_date` (`work_date`),
  CONSTRAINT `fk_attendance_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Tabel Lead Qiscus (Wajib alamat_lengkap + coords; TANPA kolom paket / area_kecamatan)
CREATE TABLE IF NOT EXISTS `qiscus_leads` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `lead_code` VARCHAR(40) NOT NULL,
  `created_at_wib` DATETIME NOT NULL,
  `lead_date` DATE NOT NULL,
  `agent_id` INT(11) NOT NULL,
  `source` VARCHAR(40) NOT NULL DEFAULT 'Qiscus',
  `customer_name` VARCHAR(120) NOT NULL,
  `phone_normalized` VARCHAR(30) NOT NULL,
  `alamat_lengkap` TEXT NOT NULL,
  `coords` VARCHAR(64) NULL,
  `remarks` VARCHAR(40) NOT NULL,
  `sub_reason` VARCHAR(120) NOT NULL,
  `fu_datetime` DATETIME NULL,
  `notes` TEXT NULL,
  `tms_status` VARCHAR(24) NOT NULL DEFAULT 'Belum Input',
  `tms_updated_at` DATETIME NULL,
  `tms_updated_by` INT(11) NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_qiscus_lead_code` (`lead_code`),
  KEY `idx_qiscus_date_agent` (`lead_date`, `agent_id`),
  KEY `idx_qiscus_phone` (`phone_normalized`),
  KEY `idx_qiscus_remarks_sub` (`remarks`, `sub_reason`),
  KEY `idx_qiscus_tms_status` (`tms_status`),
  CONSTRAINT `fk_qiscus_agent` FOREIGN KEY (`agent_id`) REFERENCES `users` (`id`) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. Tabel Batch Upload SA (Metadata update terakhir & histori rollback)
CREATE TABLE IF NOT EXISTS `upload_batches` (
  `batch_id` VARCHAR(64) NOT NULL,
  `uploaded_by` INT(11) NOT NULL,
  `file_name` VARCHAR(255) NOT NULL,
  `rows_added` INT(11) NOT NULL DEFAULT 0,
  `rows_updated` INT(11) NOT NULL DEFAULT 0,
  `rows_error` INT(11) NOT NULL DEFAULT 0,
  `uploaded_at` DATETIME NOT NULL,
  PRIMARY KEY (`batch_id`),
  KEY `idx_upload_batches_time` (`uploaded_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Tabel Sales Active (Upsert berbasis order_id agar bebas duplikasi H-3 s/d H-0)
CREATE TABLE IF NOT EXISTS `sales_active` (
  `order_id` VARCHAR(80) NOT NULL,
  `agent_id` INT(11) NULL,
  `salesname_raw` VARCHAR(120) NULL,
  `leader_name` VARCHAR(120) NULL,
  `phone_normalized` VARCHAR(30) NOT NULL DEFAULT '',
  `package_name` VARCHAR(120) NOT NULL DEFAULT '',
  `package_type` VARCHAR(40) NOT NULL DEFAULT 'Monthly',
  `gross_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `net_amount` DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  `create_date` DATE NULL,
  `paid_date` DATE NULL,
  `active_date` DATE NULL,
  `status` VARCHAR(60) NOT NULL DEFAULT '',
  `batch_id` VARCHAR(64) NOT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`order_id`),
  KEY `idx_sa_active_date` (`active_date`),
  KEY `idx_sa_paid_date` (`paid_date`),
  KEY `idx_sa_create_date` (`create_date`),
  KEY `idx_sa_phone` (`phone_normalized`),
  KEY `idx_sa_batch` (`batch_id`),
  KEY `idx_sa_agent_id` (`agent_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. Tabel Konfigurasi Komisi & Kunci Periode (Tutup Buku)
CREATE TABLE IF NOT EXISTS `commission_configs` (
  `period_month` CHAR(7) NOT NULL,
  `ppn_percent` DECIMAL(5,2) NOT NULL DEFAULT 11.00,
  `target_reguler` INT(11) NOT NULL DEFAULT 50,
  `target_tahunan` INT(11) NOT NULL DEFAULT 5,
  `tier_1_rate` DECIMAL(5,2) NOT NULL DEFAULT 35.00,
  `tier_2_rate` DECIMAL(5,2) NOT NULL DEFAULT 20.00,
  `tier_mode` VARCHAR(30) NOT NULL DEFAULT 'official_fp',
  `is_locked` TINYINT(1) NOT NULL DEFAULT 0,
  `updated_by` INT(11) NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`period_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. Tabel Target Spesifik Per Agent per Bulan (Menjaga akurasi level Senior/Associate)
CREATE TABLE IF NOT EXISTS `agent_monthly_targets` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `period_month` CHAR(7) NOT NULL,
  `agent_id` INT(11) NOT NULL,
  `level_name` VARCHAR(40) NOT NULL DEFAULT 'SENIOR',
  `target_reguler` INT(11) NOT NULL DEFAULT 50,
  `target_yearly` INT(11) NOT NULL DEFAULT 5,
  `target_all` INT(11) NOT NULL DEFAULT 55,
  `daily_paid_norm` INT(11) NOT NULL DEFAULT 3,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_amt_period_agent` (`period_month`, `agent_id`),
  CONSTRAINT `fk_amt_agent` FOREIGN KEY (`agent_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. Tabel Katalog Paket OxyLite
CREATE TABLE IF NOT EXISTS `packages` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `name` VARCHAR(120) NOT NULL,
  `speed` VARCHAR(60) NOT NULL,
  `price` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  `category` VARCHAR(60) NOT NULL,
  `promo` VARCHAR(255) NULL,
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_packages_name` (`name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. Tabel S&K Area Target
CREATE TABLE IF NOT EXISTS `area_terms` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `city` VARCHAR(100) NOT NULL,
  `coords` VARCHAR(80) NULL,
  `status` VARCHAR(80) NOT NULL,
  `docs` VARCHAR(255) NULL,
  `eta` VARCHAR(100) NULL,
  `promo` VARCHAR(255) NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_area_terms_city` (`city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. Tabel Audit Logs Terpadu
CREATE TABLE IF NOT EXISTS `audit_logs` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `user_id` INT(11) NULL,
  `action` VARCHAR(80) NOT NULL,
  `entity_type` VARCHAR(80) NOT NULL,
  `entity_id` VARCHAR(100) NULL,
  `payload_json` LONGTEXT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_audit_created` (`created_at`),
  KEY `idx_audit_action` (`action`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
