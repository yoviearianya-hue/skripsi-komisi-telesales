-- ============================================================================
-- DATABASE SQL DUMP: SISTEM KOMISI & MONITORING PERFORMA TELESALES ISP
-- Kompatibel 100% dengan MySQL / MariaDB (cPanel phpMyAdmin)
-- Kredensial hanya disimpan dalam bentuk hash kriptografis (Zero Plaintext).
-- ============================================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+07:00";
SET NAMES utf8mb4;

-- ----------------------------------------------------------------------------
-- 1. TABEL: users_multi_role (Akun Baru Super Admin, Finance, Leader, Agen)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `users_multi_role`;
CREATE TABLE `users_multi_role` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `username` varchar(60) NOT NULL,
  `password_hash` varchar(128) NOT NULL,
  `role` enum('Admin','Leader','Agen','Finance') NOT NULL,
  `display_name` varchar(120) NOT NULL,
  `leader_scope` varchar(120) NOT NULL,
  `created_at` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uk_username` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `users_multi_role` (`username`, `password_hash`, `role`, `display_name`, `leader_scope`) VALUES
('sa_yovi_2026', 'pbkdf2_sha256$200000$774b1c27740d2ef6112a79c86bbb81b7...', 'Admin', 'Yovi Arian (Super Admin)', 'Semua Leader'),
('fin_oxygen26', '334b74531cee08a00edae864a0191ccfea4c1b9f439a64f2e265af7af87499ca', 'Finance', 'Divisi Finance & Komisi', 'Semua Leader'),
('ldr_alfian', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Alfian Bagus Setiawan', 'Alfian Bagus Setiawan'),
('ldr_anis', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Anis Anggraini', 'Anis Anggraini'),
('ldr_eka', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Eka Hardiansyah', 'Eka Hardiansyah'),
('ldr_fahrul', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Fahrul Amrin', 'Fahrul Amrin'),
('ldr_firli', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Firliansyah', 'Firliansyah'),
('ldr_jarot', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Jarot Arie Sasmita', 'Jarot Arie Sasmita'),
('ldr_rezky', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Muhammad Rezky Jaladara', 'Muhammad Rezky Jaladara'),
('ldr_tiara', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Tiara Muna Dayuningtyas', 'Tiara Muna Dayuningtyas'),
('ldr_tika', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Tika Saraswati', 'Tika Saraswati'),
('ldr_yovi', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Yovi Arian', 'Yovi Arian'),
('ldr_yudha', 'ee30c8c390be1a23fe8eb54d0b4cafba9082e267eeb0ab577f90830fb10c27b9', 'Leader', 'Yudha Irawan', 'Yudha Irawan'),
('agt_abimanyu', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Abimanyu Kusuma', 'Tika Saraswati'),
('agt_adryan', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Adryan Deva Maulana', 'Tika Saraswati'),
('agt_agung', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Agung Dwi Jayanto', 'Muhammad Rezky Jaladara'),
('agt_ahmad', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Ahmad Maulana', 'Yudha Irawan'),
('agt_al', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Al Alif Andriansyah', 'Tika Saraswati'),
('agt_ali', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Ali Yusup Ramadhan', 'Yovi Arian'),
('agt_andaru', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Andaru Nanda Setiyawan', 'Eka Hardiansyah'),
('agt_andi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Andi Achmad Zaky', 'Eka Hardiansyah'),
('agt_andri', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Andri Darmawan', 'Jarot Arie Sasmita'),
('agt_anisa', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Anisa Rahmawati', 'Jarot Arie Sasmita'),
('agt_ari', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Ari Harnanto Nugroho', 'Alfian Bagus Setiawan'),
('agt_ariska', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Ariska Pratiwi', 'Firliansyah'),
('agt_asa', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Asa Zahra Kencana', 'Alfian Bagus Setiawan'),
('agt_askih', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Askih Milli Priyanto', 'Yovi Arian'),
('agt_astuti', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Astuti Pratiwisari', 'Yovi Arian'),
('agt_audina', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Audina Gusliani', 'Eka Hardiansyah'),
('agt_aulia', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Aulia Rachmayani', 'Firliansyah'),
('agt_azimata', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Azimata Firusdi', 'Firliansyah'),
('agt_cindy', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Cindy Pertiwi Nasution', 'Jarot Arie Sasmita'),
('agt_dairi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Dairi Tumanggor', 'Muhammad Rezky Jaladara'),
('agt_deby', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Deby Karlina', 'Jarot Arie Sasmita'),
('agt_defa', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Defa Delvianty', 'Muhammad Rezky Jaladara'),
('agt_dendi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Dendi Dimas Permana', 'Jarot Arie Sasmita'),
('agt_denson', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Denson Manalu', 'Tika Saraswati'),
('agt_deny', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Deny R Hidayat', 'Tika Saraswati'),
('agt_dewi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Dewi Ratanasari', 'Yudha Irawan'),
('agt_diah', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Diah Pertiwi', 'Tiara Muna Dayuningtyas'),
('agt_diana', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Diana Yasmin', 'Yovi Arian'),
('agt_didid', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Didid Novianto', 'Fahrul Amrin'),
('agt_dina', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Dina Damayanti', 'Tiara Muna Dayuningtyas'),
('agt_domminique', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Domminique Jennifer Regita Wattimena', 'Muhammad Rezky Jaladara'),
('agt_durrotul', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Durrotul Fadiilah', 'Alfian Bagus Setiawan'),
('agt_dwi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Dwi Afriyani', 'Yovi Arian'),
('agt_dyah', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Dyah Desy Puspaningrum', 'Anis Anggraini'),
('agt_eko', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Eko Wahyudi', 'Fahrul Amrin'),
('agt_elang', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Elang Tri Mulia Arya Kusuma', 'Yudha Irawan'),
('agt_endang', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Endang Septiansyah', 'Jarot Arie Sasmita'),
('agt_erik', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Erik Suryadana', 'Firliansyah'),
('agt_esa', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Esa Reya Syahdeni', 'Anis Anggraini'),
('agt_fahmi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Fahmi Zakki', 'Tiara Muna Dayuningtyas'),
('agt_fatma', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Fatma Sofia Salim', 'Firliansyah'),
('agt_fauzanbudiman', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Fauzan Budiman', 'Yudha Irawan'),
('agt_fauzanseftiady', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Fauzan Seftiady', 'Alfian Bagus Setiawan'),
('agt_fitra', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Fitra Jaya', 'Firliansyah'),
('agt_fitriyani', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Fitriyani Soraya', 'Fahrul Amrin'),
('agt_gilang', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Gilang Nur Fauzan', 'Alfian Bagus Setiawan'),
('agt_habib', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Habib Kamal', 'Yudha Irawan'),
('agt_hastarina', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Hastarina', 'Tika Saraswati'),
('agt_hermansyah', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Hermansyah', 'Anis Anggraini'),
('agt_ikhsan', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Ikhsan Fajri', 'Muhammad Rezky Jaladara'),
('agt_irina', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Irina Andriani', 'Muhammad Rezky Jaladara'),
('agt_irpan', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Irpan Dio Sanjaya', 'Jarot Arie Sasmita'),
('agt_jody', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Jody Kresno Tamtomo', 'Fahrul Amrin'),
('agt_jonathan', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Jonathan Saragih', 'Eka Hardiansyah'),
('agt_khairanny', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Khairanny', 'Eka Hardiansyah'),
('agt_khoirul', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Khoirul Esti Wulandari', 'Fahrul Amrin'),
('agt_kuncoro', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Kuncoro Gali Nugroho', 'Tiara Muna Dayuningtyas'),
('agt_kuntum', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Kuntum Kharisma Dewi', 'Tika Saraswati'),
('agt_luki', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Luki Defiana', 'Eka Hardiansyah'),
('agt_martini', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Martini', 'Yudha Irawan'),
('agt_mohamad', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Mohamad Fikri', 'Yudha Irawan'),
('agt_muhamadchandraandikari', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Muhamad Chandra Andika Rifky', 'Muhammad Rezky Jaladara'),
('agt_muhamadrifkiramadhan', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Muhamad Rifki Ramadhan', 'Eka Hardiansyah'),
('agt_muhammadikhsannulhakim', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Muhammad Ikhsan Nulhakim', 'Tiara Muna Dayuningtyas'),
('agt_muhammadindrapratama', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Muhammad Indra Pratama', 'Firliansyah'),
('agt_muhammadsyahruramdoni', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Muhammad Syahru Ramdoni', 'Jarot Arie Sasmita'),
('agt_nafa', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Nafa Destiana Putri', 'Yovi Arian'),
('agt_naila', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Naila Apriliani', 'Jarot Arie Sasmita'),
('agt_natalia', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Natalia Bakara', 'Fahrul Amrin'),
('agt_nisa', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Nisa Yuanita', 'Muhammad Rezky Jaladara'),
('agt_nurhikmah', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Nurhikmah Handayani', 'Eka Hardiansyah'),
('agt_nurpi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Nurpi Apriansyah', 'Tika Saraswati'),
('agt_putrimayasari', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Putri Mayasari', 'Fahrul Amrin'),
('agt_putriwulan', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Putri Wulan', 'Tiara Muna Dayuningtyas'),
('agt_putrizakiah', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Putri Zakiah', 'Anis Anggraini'),
('agt_putry', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Putry Cristallianieka Sudirman', 'Anis Anggraini'),
('agt_rachman', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rachman Hadi Sabarian', 'Yudha Irawan'),
('agt_rafli', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rafli Aditya', 'Yudha Irawan'),
('agt_rafly', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rafly Kurniawan', 'Tika Saraswati'),
('agt_rani', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rani Febriyanti', 'Yudha Irawan'),
('agt_reinaldi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Reinaldi Pandama Rahmat', 'Alfian Bagus Setiawan'),
('agt_rexy', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rexy Ronald Wowiling', 'Anis Anggraini'),
('agt_rico', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rico Sampe Toding', 'Firliansyah'),
('agt_rifki', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rifki Maulana', 'Muhammad Rezky Jaladara'),
('agt_riki', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Riki Ardiansyah', 'Eka Hardiansyah'),
('agt_risda', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Risda Trisdawanti', 'Tika Saraswati'),
('agt_rita', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rita Fitriani', 'Alfian Bagus Setiawan'),
('agt_rizki', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rizki Dwi Puji Astuti', 'Firliansyah'),
('agt_rohmi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Rohmi Amelia', 'Anis Anggraini'),
('agt_ruly', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Ruly Pangestu', 'Alfian Bagus Setiawan'),
('agt_ryan', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Ryan Aryoseno', 'Anis Anggraini'),
('agt_saffa', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Saffa Agatha Faradilla', 'Alfian Bagus Setiawan'),
('agt_said', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Said Djandan Mufti', 'Yudha Irawan'),
('agt_sandra', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Sandra Monica', 'Yovi Arian'),
('agt_serli', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Serli Juwita', 'Firliansyah'),
('agt_shalsadilah', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Shalsadilah', 'Muhammad Rezky Jaladara'),
('agt_shera', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Shera Rega Vilanty', 'Fahrul Amrin'),
('agt_sinarsih', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Sinarsih Febrianti Dakhi', 'Alfian Bagus Setiawan'),
('agt_sisca', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Sisca Permata Sucy', 'Yovi Arian'),
('agt_sitimuslipah', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Siti Muslipah', 'Anis Anggraini'),
('agt_sitisoleha', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Siti Soleha', 'Anis Anggraini'),
('agt_sri', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Sri Wahyuningsih', 'Eka Hardiansyah'),
('agt_suandi', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Suandi', 'Tiara Muna Dayuningtyas'),
('agt_suci', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Suci Apriwulan', 'Yudha Irawan'),
('agt_tommy', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Tommy Prasetyo', 'Fahrul Amrin'),
('agt_tri', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Tri Danar Sugiarto', 'Yovi Arian'),
('agt_tuti', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Tuti Handayani', 'Tiara Muna Dayuningtyas'),
('agt_yayang', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Yayang Ardi Purnama', 'Yovi Arian'),
('agt_yohanes', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Yohanes Steven S', 'Jarot Arie Sasmita'),
('agt_yuni', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Yuni Erlina Wati Latuliu', 'Firliansyah'),
('agt_yunianti', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Yunianti', 'Tiara Muna Dayuningtyas'),
('agt_yusuf', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Yusuf Nugraha', 'Firliansyah'),
('agt_zahra', 'a78b1074675afc9af26dc83ded125e52f1516fe25cf539825ead7023e38e46ec', 'Agen', 'Zahra Nadiyah Khaerunnisa', 'Fahrul Amrin');

-- ----------------------------------------------------------------------------
-- 2. TABEL: rekap_mtd_sa_leader (Perbandingan SA Bulan Lalu vs Bulan Ini)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `rekap_mtd_sa_leader`;
CREATE TABLE `rekap_mtd_sa_leader` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sales_leader` varchar(120) NOT NULL,
  `periode_mtd` varchar(30) NOT NULL,
  `sa_oct_mtd` int(11) NOT NULL DEFAULT 0,
  `sa_nov_mtd` int(11) NOT NULL DEFAULT 0,
  `gap_sa` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `rekap_mtd_sa_leader` (`sales_leader`, `periode_mtd`, `sa_oct_mtd`, `sa_nov_mtd`, `gap_sa`) VALUES
