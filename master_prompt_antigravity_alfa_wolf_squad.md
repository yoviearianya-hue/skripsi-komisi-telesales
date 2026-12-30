# MASTER PROMPT — INTEGRASI & PUSH TO ALL UNTUK cPanel (AI ANTIGRAVITY)
Gabungan Aplikasi Existing (`laporantelesalesoxygen.my.id/index.php`) + Dashboard **ALFA WOLF SQUAD** (`index.html`)

> **Cara Pakai:** Buka folder project aplikasi existing Anda (beserta file `index.html` dashboard ALFA WOLF SQUAD) di workspace **Antigravity**. Salin seluruh isi **Bagian A (Master Prompt)** lalu jalankan terlebih dahulu. Setelah agen selesai mengintegrasikan dan Anda memverifikasi hasilnya, jalankan **Bagian B (Prompt Final Verify & Push to All ke Git + cPanel)**.

---

## BAGIAN A — MASTER PROMPT INTEGRASI & PENYATUAN SISTEM (cPanel EDITION)

Berperanlah sebagai Senior Full-Stack Architect (PHP 8.x/MySQL/MariaDB khusus **shared hosting cPanel**, JavaScript, Tailwind CSS, Chart.js, SheetJS) dan DevOps Engineer. Tugas kamu adalah **menyatukan aplikasi perhitungan SA & komisi existing (`laporantelesalesoxygen.my.id/index.php`) dengan dashboard baru ALFA WOLF SQUAD — Command Center Telesales (`index.html`)** menjadi **satu aplikasi produksi yang terintegrasi, aman, satu database, satu sesi login RBAC**, serta siap di-deploy ke **cPanel** dan di-push ke seluruh Git remote / target deploy yang dikonfigurasi.

### 1. ATURAN KERJA & SAFETY (WAJIB DIPATUHI PERTAMA)
1. **Audit dulu sebelum menulis kode:** Scan seluruh isi workspace (khususnya `index.php`, file koneksi database, konfigurasi `.htaccess`, integrasi Telegram `NoticeTelesalesBOT`, file `.env`/config, dan `index.html`).
2. **Jangan merusak logika existing:** Pertahankan seluruh rumus asli perhitungan SA, PPN, target, tiering komisi, dan shortfall yang sudah berjalan di `index.php`. Pindahkan logika tersebut menjadi fungsi/API service terstruktur tanpa mengubah hasil hitung.
3. **Branch aman:** Cek `git status` dan remote yang tersedia. Buat branch kerja baru `feat/alfa-wolf-squad-unified` sebelum melakukan perubahan besar (jangan langsung mengubah `main`/`master` atau melakukan `force-push`).
4. **Kompatibilitas shared hosting cPanel:** Hindari ketergantungan pada `shell_exec()`, `exec()`, `proc_open()`, Composer runtime di server (bila perlu dependency PHP, commit hanya folder kecil yang wajib atau pakai native PHP + PDO + cURL), serta hindari bergantung mutlak pada `putenv()` (pakai loader file config PHP array `secrets.php` sebagai metode utama dengan fallback `.env`).
5. **Proteksi rahasia di luar `public_html`:** Jangan pernah menuliskan password DB, token bot Telegram, atau kredensial FTP/cPanel secara hardcode di dalam repo. Simpan rahasia produksi, file Excel mentah, backup SQL, dan log di folder privat **di luar `public_html`**: `/home/<USER_CPANEL>/alfa_wolf_private/`. Perbarui `.gitignore` agar mencakup `.env`, `config/secrets.php`, `.my.cnf`, `*.xlsx`, `*.xls`, `*.csv`, `*.sql.gz`, `backups/`, `uploads/`, dan `error_log`.
6. **Konfirmasi sebelum aksi destruktif:** Minta persetujuan saya sebelum melakukan `DROP TABLE`, menimpa database produksi, melakukan `git push` ke branch produksi/cPanel, atau mengirim pesan live ke grup Telegram `NoticeTelesalesBOT`.

