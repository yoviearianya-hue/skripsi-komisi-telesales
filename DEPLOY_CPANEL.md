# Panduan Deploy Produksi cPanel ArenHost — ALFA WOLF SQUAD + laporantelesalesoxygen.my.id

Dokumen ini menjelaskan langkah deploy terpadu antara portal existing `laporantelesalesoxygen.my.id` (11 Sales Leader, WO Monitoring, & PNG Export) dengan **Command Center ALFA WOLF SQUAD** (7 Menu, 12 Staff, Absensi WIB, Lead Qiscus, SA & Komisi PDO MySQL/MariaDB) pada hosting **ArenHost — Kasuari - ID (Paket Student)**.

## Profil Hosting ArenHost (Tanpa Kredensial Rahasia)
| Item | Nilai |
|---|---|
| Provider / Server | ArenHost — Kasuari - ID (`178.83.188.88`) |
| Paket | Student (shared hosting hemat RAM/CPU/disk) |
| Domain | `laporantelesalesoxygen.my.id` |
| Username cPanel | `laporant` |
| Path Publik | `/home/laporant/public_html/` |
| Path Privat | `/home/laporant/alfa_wolf_private/` |
| URL cPanel | `https://laporantelesalesoxygen.my.id:2083/` (fallback `https://178.83.188.88:2083/`) |
| FTP Hostname | `laporantelesalesoxygen.my.id` (fallback `178.83.188.88`) |
| Nameservers | `srv1.arenhost.com`, `srv2.arenhost.com` |

---

## 1. Amankan Akses cPanel Terlebih Dahulu
1. **Ganti password cPanel** melalui **Clientarea ArenHost** sebelum mengaktifkan deployment otomatis/FTPS.
2. Login ke cPanel lewat HTTPS di `https://laporantelesalesoxygen.my.id:2083/` (fallback `https://178.83.188.88:2083/` atau tombol **Login to cPanel** di Clientarea ArenHost).

---

## 2. Persiapan PHP & Ekstensi di cPanel
1. Buka **cPanel → Select PHP Version** / **MultiPHP Manager**: pastikan domain `laporantelesalesoxygen.my.id` memakai **PHP 8.1, 8.2, atau 8.3**.
2. Pastikan ekstensi berikut **aktif**:
   - `pdo_mysql`
   - `curl`
   - `mbstring`
   - `json`
   - `fileinfo`
   - `zip`
   - `openssl`
3. Pengaturan resource **hemat Paket Student** sudah diatur di `cpanel_src/.user.ini` (`upload_max_filesize = 32M`, `post_max_size = 32M`, `memory_limit = 256M`, `max_execution_time = 120`) — parsing Excel SA dilakukan di browser via SheetJS per chunk **200 baris** agar tidak melewati batas RAM/timeout.

---

## 3. Backup, Migrasi & Seed Database (phpMyAdmin cPanel)
1. **Wajib backup database existing** lewat **phpMyAdmin → Export** (atau **cPanel → Backup Wizard**) sebelum menjalankan migrasi.
2. Buka **cPanel → MySQL® Databases**, buat/catat database (contoh `laporant_alfawolf_db`), user (contoh `laporant_alfawolf_user`), dan password kuat.
3. Buka **phpMyAdmin → pilih database Anda → tab Import**:
   - Import `database/migrations/001_alfa_wolf_unified.sql` (idempotent `CREATE TABLE IF NOT EXISTS`, tidak menghapus tabel lama).
   - Import `database/seeds/seed_alfa_wolf.sql` (menanamkan akun `yovi` + 12 staff, config komisi Desember 2026, katalog OxyLite, dan 7 S&K Area tanpa menimpa data produksi).
4. **Catatan Password Awal Seed**:
   - Seluruh akun baru hasil seed memiliki `must_change_password = 1`, sehingga sistem memaksa ganti password saat login pertama di produksi.
   - Hash baru dapat dibuat via:
     ```bash
     php -r "echo password_hash('PasswordBaruKuatAnda', PASSWORD_BCRYPT) . PHP_EOL;"
     ```

---

## 4. Setup Area Privat di Luar `public_html`
Buka **cPanel → File Manager** (di `/home/laporant/`, **satu level di atas** `public_html/`):
1. Buat folder berikut:
   - `/home/laporant/alfa_wolf_private/config/`
   - `/home/laporant/alfa_wolf_private/cron/`
   - `/home/laporant/alfa_wolf_private/backups/`
   - `/home/laporant/alfa_wolf_private/logs/`
2. Salin isi `config/secrets.php.example` ke `/home/laporant/alfa_wolf_private/config/secrets.php` lalu isi kredensial produksi:
   - `APP_ENV` = `'production'`
   - `APP_URL` = `'https://laporantelesalesoxygen.my.id'`
   - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `TELEGRAM_BOT_TOKEN` & `TELEGRAM_CHAT_ID` (`NoticeTelesalesBOT`)
