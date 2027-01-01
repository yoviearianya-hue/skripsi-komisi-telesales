-- Migrasi 004: Tabel Laporan Bulanan REKAP REMARKS 1 BULAN (Sumber GSheet gid=972519136)
-- Aman / Idempotent untuk MariaDB 10.x & MySQL 8.x (tidak menghapus tabel lama).

CREATE TABLE IF NOT EXISTS `rekap_remarks_monthly` (
  `id` INT(11) NOT NULL AUTO_INCREMENT,
  `period_month` VARCHAR(7) NOT NULL COMMENT 'Format YYYY-MM, mis. 2026-01 s.d. 2026-11',
  `month_label` VARCHAR(40) NOT NULL COMMENT 'Label asli di sheet, mis. BULAN JANUARI 2026',
  `agent_name_raw` VARCHAR(120) NOT NULL,
  `agent_key_norm` VARCHAR(120) NOT NULL,
  `user_id` INT(11) NULL COMMENT 'Tautan ke users.id bila cocok dengan roster aplikasi',
  `nbp` INT(11) NOT NULL DEFAULT 0,
  `cover` INT(11) NOT NULL DEFAULT 0,
  `uncoverage` INT(11) NOT NULL DEFAULT 0,
  `active` INT(11) NOT NULL DEFAULT 0,
  `thinking` INT(11) NOT NULL DEFAULT 0,
  `paid` INT(11) NOT NULL DEFAULT 0,
  `not_interest` INT(11) NOT NULL DEFAULT 0,
  `already_active` INT(11) NOT NULL DEFAULT 0,
  `complaint` INT(11) NOT NULL DEFAULT 0,
  `refund` INT(11) NOT NULL DEFAULT 0,
  `cancel_cnt` INT(11) NOT NULL DEFAULT 0,
  `kosong` INT(11) NOT NULL DEFAULT 0,
  `total` INT(11) NOT NULL DEFAULT 0,
  `pct_remarks` VARCHAR(20) NOT NULL DEFAULT '0,0%',
  `synced_at` DATETIME NOT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_rekap_month_agent` (`period_month`, `agent_key_norm`),
  KEY `idx_rekap_user_month` (`user_id`, `period_month`),
  KEY `idx_rekap_month` (`period_month`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