---

### 2. ARSITEKTUR PENYATUAN (1 DOMAIN, 1 DATABASE, 1 LOGIN)
Ubah prototipe frontend `index.html` (yang sebelumnya menyimpan data di `localStorage` key `alfa_wolf_squad_v4`) agar terhubung penuh ke backend **PHP + MySQL/MariaDB** di project existing:
- **Gunakan database MySQL/MariaDB cPanel yang sama** dengan aplikasi `laporantelesalesoxygen.my.id`.
- **Migrasi skema idempotent:** Buat file `database/migrations/001_alfa_wolf_unified.sql` (menggunakan `CREATE TABLE IF NOT EXISTS` dan `ALTER TABLE` yang aman) tanpa menghapus tabel lama.
- **Autentikasi & RBAC terpadu:** Gunakan `$_SESSION` PHP (HTTP-only, SameSite=Lax, Secure di HTTPS; pastikan folder `session.save_path` kompatibel dengan cPanel), `password_hash()` / `password_verify()`, CSRF token untuk setiap request mutasi, dan PDO prepared statements di semua query.
- **Fallback kompatibilitas sementara:** Jika ada sub-laporan lama di `index.php` yang belum selesai dipindahkan ke JSON API, jangan dihapus—tautkan dengan aman menggunakan sesi yang sama. Jangan mengirim `username`/`role` lewat URL query string polos.
- **Sertakan script seed awal** (`database/seeds/seed_alfa_wolf.sql`) yang menanamkan daftar user, konfigurasi komisi awal, katalog paket OxyLite, dan 7 S&K Area tanpa menimpa data transaksi produksi yang sudah ada.

#### Roster Tim Resmi
- **Admin / Team Leader:** `Yovi Arian` (username: `yovi`, role: `admin`, kontak marketing: `08179088885`)
- **12 Staff Telesales (role: `staff`):**
  1. `Askih Milli Priyanto` (`askih`)
  2. `Dwi Afriyani` (`dwi`)
  3. `Sisca Permata Sucy` (`sisca`)
  4. `Sandra Monica` (`sandra`)
  5. `Diana Yasmin` (`diana`)
  6. `Andri Darmawan` (`andri`)
  7. `Yayang Ardi Purnama` (`yayang`)
  8. `Anisa Rahmawati` (`anisa`)
  9. `Ali Yusup Ramadhan` (`ali`)
  10. `Naffa Destiana Putri` (`naffa`)
  11. `Tri Danar Sugiarto` (`tri`)
  12. `Astuti Pratiwisari` (`astuti`)
- Catatan keamanan: Sediakan password default ter-hash hanya untuk akun baru hasil seed dengan penanda wajib ganti password saat login pertama di production.

---

### 3. SKEMA DATABASE TERPADU (`database/migrations/001_alfa_wolf_unified.sql`)
Gunakan `user_id` / `agent_id` sebagai foreign key tunggal dan `phone_normalized` (selalu berformat `628...`) sebagai kunci pencocokan. Pastikan SQL kompatibel dengan **MariaDB 10.x (standar cPanel)** maupun **MySQL 8.x** (`utf8mb4_unicode_ci`, InnoDB):
1. `users`: `id`, `username` (UNIQUE), `password_hash`, `full_name`, `initials`, `role` (`admin`|`staff`), `is_active`, `must_change_password`, `created_at`
2. `attendance`: `id`, `user_id`, `work_date`, `login_time`, `schedule_label`, `status` (`Hadir`|`Terlambat`|`Izin`|`Sakit`|`Alpha`), `notes`, `updated_by`, `updated_at` — UNIQUE `(user_id, work_date)`
3. `qiscus_leads`: `id`, `lead_code` (UNIQUE), `created_at_wib`, `lead_date`, `agent_id`, `source` (default `'Qiscus'`), `customer_name`, `phone_normalized`, `alamat_lengkap`, `coords`, `remarks`, `sub_reason`, `fu_datetime`, `notes`, `updated_at` — **INDEX pada `(lead_date, agent_id)`, `(phone_normalized)`, `(remarks, sub_reason)`**.
   - **Penting:** JANGAN tambahkan kolom `paket` dan JANGAN gunakan `area_kecamatan` di tabel `qiscus_leads`. Kolom wajib lokasi adalah `alamat_lengkap` + `coords`.