3. Buat file `/home/laporant/.my.cnf` dengan permission **`0600`** untuk script backup database (tanpa menaruh password di argumen CLI):
   ```ini
   [client]
   user=laporant_alfawolf_user
   password=PASSWORD_MYSQL_ANDA
   host=localhost
   ```

---

## 5. Deploy File Aplikasi ke `/home/laporant/public_html/`

### Opsi 1 — GitHub Actions FTPS (Direkomendasikan untuk Paket Student jika SSH/Git Terbatas)
1. Tambahkan GitHub Secrets (**Settings → Secrets and variables → Actions**):
   - `FTP_SERVER` = `laporantelesalesoxygen.my.id` (fallback IP: `178.83.188.88`)
   - `FTP_USERNAME` = `laporant`
   - `FTP_PASSWORD` = password cPanel/FTP terbaru Anda
   - `FTP_REMOTE_DIR` = `/public_html/`
2. Push ke `main` atau jalankan workflow `.github/workflows/deploy-cpanel-ftps.yml` secara manual (`workflow_dispatch`). File sensitif (`secrets*.php`, `.env*`, `database/**`, `cron/**`, `backups/**`, `uploads/**`, `*.sql`, `*.md`, `.cpanel.yml`, `.git*`, `.well-known/**`, `cgi-bin/**`, `error_log`) otomatis dikecualikan.

### Opsi 2 — cPanel Git™ Version Control (Jika Menu Tersedia di Paket Student)
1. File `.cpanel.yml` sudah diarahkan ke `/home/laporant/public_html/` dan `/home/laporant/alfa_wolf_private/`.
2. Di **cPanel → Git™ Version Control → Create**, clone repo ke `/home/laporant/repositories/skripsi-komisi-telesales`.
3. Buka **Manage → Pull or Deploy**, klik **Update from Remote**, lalu **Deploy HEAD Commit**.

### Opsi 3 — Upload Bundle `.zip` Bersih via File Manager (Manual Cepat)
1. Jalankan `python buat_paket_cpanel.py` di lokal untuk membuat `ALFA_WOLF_CPANEL_DEPLOY.zip` (hanya kode web bersih tanpa `secrets*.php`, `.env`, atau `uploads/`).
2. Upload & Extract di `/home/laporant/public_html/` lewat **cPanel → File Manager** (jangan hapus folder `uploads/`, `.well-known/`, atau `cgi-bin/` yang sudah ada).

---

## 6. Pasang Cron Jobs cPanel (Hemat Disk Paket Student)
Buka **cPanel → Cron Jobs** (bila `/usr/local/bin/php` berbeda di CloudLinux, ganti dengan `/opt/alt/php82/usr/bin/php` atau versi PHP aktif Anda):
1. **Backup Database Harian (02:00 WIB setiap hari, rotasi otomatis 7 hari):**
   - Cron: `0 2 * * *`
   - Command:
     ```bash
     /bin/bash /home/laporant/alfa_wolf_private/cron/backup_db.sh >/dev/null 2>&1
     ```
2. **Opsional — Rekap Harian Telegram NoticeTelesalesBOT (17:30 WIB):**
   - Cron: `30 17 * * *`
   - Command:
     ```bash
     /usr/local/bin/php /home/laporant/alfa_wolf_private/cron/daily_telegram_recap.php >/dev/null 2>&1
     ```

---

## 7. Smoke Test Pasca-Deploy & Rollback Cepat

### Smoke Test Pasca-Deploy
- Pastikan `https://laporantelesalesoxygen.my.id/.env`, `/.git/config`, `/config/secrets.php`, dan `/database/migrations/001_alfa_wolf_unified.sql` mengembalikan **HTTP `403` / `404`**.
- Pastikan path AutoSSL `/.well-known/` **tidak diblokir** oleh `.htaccess`.
- Login dengan akun Admin (`yovi` / `sa_yovi_2026`) dan salah satu Staff (`askih`) → cek auto-record absensi WIB (Minggu = Sabtu `08:30–15:00`), uji input Lead Qiscus (11 Remarks + Alamat Lengkap + Koordinat) & Export CSV tanpa kolom Paket, uji upload SA via SheetJS (chunk 200 baris), uji preview `NoticeTelesalesBOT`, dan pastikan **cPanel → Errors** / `error_log` bebas error PHP.

### Prosedur Rollback Cepat
1. **Rollback Kode:** Revert commit di GitHub lalu jalankan ulang workflow FTPS (atau rollback commit di cPanel Git™ Version Control / ekstrak backup `.zip` sebelumnya ke `/home/laporant/public_html/`).
2. **Rollback Database:** Ambil file `.sql.gz` terbaru (retensi 7 hari) dari `/home/laporant/alfa_wolf_private/backups/` dan import via **phpMyAdmin → Import** (atau gunakan fitur Rollback per `batch_id` langsung di Menu `5. SA & Komisi`).
