-- ============================================================================
-- SEED AWAL: ALFA WOLF SQUAD UNIFIED (Idempotent — Aman dijalankan ulang)
-- Tidak menimpa data transaksi produksi (qiscus_leads, sales_active, attendance)
-- Password awal seluruh akun hasil seed ditandai must_change_password = 1
-- ============================================================================

SET NAMES utf8mb4;
SET time_zone = '+07:00';

-- 1. Roster Resmi ALFA WOLF SQUAD (1 Admin Team Leader + 12 Staff Telesales)
--    Semua akun awal memakai hash BCrypt aman dengan flag must_change_password = 1.
INSERT IGNORE INTO `users`
  (`username`, `password_hash`, `full_name`, `initials`, `role`, `agent_key`, `leader_scope`, `is_active`, `must_change_password`)
VALUES
  ('yovi',   '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Yovi Arian',           'YA', 'admin', NULL,                   'Semua Leader', 1, 1),
  ('askih',  '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Askih Milli Priyanto', 'AM', 'staff', 'ASKIH MILLI PRIYANTO', 'Yovi Arian',   1, 1),
  ('dwi',    '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Dwi Afriyani',         'DA', 'staff', 'DWI AFRIYANI',         'Yovi Arian',   1, 1),
  ('sisca',  '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Sisca Permata Sucy',   'SP', 'staff', 'SISCA PERMATA SUCY',   'Yovi Arian',   1, 1),
  ('sandra', '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Sandra Monica',        'SM', 'staff', 'SANDRA MONICA',        'Yovi Arian',   1, 1),
  ('diana',  '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Diana Yasmin',         'DY', 'staff', 'DIANA YASMIN',         'Yovi Arian',   1, 1),
  ('andri',  '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Andri Darmawan',       'AD', 'staff', 'ANDRI DARMAWAN',       'Jarot Arie Sasmita', 1, 1),
  ('yayang', '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Yayang Ardi Purnama',  'YP', 'staff', 'YAYANG ARDI PURNAMA',  'Yovi Arian',   1, 1),
  ('anisa',  '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Anisa Rahmawati',      'AR', 'staff', 'ANISA RAHMAWATI',      'Jarot Arie Sasmita', 1, 1),
  ('ali',    '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Ali Yusup Ramadhan',   'AY', 'staff', 'ALI YUSUP RAMADHAN',   'Yovi Arian',   1, 1),
  ('naffa',  '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Naffa Destiana Putri', 'ND', 'staff', 'NAFA DESTIANA PUTRI',  'Yovi Arian',   1, 1),
  ('tri',    '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Tri Danar Sugiarto',   'TD', 'staff', 'TRI DANAR SUGIARTO',   'Yovi Arian',   1, 1),
  ('astuti', '$2y$10$Vp/OW72zqI/rLhTCDqpRk.MxG58mLHnd.fqkDd6hvoO7fQN8kVjt.', 'Astuti Pratiwisari',   'AP', 'staff', 'ASTUTI PRATIWISARI',   'Yovi Arian',   1, 1);

-- 2. Konfigurasi Komisi Awal (Desember 2026 — Official FP Tier + Editable)
INSERT IGNORE INTO `commission_configs`
  (`period_month`, `ppn_percent`, `target_reguler`, `target_tahunan`, `tier_1_rate`, `tier_2_rate`, `tier_mode`, `is_locked`)
VALUES
  ('2026-12', 11.00, 50, 5, 35.00, 20.00, 'official_fp', 0);

-- 3. Target Bulanan per Agent Desember 2026 (Sinkron TARGET DESEMBER 2026)
INSERT IGNORE INTO `agent_monthly_targets`
  (`period_month`, `agent_id`, `level_name`, `target_reguler`, `target_yearly`, `target_all`, `daily_paid_norm`)
SELECT '2026-12', u.id,
  CASE WHEN u.username IN ('ali','naffa','tri','astuti') THEN 'ASSOCIATE' ELSE 'SENIOR' END,
  CASE WHEN u.username IN ('ali','naffa','tri','astuti') THEN 46 ELSE 50 END,
  CASE WHEN u.username IN ('ali','naffa','tri','astuti') THEN 4 ELSE 5 END,
  CASE WHEN u.username IN ('ali','naffa','tri','astuti') THEN 50 ELSE 55 END,
  CASE WHEN u.username IN ('ali','naffa','tri','astuti') THEN 2 ELSE 3 END
FROM `users` u
WHERE u.role = 'staff';

-- 4. Katalog Paket OxyLite Resmi (Menu 6: Info Paket)
INSERT IGNORE INTO `packages`
  (`name`, `speed`, `price`, `category`, `promo`, `is_active`)
VALUES
  ('OxyLite 50 Mbps',  'Up to 50 Mbps',  110000.00, 'OxyLite Home', 'Gratis Biaya Instalasi & Router Wi-Fi Dual Band | Kontak Marketing: Yovi Oxygen (08179088885)', 1),
  ('OxyLite 75 Mbps',  'Up to 75 Mbps',  138750.00, 'OxyLite Home', 'Best Seller Keluarga & WFH — Unlimited FUP | Kontak Marketing: Yovi Oxygen (08179088885)', 1),
  ('OxyLite 100 Mbps', 'Up to 100 Mbps', 166500.00, 'OxyLite Home', 'Prioritas Bandwidth Streaming & Gaming 4K | Kontak Marketing: Yovi Oxygen (08179088885)', 1);

-- 5. 7 Kota Target & S&K Area (Menu 7: S&K Area)
INSERT IGNORE INTO `area_terms`
  (`city`, `coords`, `status`, `docs`, `eta`, `promo`)
VALUES
  ('Ciamis',     '-7.325700, 108.353400', 'Open Coverage', 'KTP + Shareloc + Foto Rumah',         'H+1 s/d H+2 Instalasi', 'Gratis Pasang + Harga OxyLite'),
  ('Banyuwangi', '-8.219200, 114.369100', 'Open Coverage', 'KTP + Shareloc + Foto Rumah',         'H+1 s/d H+3 Instalasi', 'Gratis Pasang + Promo Bayar 1 Bulan'),
  ('Demak',      '-6.894900, 110.638600', 'Open Coverage', 'KTP + Shareloc + Cek Titik FAT',      'H+1 s/d H+2 Instalasi', 'Gratis Instalasi Area Tercover'),
  ('Indramayu',  '-6.327500, 108.324900', 'Open Coverage', 'KTP + Shareloc + Foto Depan Rumah',   'H+1 s/d H+3 Instalasi', 'Diskon Paket Tahunan / 3 Monthly'),
  ('Jombang',    '-7.545900, 112.233000', 'Open Coverage', 'KTP + Shareloc + Nomor WA Aktif',     'H+1 s/d H+2 Instalasi', 'Gratis Instalasi + Router Dipinjamkan'),
  ('Pekalongan', '-6.889800, 109.674600', 'Open Coverage', 'KTP + Shareloc + Foto Rumah',         'H+1 s/d H+2 Instalasi', 'Gratis Biaya Tarik Kabel Standar'),
  ('Nganjuk',    '-7.605100, 111.903500', 'Open Coverage', 'KTP + Shareloc + Validasi FAT Terdekat', 'H+1 s/d H+3 Instalasi', 'Prioritas Pasang Area OxyLite');