4. `sales_active`: `order_id` (PRIMARY/UNIQUE KEY), `agent_id`, `phone_normalized`, `package_name`, `gross_amount`, `net_amount`, `create_date`, `paid_date`, `active_date`, `status`, `batch_id`, `updated_at` — INDEX pada `(active_date)`, `(paid_date)`, `(create_date)`, `(phone_normalized)`, `(batch_id)`.
5. `upload_batches`: `batch_id` (PK), `uploaded_by`, `file_name`, `rows_added`, `rows_updated`, `rows_error`, `uploaded_at`
6. `commission_configs`: `period_month` (PK, format `YYYY-MM`), `ppn_percent` (default `11`), `target_reguler`, `target_tahunan`, `tier_1_rate` (default `35`), `tier_2_rate` (default `20`), `is_locked` (TINYINT), `updated_by`, `updated_at`
7. `packages`: `id`, `name`, `speed`, `price`, `category`, `promo`, `is_active`, `updated_at`
8. `area_terms`: `id`, `city`, `coords`, `status`, `docs`, `eta`, `promo`, `updated_at`
9. `audit_logs`: `id`, `user_id`, `action`, `entity_type`, `entity_id`, `payload_json`, `created_at`

---

### 4. ENDPOINT BACKEND API (PHP JSON, PREFIX `/api/`)
Buat endpoint modular dengan header `Content-Type: application/json; charset=utf-8`, timezone PHP `date_default_timezone_set('Asia/Jakarta')`, respon konsisten (`{ ok, data, message, errors }`), proteksi sesi, dan validasi server-side ketat:
- `/api/auth.php`: `POST login`, `POST logout`, `GET me`, `POST change_password`. Saat login Staff pertama kali di hari berjalan (WIB), **auto-record absensi**:
  - Senin–Jumat: `08:30–17:30 WIB`
  - Sabtu: `08:30–15:00 WIB`
  - **Minggu mengikuti jam kerja Sabtu (`08:30–15:00 WIB`)**
  - Lewat `08:30 WIB` -> status otomatis `Terlambat`, selain itu `Hadir`.
- `/api/attendance.php`: `GET` list harian/bulanan (Staff hanya miliknya, Admin semua), `PUT` ubah status (`Hadir`, `Terlambat`, `Izin`, `Sakit`, `Alpha`) + catatan (**khusus Admin**).
- `/api/leads.php`: `GET` (filter terpisah mode `month` vs `range`, `remarks`, `sub_reason`, `agent_id` khusus Admin, `search`), `POST` tambah lead, `PUT` edit lead, `DELETE` hapus lead, dan `GET ?export=csv` (UTF-8 BOM, escape tanda kutip ganda, **header tanpa kolom Paket**: `No, Waktu Input (WIB), Agent, Sumber, Nama Pelanggan, No. HP, Alamat Lengkap, Titik Koordinat, Remarks, Sub-Reason, Jadwal FU, Catatan`).
  - Paksa `source = 'Qiscus'` di server.
  - Normalisasi `phone_normalized` (`08xx` / `+628xx` / `8xx` -> `628xx`).
  - Auto-ekstrak & validasi koordinat dari input manual atau URL Google Maps (`@lat,lng`, `?q=lat,lng`, `?ll=lat,lng`).
  - Wajib `alamat_lengkap`, wajib `remarks` dari whitelist **11 Remarks Baku**, wajib `sub_reason` yang sesuai relasi Remarks-nya.
  - Wajib `coords` jika `remarks` adalah `COVER`, `UNCOVERAGE`, `PAID`, atau `ACTIVE`.
