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
  ('OxyLite 50 Mbps',  'Up to 50 Mbps',  110000.00, 'OxyLite Home', 'Dibuka s/d akhir Des 2026 | Gratis Instalasi & Router Dual Band | Kontak: Yovi Oxygen (08179088885)', 1),
  ('OxyLite 75 Mbps',  'Up to 75 Mbps',  138750.00, 'OxyLite Home', 'Dibuka s/d akhir Des 2026 | Best Seller Keluarga & WFH — Unlimited FUP | Kontak: Yovi Oxygen (08179088885)', 1),
  ('OxyLite 100 Mbps', 'Up to 100 Mbps', 166500.00, 'OxyLite Home', 'Dibuka s/d akhir Des 2026 | Prioritas Streaming & Gaming 4K | Kontak: Yovi Oxygen (08179088885)', 1),
  ('Stream 75 Mbps',   'Up to 75 Mbps',  297000.00, 'Stream Home (Inc PPN)', 'Bulanan Rp 297rb | 3 Bln Rp 801.9rb | 6 Bln Rp 1.485jt | 1 Thn Rp 2.97jt | Sudah PPN & Gratis Instalasi', 1),
  ('Stream 100 Mbps',  'Up to 100 Mbps', 350000.00, 'Stream Home (Inc PPN)', 'Bulanan Rp 350rb | 3 Bln Rp 945rb | 6 Bln Rp 1.75jt | 1 Thn Rp 3.5jt | Sudah PPN & Gratis Instalasi', 1),
  ('Stream 150 Mbps',  'Up to 150 Mbps', 450000.00, 'Stream Home (Inc PPN)', 'Bulanan Rp 450rb | 3 Bln Rp 1.215jt | 6 Bln Rp 2.25jt | 1 Thn Rp 4.5jt | Sudah PPN & Gratis Instalasi', 1),
  ('Stream 200 Mbps',  'Up to 200 Mbps', 540000.00, 'Stream Home (Inc PPN)', 'Bulanan Rp 540rb | 3 Bln Rp 1.458jt | 6 Bln Rp 2.7jt | 1 Thn Rp 5.4jt | Sudah PPN & Gratis Instalasi', 1),
  ('Promo 12.12 — 3+1 Stream 300 Mbps', '300 Mbps Simetris 1:1', 827027.00, 'Promo 12.12 (Exc PPN 11%)', 'Bayar 3 Bln Gratis 1 Bln (Aktif 4 Bln, Hemat 25%) — Setara Rp 206.757/bln* | Add-On Vidio Platinum Rp 39rb/3bln', 1),
  ('Promo 12.12 — 3+1 Stream 400 Mbps', '400 Mbps Simetris 1:1', 962162.00, 'Promo 12.12 (Exc PPN 11%)', 'Bayar 3 Bln Gratis 1 Bln (Aktif 4 Bln, Hemat 25%) — Setara Rp 240.541/bln* | Add-On Vidio Platinum Rp 39rb/3bln', 1),
  ('Promo 12.12 — 12+12 Stream 300 Mbps', '300 Mbps Simetris 1:1', 3308108.00, 'Promo 12.12 (Exc PPN 11%)', 'BEST SELLER: Bayar 12 Bln Gratis 12 Bln (Aktif 24 Bln, Hemat 50%) — Setara Rp 137.838/bln*', 1),
  ('Promo 12.12 — 12+12 Stream 400 Mbps', '400 Mbps Simetris 1:1', 3848649.00, 'Promo 12.12 (Exc PPN 11%)', 'TOP SPEED: Bayar 12 Bln Gratis 12 Bln (Aktif 24 Bln, Hemat 50%) — Setara Rp 160.360/bln*', 1);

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