('Jarot Arie Sasmita', '1-1 Dec 2026', 6, 0, -6),
('Tiara Muna Dayuningtyas', '1-1 Dec 2026', 7, 0, -7),
('Eka Hardiansyah', '1-1 Dec 2026', 8, 0, -8),
('Alfian Bagus Setiawan', '1-1 Dec 2026', 11, 0, -11),
('Anis Anggraini', '1-1 Dec 2026', 12, 0, -12),
('Muhammad Rezky Jaladara', '1-1 Dec 2026', 16, 0, -16),
('Yovi Arian', '1-1 Dec 2026', 18, 0, -18),
('Yudha Irawan', '1-1 Dec 2026', 18, 0, -18),
('Fahrul Amrin', '1-1 Dec 2026', 20, 0, -20),
('Tika Saraswati', '1-1 Dec 2026', 26, 0, -26),
('Firliansyah', '1-1 Dec 2026', 33, 0, -33),
('Total', '1-1 Dec 2026', 175, 0, -175);

-- ----------------------------------------------------------------------------
-- 2B. TABEL: rekap_harian_blm_produktif (SO/GP, PAID, SA Harian & Agent Blm Produktif)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `rekap_harian_blm_produktif`;
CREATE TABLE `rekap_harian_blm_produktif` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tanggal_label` varchar(30) NOT NULL,
  `sales_leader` varchar(120) NOT NULL,
  `harian_so_gp` int(11) NOT NULL DEFAULT 0,
  `harian_paid` int(11) NOT NULL DEFAULT 0,
  `harian_sa` int(11) NOT NULL DEFAULT 0,
  `blm_produktif_so` int(11) NOT NULL DEFAULT 0,
  `blm_produktif_paid` int(11) NOT NULL DEFAULT 0,
  `blm_produktif_sa` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `rekap_harian_blm_produktif` (`tanggal_label`, `sales_leader`, `harian_so_gp`, `harian_paid`, `harian_sa`, `blm_produktif_so`, `blm_produktif_paid`, `blm_produktif_sa`) VALUES
('1-Dec-26', 'Yudha Irawan', 27, 15, 0, 1, 3, 12),
('1-Dec-26', 'Firliansyah', 14, 6, 0, 3, 8, 12),
('1-Dec-26', 'Muhammad Rezky Jaladara', 13, 10, 0, 3, 4, 10),
('1-Dec-26', 'Tiara Muna Dayuningtyas', 12, 7, 0, 3, 4, 10),
('1-Dec-26', 'Anis Anggraini', 11, 6, 0, 5, 6, 10),
('1-Dec-26', 'Tika Saraswati', 11, 6, 0, 3, 6, 10),
('1-Dec-26', 'Yovi Arian', 11, 5, 0, 3, 6, 10),
('1-Dec-26', 'Eka Hardiansyah', 8, 7, 0, 5, 5, 10),
('1-Dec-26', 'Fahrul Amrin', 8, 4, 0, 5, 8, 10),
('1-Dec-26', 'Alfian Bagus Setiawan', 5, 2, 0, 6, 8, 10),
('1-Dec-26', 'Jarot Arie Sasmita', 4, 3, 0, 6, 7, 10),
('1-Dec-26', 'Grand Total', 124, 71, 0, 43, 65, 114);

-- ----------------------------------------------------------------------------
-- 2C. TABEL: rekap_wo_monitoring (WO TODAY | WAITING WO | WO BESOK)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `rekap_wo_monitoring`;
CREATE TABLE `rekap_wo_monitoring` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `tgl_wo_today` varchar(30) NOT NULL,
  `tgl_wo_besok` varchar(30) NOT NULL,
  `sales_leader` varchar(120) NOT NULL,
  `today_sa` int(11) NOT NULL DEFAULT 0,
  `today_on_installation` int(11) NOT NULL DEFAULT 0,
  `today_total` int(11) NOT NULL DEFAULT 0,
  `besok_on_installation` int(11) NOT NULL DEFAULT 0,
  `besok_waiting_wo` int(11) NOT NULL DEFAULT 0,
  `wo_besok` int(11) NOT NULL DEFAULT 0,
  `waiting_wo` int(11) NOT NULL DEFAULT 0,
  `waiting_back_to_sales` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `rekap_wo_monitoring` (`tgl_wo_today`, `tgl_wo_besok`, `sales_leader`, `today_sa`, `today_on_installation`, `today_total`, `besok_on_installation`, `besok_waiting_wo`, `wo_besok`, `waiting_wo`, `waiting_back_to_sales`) VALUES
('1-Dec-26', '2-Dec-26', 'Alfian Bagus Setiawan', 0, 0, 0, 2, 0, 2, 0, 0),
('1-Dec-26', '2-Dec-26', 'Anis Anggraini', 0, 0, 0, 3, 0, 3, 2, 0),
('1-Dec-26', '2-Dec-26', 'Eka Hardiansyah', 0, 1, 1, 3, 0, 3, 3, 0),
('1-Dec-26', '2-Dec-26', 'Fahrul Amrin', 0, 0, 0, 4, 0, 4, 0, 0),
('1-Dec-26', '2-Dec-26', 'Firliansyah', 0, 1, 1, 5, 0, 5, 0, 0),
('1-Dec-26', '2-Dec-26', 'Jarot Arie Sasmita', 0, 0, 0, 2, 0, 2, 0, 0),
('1-Dec-26', '2-Dec-26', 'Muhammad Rezky Jaladara', 0, 0, 0, 6, 0, 6, 4, 0),
('1-Dec-26', '2-Dec-26', 'Tiara Muna Dayuningtyas', 0, 0, 0, 7, 0, 7, 0, 0),
('1-Dec-26', '2-Dec-26', 'Tika Saraswati', 0, 0, 0, 5, 0, 5, 1, 0),
('1-Dec-26', '2-Dec-26', 'Yovi Arian', 0, 0, 0, 2, 0, 2, 3, 0),
('1-Dec-26', '2-Dec-26', 'Yudha Irawan', 0, 0, 0, 12, 0, 12, 3, 0),
('1-Dec-26', '2-Dec-26', 'Grand Total', 0, 2, 2, 51, 0, 51, 16, 0);

-- ----------------------------------------------------------------------------
-- 2D. TABEL: wo_back_to_sales_detail (ID Pelanggan Back To Sales di Waiting WO)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `wo_back_to_sales_detail`;
CREATE TABLE `wo_back_to_sales_detail` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_pelanggan` varchar(60) NOT NULL,
  `no_prospect` varchar(60) NOT NULL,
  `customer_name` varchar(180) NOT NULL,
  `sales_name` varchar(120) NOT NULL,
  `sales_leader` varchar(120) NOT NULL,
  `created_date` varchar(30) DEFAULT NULL,
  `status` varchar(40) NOT NULL DEFAULT 'Back To Sales',
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ----------------------------------------------------------------------------
-- 3. TABEL: detail_komisi_dan_kuota_agen (Detail Performa, Kuota Harian & Komisi)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `detail_komisi_dan_kuota_agen`;
CREATE TABLE `detail_komisi_dan_kuota_agen` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sales_leader` varchar(120) NOT NULL,
  `sales_name` varchar(120) NOT NULL,
  `masa_kerja` varchar(60) NOT NULL,
  `level_agen` varchar(40) NOT NULL,
  `target_all` int(11) NOT NULL DEFAULT 0,
  `target_reguler` int(11) NOT NULL DEFAULT 0,
  `target_yearly` int(11) NOT NULL DEFAULT 0,
  `sa_nov` int(11) NOT NULL DEFAULT 0,
  `paid_nov` int(11) NOT NULL DEFAULT 0,
  `so_nov` int(11) NOT NULL DEFAULT 0,
  `gap_sa_nov` int(11) NOT NULL DEFAULT 0,
  `persentase_capai` int(11) NOT NULL DEFAULT 0,
  `status_persentase_mtd` varchar(100) NOT NULL,
  `harus_paid_per_hari` int(11) NOT NULL DEFAULT 0,
  `harus_sa_per_hari` int(11) NOT NULL DEFAULT 0,
  `harus_sa_per_hari_desimal` decimal(8,2) NOT NULL DEFAULT 0.00,
  `harus_so_per_hari` int(11) NOT NULL DEFAULT 0,
  `daily_paid_normal` int(11) NOT NULL DEFAULT 0,
  `runrate_30_hari` int(11) NOT NULL DEFAULT 0,
  `paket_3_monthly` int(11) NOT NULL DEFAULT 0,
  `paket_monthly` int(11) NOT NULL DEFAULT 0,
  `paket_semesterly` int(11) NOT NULL DEFAULT 0,
  `paket_yearly` int(11) NOT NULL DEFAULT 0,
  `revenue_kotor` decimal(16,2) NOT NULL DEFAULT 0.00,
  `revenue_netto_ppn11` decimal(16,2) NOT NULL DEFAULT 0.00,
  `tier_komisi` varchar(40) NOT NULL,
  `estimasi_komisi` decimal(16,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_leader` (`sales_leader`),
  KEY `idx_sales_name` (`sales_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `detail_komisi_dan_kuota_agen` (`sales_leader`, `sales_name`, `masa_kerja`, `level_agen`, `target_all`, `target_reguler`, `target_yearly`, `sa_nov`, `paid_nov`, `so_nov`, `gap_sa_nov`, `persentase_capai`, `status_persentase_mtd`, `harus_paid_per_hari`, `harus_sa_per_hari`, `harus_sa_per_hari_desimal`, `harus_so_per_hari`, `daily_paid_normal`, `runrate_30_hari`, `paket_3_monthly`, `paket_monthly`, `paket_semesterly`, `paket_yearly`, `revenue_kotor`, `revenue_netto_ppn11`, `tier_komisi`, `estimasi_komisi`) VALUES
('Alfian Bagus Setiawan', 'Reinaldi Pandama Rahmat', '1 Tahun 11 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Alfian Bagus Setiawan', 'Ari Harnanto Nugroho', '1 Tahun 3 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Alfian Bagus Setiawan', 'Asa Zahra Kencana', '1 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Alfian Bagus Setiawan', 'Fauzan Seftiady', '0 Tahun 8 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Alfian Bagus Setiawan', 'Rita Fitriani', '0 Tahun 8 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Alfian Bagus Setiawan', 'Ruly Pangestu', '0 Tahun 8 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Alfian Bagus Setiawan', 'Saffa Agatha Faradilla', '0 Tahun 6 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Alfian Bagus Setiawan', 'Sinarsih Febrianti Dakhi', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Alfian Bagus Setiawan', 'Gilang Nur Fauzan', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Alfian Bagus Setiawan', 'Durrotul Fadiilah', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Dyah Desy Puspaningrum', '5 Tahun 5 Bulan', 'SENIOR', 55, 50, 5, 0, 2, 3, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Putry Cristallianieka Sudirman', '3 Tahun 9 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Siti Solehah', '3 Tahun 4 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 3, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Rohmi Amelia', '1 Tahun 10 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Rexy Ronald', '1 Tahun 10 Bulan', 'SENIOR', 55, 50, 5, 0, 2, 2, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Siti Muslipah', '1 Tahun 5 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Putri Zakiah', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Ryan Aryoseno', '0 Tahun 5 Bulan', 'TRAINEE', 42, 39, 3, 0, 1, 1, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Hermansyah', '0 Tahun 5 Bulan', 'TRAINEE', 42, 39, 3, 0, 0, 0, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Anis Anggraini', 'Esa Reya Syahdeni', '0 Tahun 0 Bulan', 'PROBATION II', 35, 33, 2, 0, 0, 0, -35, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.17, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Sri Wahyuningsih', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Khairanny', '2 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Andaru Nanda Setiyawan', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 2, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Luki Defiana', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Jonathan Saragih', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Nurhikmah Handayani', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Muhamad Rifki Ramadhan', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 3, 3, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Andi Achmad Zaky', '0 Tahun 3 Bulan', 'TRAINEE', 42, 39, 3, 0, 0, 0, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Riki Ardiansyah', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Eka Hardiansyah', 'Audina Gusliani', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Natalia Bakara', '3 Tahun 6 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Eko Wahyudi', '2 Tahun 4 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Zahra Nadiyah Khaerunnisa', '2 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Didid Novianto', '1 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Putri Mayasari', '0 Tahun 11 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Khoirul Esti Wulandari', '0 Tahun 8 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 2, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Shera Rega Vilanty', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Jody Kresno Tamtomo', '0 Tahun 2 Bulan', 'TRAINEE', 42, 39, 3, 0, 0, 0, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Tommy prasetyo', '3 Tahun 11 Bulan', 'SENIOR', 55, 50, 5, 0, 3, 3, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Fahrul Amrin', 'Fitriyani Soraya', '0 Tahun 2 Bulan', 'PROBATION III', 40, 38, 2, 0, 0, 0, -40, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.33, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Rizky Dwi Puji Astuti', '3 Tahun 8 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Erik Suryadana', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 2, 3, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Fatma Sofia Salim', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Serli Juwita', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Yusuf Nugraha', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Fitra Jaya', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Yuni Erlina Wati Latuliu', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Rico Sampe Toding', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Azimata Firusdi', '0 Tahun 2 Bulan', 'TRAINEE', 42, 39, 3, 0, 0, 1, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Ariska Pratiwi', '0 Tahun 5 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Aulia Rachmayani', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Firliansyah', 'Muhammad Indra Pratama', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Cindy Pertiwi Nasution', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Anisa Rahmawati', '0 Tahun 8 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Deby Karlina', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Naila Apriliani', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Yohanes Steven S', '0 Tahun 8 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Dendi Dimas Permana', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Muhammad Syahru Ramdoni', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Andri Darmawan', '0 Tahun 11 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Irpan Dio Sanjaya', '0 Tahun 5 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Jarot Arie Sasmita', 'Endang Septiansyah', '0 Tahun 2 Bulan', 'TRAINEE', 42, 39, 3, 0, 1, 1, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Muhamad Chandra Andika Rifky', '1 Tahun 6 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 2, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Rifki Maulana', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Ikhsan Fajri', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Defa Delvianthy', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 2, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Dairi Tumanggor', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Agung Dwi Jayanto', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 2, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Nisa Yuanita', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 3, 3, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Irina Andriani', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Domminique Jennifer Regita Wattimena', '0 Tahun 8 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Muhammad Rezky Jaladara', 'Shalsadilah', '0 Tahun 2 Bulan', 'TRAINEE', 42, 39, 3, 0, 0, 0, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Tuti Handayani', '5 Tahun 10 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Diah Pertiwi', '2 Tahun 4 Bulan', 'SENIOR', 55, 50, 5, 0, 2, 4, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Dina Damayanti', '1 Tahun 4 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Kuncoro Gali Nugroho', '2 Tahun 0 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Muhammad Ikhsan Nulhakim', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Putri Wulan Dari', '0 Tahun 5 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Fahmi Zakki', '0 Tahun 5 Bulan', 'TRAINEE', 42, 39, 3, 0, 1, 1, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Yunianti', '0 Tahun 4 Bulan', 'TRAINEE', 42, 39, 3, 0, 1, 2, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Suandi', '0 Tahun 2 Bulan', 'TRAINEE', 42, 39, 3, 0, 0, 0, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tiara Muna Dayuningtyas', 'Vacant', '126 Tahun 10 Bulan', 'PROBATION I', 30, 28, 2, 0, 0, 0, -30, 0, 'MASIH KURANG (0% < 3%)', 2, 1, 1.00, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Abimanyu Kusuma', '2 Tahun 4 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Adryan Deva Maulana', '1 Tahun 3 Bulan', 'SENIOR', 55, 50, 5, 0, 3, 5, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Deny Rahmat Hidayat', '1 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Kuntum Kharisma Dewi', '1 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Risda Trisdawanti', '1 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Rafly Kurniawan', '0 Tahun 11 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Hastarina', '0 Tahun 10 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Denson Manalu', '0 Tahun 1 Bulan', 'PROBATION III', 40, 38, 2, 0, 0, 1, -40, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.33, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Al Alif Andriansyah', '3 Tahun 9 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Tika Saraswati', 'Nurpi Apriansyah', '0 Tahun 0 Bulan', 'PROBATION II', 35, 33, 2, 0, 1, 1, -35, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.17, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Askih Milli Priyanto', '2 Tahun 10 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 2, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Dwi Afriyani', '2 Tahun 7 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Sisca Permata Sucy', '1 Tahun 9 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Sandra Monica', '1 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 0, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Diana Yasmin', '0 Tahun 11 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 2, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Tri Danar Sugiarto', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 45, 5, 0, 2, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Yayang Ardi Purnama', '0 Tahun 8 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Astuti Pratiwisari', '0 Tahun 5 Bulan', 'ASSOCIATE', 50, 45, 5, 0, 0, 0, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Ali Yusup Ramadhan', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yovi Arian', 'Nafa Destiana Putri', '0 Tahun 5 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 0, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Martini', '2 Tahun 10 Bulan', 'SENIOR', 55, 50, 5, 0, 2, 3, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Rani Febriyanti', '1 Tahun 10 Bulan', 'SENIOR', 55, 50, 5, 0, 0, 2, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Rachman Hadi Sabarian', '1 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 2, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Elang Tri Mulia Arya Kusuma', '1 Tahun 2 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 2, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Suci Apriwulan', '0 Tahun 10 Bulan', 'SENIOR', 55, 50, 5, 0, 1, 1, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Fauzan Budiman', '0 Tahun 10 Bulan', 'SENIOR', 55, 50, 5, 0, 4, 5, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Rafli Aditya', '0 Tahun 3 Bulan', 'TRAINEE', 42, 39, 3, 0, 1, 2, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Mohamad Fikri', '0 Tahun 2 Bulan', 'PROBATION III', 40, 38, 2, 0, 0, 0, -40, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.33, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Said Djandan Mufti', '8 Tahun 11 Bulan', 'SENIOR', 55, 50, 5, 0, 3, 5, -55, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.83, 4, 3, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Ahmad Maulana (MST 2)', '0 Tahun 3 Bulan', 'TRAINEE', 42, 39, 3, 0, 0, 2, -42, 0, 'MASIH KURANG (0% < 3%)', 2, 2, 1.40, 3, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Dewi Ratnasari', '0 Tahun 6 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 1, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00),
('Yudha Irawan', 'Habib Kamal', '0 Tahun 7 Bulan', 'ASSOCIATE', 50, 46, 4, 0, 1, 2, -50, 0, 'MASIH KURANG (0% < 3%)', 3, 2, 1.67, 4, 2, 0, 0, 0, 0, 0, 0.00, 0.00, 'Tier 0 (0%)', 0.00);

-- ----------------------------------------------------------------------------
-- 3B. TABEL: komisi_sales_leader (Insentif Resmi Sales Leader Excl. PPn 11%)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `komisi_sales_leader`;
CREATE TABLE `komisi_sales_leader` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sales_leader` varchar(120) NOT NULL,
  `sa_tim` int(11) NOT NULL DEFAULT 0,
  `rev_fp_tim` decimal(16,2) NOT NULL DEFAULT 0.00,
  `tier_komisi` varchar(40) NOT NULL,
  `insentif_leader` decimal(16,2) NOT NULL DEFAULT 0.00,
  `total_komisi_agen` decimal(16,2) NOT NULL DEFAULT 0.00,
  `total_komisi_tim` decimal(16,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO `komisi_sales_leader` (`sales_leader`, `sa_tim`, `rev_fp_tim`, `tier_komisi`, `insentif_leader`, `total_komisi_agen`, `total_komisi_tim`) VALUES
('Alfian Bagus Setiawan', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Anis Anggraini', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Eka Hardiansyah', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Fahrul Amrin', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Firliansyah', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Jarot Arie Sasmita', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Muhammad Rezky Jaladara', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Tiara Muna Dayuningtyas', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Tika Saraswati', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Yovi Arian', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('Yudha Irawan', 0, 0.00, 'Tier 0 (0%)', 0.00, 0.00, 0.00),
('TOTAL', 0, 0.00, '-', 0.00, 0.00, 0.00);

-- ----------------------------------------------------------------------------
-- 4. TABEL: transaksi_prospect_november (Data Realisasi Active SA November 2026)
-- ----------------------------------------------------------------------------
DROP TABLE IF EXISTS `transaksi_prospect_november`;
CREATE TABLE `transaksi_prospect_november` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `sales_leader` varchar(120) DEFAULT NULL,
  `sales_name` varchar(120) DEFAULT NULL,
  `customer_name` varchar(180) DEFAULT NULL,
  `package_name` varchar(180) DEFAULT NULL,
  `tipe_paket` varchar(40) DEFAULT NULL,
  `status_payment` varchar(40) DEFAULT NULL,
  `service_price` decimal(16,2) NOT NULL DEFAULT 0.00,
  `created_date` date DEFAULT NULL,
  `payment_date` date DEFAULT NULL,
  `active_date` date DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_active_date` (`active_date`),
  KEY `idx_leader_nov` (`sales_leader`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

COMMIT;