- `/api/progres.php`: Matriks `12 Staff x 11 Remarks`, hitung highlight bottleneck (`FAT Full`, `Call Again`, `Invalid Number`), dan **Auto-Match** lead `PAID` / `ACTIVE` terhadap tabel `sales_active` via `phone_normalized`.
- `/api/sa_komisi.php`: Adaptasi langsung logika `index.php` existing. Dukung filter basis tanggal terpisah (`active_date`, `paid_date`, `create_date`), hitung Net (exc PPN), tiering, dan shortfall membaca `commission_configs` per bulan (`period_month`). Dukung Admin edit config dan toggle **Lock/Tutup Buku Periode** (`is_locked = 1` memblokir upload/edit pada bulan tersebut).
- `/api/sa_upload_batch.php`:
  - **Hindari batas `upload_max_filesize` & timeout cPanel:** Excel/CSV di-parse **di sisi browser via SheetJS (`xlsx`)**, tampilkan preview ringkasan (`baris baru`, `update status`, `error format`), lalu kirim JSON per **chunk 200–500 baris** ke API.
  - Lakukan **Upsert** transaksional (`INSERT ... ON DUPLICATE KEY UPDATE` menggunakan `order_id` sebagai unique key; gunakan sintaks yang kompatibel baik di MariaDB cPanel maupun MySQL 8 — uji terlebih dahulu atau hindari sintaks khusus versi yang memicu error). Jangan pernah memakai `INSERT` biasa agar tarikan harian H-3 s.d. H-0 tidak menggandakan omzet/komisi!
  - Simpan metadata di `upload_batches` agar banner header `Update Terakhir SA` selalu menampilkan `MAX(uploaded_at)` WIB, dan sediakan aksi `DELETE` **Rollback per `batch_id`** (khusus Admin, catat di `audit_logs`).
- `/api/telegram_notify.php`: Kirim rekap harian ke `NoticeTelesalesBOT` via PHP `cURL` secara **on-demand** dari tombol Admin (bukan per satu baris disimpan) plus dukung script CLI `cron/daily_telegram_recap.php` opsional. Token & chat ID dibaca dari `/home/<USER_CPANEL>/alfa_wolf_private/config/secrets.php`.
- `/api/packages.php` & `/api/area_terms.php`: CRUD katalog paket OxyLite & 7 S&K Area (Admin edit, Staff read-only).

---

### 5. ATURAN UI/UX & STANDAR BISNIS (HARUS SAMA PERSIS DENGAN `index.html`)
Pertahankan estetika visual dan tata letak responsif `index.html`:
- **Tema & Identitas:** Sidebar navy gelap (`#0B1324`), aksen cyan Oxygen.id (`#0EA5E9` / `#38BDF8`), aksen emas (`#F59E0B` / `#FBBF24`), workspace terang (`#F4F7FB`), font Plus Jakarta Sans + Inter, **logo SVG geometris original ALFA WOLF SQUAD**, Chart.js untuk grafik, SheetJS untuk Excel.
- **Jangan gunakan `alert()` atau `confirm()` bawaan browser** — gunakan modal konfirmasi kustom dan toast notification.
- **Header global:** Judul halaman aktif, badge hijau dinamis `Update Terakhir SA: <tanggal jam WIB>`, avatar & role badge (`ADMIN` / `STAFF`), tombol logout. *(Di produksi, sembunyikan quick role-switcher demo kecuali `APP_ENV === 'local'`.)*
- **7 Menu Sidebar:**
  1. `1. Overview` — 5 Kartu KPI Funnel (`Total Lead Qiscus`, `Pipeline Aktif`, `Conversion PAID/ACTIVE`, `Non-Qualified`, `Loss & CEM`), 3 highlight sub-reason (`FAT Full`, `Call Again`, `Invalid Number`), 3 grafik Chart.js (Distribusi 11 Remarks, Funnel per Agent stacked, Tren Lead vs SA Harian).
  2. `2. Absensi Tim` — Info aturan jadwal Senin–Jumat `08:30–17:30`, Sabtu `08:30–15:00`, Minggu = Sabtu (`08:30–15:00`), tabel riwayat, modal ubah status khusus Admin.
  3. `3. Input Lead Qiscus` —
     - **Hapus total** kolom `Target Call`, `Paket` / `Paket Diminati`, dan `Area / Kecamatan`.
     - Pakai **4 baris form rapi sejajar (`h-[44px]`)**: (1) Nama Pelanggan, No. HP auto `628...`, Titik Koordinat + parser URL Maps; (2) **Alamat Lengkap** (lebar penuh, wajib); (3) **Remarks (11 Status Baku)** dengan default kosong `— Pilih Remarks —` (wajib), **Sub-Reason (Kontekstual)** dinamis, **Jadwal FU** kondisional (`COVER`, `NBP`, `THINKING` / label prioritas `Call Again`); (4) Catatan + tombol `Simpan Lead`.
     - Badge sumber read-only: `Sumber: Qiscus (Read-Only)`.
     - Tabel horizontal scroll (`overflow-x-auto`) dengan 1 kolom `Remarks` (badge warna baku + sub-reason di bawahnya), kolom `Alamat Lengkap` (`min-w-[260px]`, clamp 2 baris + tooltip penuh), kolom `Titik Koordinat` (Salin + buka Google Maps), modal Edit lengkap, dan Export CSV.
     - Filter independen: toggle `Filter per Bulan` vs `Rentang Tanggal`, filter Remarks, filter Sub-Reason (`FAT Full`, `Call Again`, `Invalid Number`), filter Staff (Admin only), dan kotak pencarian (nama, HP, alamat lengkap, koordinat, catatan).
  4. `4. Progres & Remarks` — 3 kartu bottleneck (`FAT Full`, `Call Again`, `Invalid Number`), matriks `12 Staff x 11 Remarks`, dan tabel Auto-Match `PAID`/`ACTIVE` vs `sales_active`.
  5. `5. SA & Komisi` — Filter basis tanggal (`Active Date`, `Paid Date`, `Create Date`), konfigurasi komisi dinamis per bulan, Lock/Kunci Periode, upload batch Excel/CSV upsert via SheetJS + preview + rollback `batch_id`, dan modal pratinjau/kirim Telegram `NoticeTelesalesBOT`.
  6. `6. Info Paket` — Katalog OxyLite editable (`OxyLite 50 Mbps` Rp 110.000, `OxyLite 75 Mbps` Rp 138.750, `OxyLite 100 Mbps` Rp 166.500) + kontak marketing resmi `Yovi Oxygen - 08179088885`. *(Hanya di Menu 6, jangan bocor ke kolom Menu 3.)*
  7. `7. S&K Area` — 7 kota target editable (`Ciamis`, `Banyuwangi`, `Demak`, `Indramayu`, `Jombang`, `Pekalongan`, `Nganjuk`).

#### Whitelist Resmi 11 Remarks Baku + Sub-Reason Kontekstual (WAJIB SAMA DI FRONTEND & BACKEND)
- `COVER` (Wajib koordinat | FU aktif): `Cek paket`, `Menunggu alamat/shareloc`, `Konfirmasi slot teknisi`, `Area UMKM/Corporate`
- `UNCOVERAGE` (Wajib koordinat): `Belum ada jaringan`, `Jarak non-standar`, `FAT Full`, `Closed Area (Suite/Partnership)`, `FAT tidak ditemukan`
- `NBP` (FU aktif): `Tidak diangkat`, `WA tidak dibalas`, `Drop call/dimatikan`
- `THINKING` (FU aktif): `Diskusi keluarga`, `Tunggu gajian/awal bulan`, `Izin pemilik kontrakan`, `Bandingkan harga`, `Sedang di luar kota`, `Call Again (jadwal ulang)`, `Menunggu dokumen/bayar`
- `PAID` (Wajib koordinat): `Menunggu jadwal teknisi`, `Menunggu survey/validasi`
- `ACTIVE` (Wajib koordinat): `Reguler`, `Tahunan (Yearly)`, `3 Monthly`, `Semesterly`
- `NOT INTEREST`: `Sudah pasang provider lain`, `Harga tinggi / cari 100rb-an`, `Tolak bayar di awal`, `Iseng/kepencet iklan`, `Kecewa layanan`, `Tidak merasa daftar`, `Invalid Number / Salah sambung`, `Tidak mau dihubungi (DNC)`
- `CANCEL`: `Batal sebelum bayar`, `Batal sebelum pasang`, `Gagal koordinasi teknisi`, `Double/Sleding`
- `REFUND`: `Gagal pasang (jarak/FAT)`, `Batal setelah bayar`, `Kendala teknis lokasi`
- `ALREADY ACTIVE`: `Pelanggan eksisting (info paket/bayar)`, `Pindah alamat`, `Request upgrade/downgrade`, `Double data`, `Aktif pakai data keluarga`
- `COMPLAINT` (Tandai indikator eskalasi **CEM**): `Internet mati`, `Loss merah`, `Speed tidak sesuai/lemot`, `Penanganan lama`, `Billing/tagihan`

---

### 6. STRUKTUR FILE, DEPLOY cPanel, `.cpanel.yml`, `.htaccess` & CRON JOBS
Siapkan seluruh artefak deploy khusus **cPanel**:

#### 6.1 Struktur Direktori di Server cPanel
- **Area Privat (DI LUAR `public_html` — tidak bisa diakses lewat browser):**
  - `/home/<USER_CPANEL>/alfa_wolf_private/config/secrets.php` (kredensial DB, `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID`, `APP_ENV=production`)
  - `/home/<USER_CPANEL>/alfa_wolf_private/uploads/` (opsional bila perlu arsip file upload)
  - `/home/<USER_CPANEL>/alfa_wolf_private/backups/` (hasil dump MySQL harian `.sql.gz`)
  - `/home/<USER_CPANEL>/alfa_wolf_private/cron/daily_telegram_recap.php`
  - `/home/<USER_CPANEL>/alfa_wolf_private/cron/backup_db.sh`
- **Area Publik (root domain `laporantelesalesoxygen.my.id`):**
  - `/home/<USER_CPANEL>/public_html/index.php` (entry dashboard ALFA WOLF SQUAD + routing aman ke fitur existing)
  - `/home/<USER_CPANEL>/public_html/api/*.php` (endpoint JSON API)
  - `/home/<USER_CPANEL>/public_html/assets/` (CSS/JS/SVG jika dipisah)
  - `/home/<USER_CPANEL>/public_html/.htaccess`

> **Bootstrap Config (`config/bootstrap.php`):** Cari config dari path luar `public_html` terlebih dahulu (`dirname($_SERVER['DOCUMENT_ROOT']) . '/alfa_wolf_private/config/secrets.php'` atau variabel env), dan fallback ke `config/secrets.local.php` hanya saat `localhost`/development.

#### 6.2 File `.cpanel.yml` (Untuk cPanel Git™ Version Control)
Buat `.cpanel.yml` di root repository yang aman saat dijalankan dari menu **cPanel → Git™ Version Control → Deploy HEAD Commit**:
- Set `DEPLOYPATH=/home/<USER_CPANEL>/public_html/` dan `PRIVATEPATH=/home/<USER_CPANEL>/alfa_wolf_private/`.
- Salin file aplikasi web (`public_html/` atau file publik root seperti `index.php`, `api/`, `assets/`, `.htaccess`) ke `$DEPLOYPATH` **tanpa menghapus/menimpa** `secrets.php`, `error_log`, atau folder existing cPanel seperti `.well-known/` dan `cgi-bin/`.
- Salin script `cron/` ke `$PRIVATEPATH/cron/` tanpa menimpa `$PRIVATEPATH/config/secrets.php`.
- Pastikan tidak menyalin `.git/`, `database/`, `.cpanel.yml`, `*.md`, atau `.env*` ke `public_html/`.

#### 6.3 Hardening `.htaccess` Khusus cPanel
Perbarui `.htaccess` di `public_html/` agar:
- Memaksa HTTPS (`RewriteRule` dengan pengecualian folder `.well-known/` untuk perpanjangan AutoSSL cPanel!).
- Memblokir akses HTTP (`403 Forbidden`) ke file sensitif: `.env`, `secrets*.php`, `.git`, `.cpanel.yml`, `composer.*`, `*.sql`, `*.md`, `*.log`, `error_log`, `*.xlsx`, `*.xls`, `*.csv`.
- Mematikan directory listing (`Options -Indexes`).
- Menambahkan header keamanan dasar (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`).
- Menetapkan header `Cache-Control: no-store` pada `/api/*` (jangan di-cache oleh Cloudflare/LiteSpeed Cache).
- Memastikan kompatibel dengan Apache maupun **LiteSpeed Web Server** (umum dipakai cPanel).

#### 6.4 Template Config, Backup & Cron Jobs cPanel
Siapkan:
- `config/secrets.php.example` & `.env.example` (daftar variabel: `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`, `APP_ENV`, `APP_URL`, `APP_TIMEZONE=Asia/Jakarta`, `TELEGRAM_BOT_TOKEN`, `TELEGRAM_CHAT_ID`, `PRIVATE_UPLOAD_DIR`).
- `cron/backup_db.sh` yang menggunakan file `~/.my.cnf` (mode `600`, tanpa menulis password di argumen command line!) untuk `mysqldump` terkompresi `.sql.gz` ke `/home/<USER_CPANEL>/alfa_wolf_private/backups/` dengan rotasi retensi 14 hari.
- `DEPLOY_CPANEL.md` berisi panduan langkah demi langkah:
  1. Cek versi PHP & ekstensi di **MultiPHP Manager** (`PHP 8.1/8.2/8.3`) dan **Select PHP Version** (`pdo_mysql`, `curl`, `mbstring`, `json`, `fileinfo`).
  2. Buat/backup database di **phpMyAdmin** lalu impor `database/migrations/001_alfa_wolf_unified.sql` & `seed_alfa_wolf.sql`.
  3. Buat folder `/home/<USER_CPANEL>/alfa_wolf_private/config/` di File Manager (di luar `public_html`) dan isi `secrets.php`.
  4. Hubungkan deploy lewat **cPanel Git™ Version Control** (opsi utama) **ATAU** fallback **GitHub Actions FTPS** (buat contoh `.github/workflows/deploy-cpanel-ftps.yml` menggunakan GitHub Secrets: `FTP_SERVER`, `FTP_USERNAME`, `FTP_PASSWORD`, `FTP_REMOTE_DIR`, `exclude` file sensitif) **ATAU** paket `.zip` bersih untuk upload File Manager.
  5. Pasang **Cron Jobs cPanel**:
     - Backup DB harian (`0 2 * * *`): `/bin/bash /home/<USER_CPANEL>/alfa_wolf_private/cron/backup_db.sh >/dev/null 2>&1`
     - Opsional Rekap Telegram harian (mis. `30 17 * * *`): `/usr/local/bin/php /home/<USER_CPANEL>/alfa_wolf_private/cron/daily_telegram_recap.php >/dev/null 2>&1`
  6. Prosedur **Rollback Cepat** (kembalikan commit di cPanel Git + restore `.sql.gz` via phpMyAdmin).

### 7. OUTPUT YANG HARUS KAMU LAPORKAN SETELAH INTEGRASI
Sebelum melakukan push, berikan ringkasan:
1. Daftar file yang dibuat/diubah dan kecocokannya dengan logika asli `index.php`.
2. Hasil syntax check PHP (`php -l`), uji kompatibilitas cPanel (tidak ada `shell_exec`, kompatibel MariaDB/MySQL, `.htaccess` tidak memblokir `.well-known/` AutoSSL), serta hasil uji end-to-end (login & auto-absensi Minggu=Sabtu, RBAC Admin vs Staff, input lead 11 remarks + wajib koordinat + alamat lengkap, export CSV tanpa Paket, upsert SA 2x dengan `order_id` sama tidak menduplikasi nilai, rollback `batch_id`, lock periode, dan preview `NoticeTelesalesBOT`).
3. Daftar command Git & target remote yang siap dieksekusi untuk **Push to All**.

---

## BAGIAN B — PROMPT FINAL: VERIFY & PUSH TO ALL (GIT + cPanel)

*(Jalankan prompt ini di Antigravity setelah Anda meninjau hasil integrasi dari Bagian A)*

Lakukan pengecekan akhir dan **Push to All** untuk integrasi ALFA WOLF SQUAD + `laporantelesalesoxygen.my.id` di hosting **cPanel**:
1. Jalankan pemeriksaan keamanan & kebersihan repo:
   - Pastikan `git status` dan `git diff --staged` tidak mengandung `.env`, `secrets.php`, `.my.cnf`, password/token asli, dump database produksi, `error_log`, atau file Excel mentah.
   - Pastikan seluruh file PHP lolos `php -l` dan tidak ada error console/JavaScript di frontend (termasuk modal, Chart.js, dan SheetJS).
   - Pastikan demo quick role-switcher nonaktif saat `APP_ENV=production`.
   - Verifikasi isi `.cpanel.yml` agar tidak menimpa `secrets.php`, `.well-known/`, `cgi-bin/`, atau menyalin file `.sql`/`.md`/`.git` ke `public_html/`.
   - Verifikasi `.htaccess` memiliki aturan `RewriteCond %{REQUEST_URI} !^/\.well-known/` agar AutoSSL cPanel tetap berjalan normal.
2. Buat commit yang rapi pada branch `feat/alfa-wolf-squad-unified` (misalnya: `feat: unify ALFA WOLF SQUAD command center for cPanel hosting`).
3. Tampilkan daftar seluruh `git remote -v` dan target deploy cPanel yang terkonfigurasi:
   - Remote Git utama (`origin`: GitHub / GitLab / Bitbucket)
   - Target deploy cPanel (pilih sesuai yang aktif: remote SSH `cpanel` untuk Git™ Version Control, workflow GitHub Actions FTPS, atau generate bundle `.zip` bersih untuk upload File Manager).
4. Setelah saya mengonfirmasi target mana saja yang diaktifkan:
   - Push branch ke seluruh Git remote yang terdaftar (tanpa `--force`).
   - Pastikan checklist backup database cPanel (phpMyAdmin / Backup Wizard) sudah dicentang sebelum merge ke branch utama/deploy produksi.
   - Berikan daftar langkah **Smoke Test Pasca-Deploy** di `https://laporantelesalesoxygen.my.id/`:
     - Pastikan `https://laporantelesalesoxygen.my.id/.env`, `/.git/config`, dan `/database/migrations/001_alfa_wolf_unified.sql` mengembalikan **`403` / `404`**.
     - Pastikan login Admin (`yovi`) dan salah satu Staff bekerja, absensi auto-record tercatat di DB, dan **no error** di menu **cPanel → Errors** / file `error_log`.
     - Pastikan halaman Input Lead Qiscus (11 Remarks + Alamat Lengkap + Koordinat), SA & Komisi, dan preview `NoticeTelesalesBOT` berjalan normal.