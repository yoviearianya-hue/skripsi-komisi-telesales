# Panduan Deploy Produksi cPanel — ALFA WOLF SQUAD + laporantelesalesoxygen.my.id

Dokumen ini menjelaskan langkah deploy terpadu antara portal existing `laporantelesalesoxygen.my.id` (11 Sales Leader, WO Monitoring, & PNG Export) dengan **Command Center ALFA WOLF SQUAD** (7 Menu, 12 Staff, Absensi WIB, Lead Qiscus, SA & Komisi PDO MySQL/MariaDB).

---

## 1. Persiapan PHP & Ekstensi di cPanel
1. Buka **cPanel → MultiPHP Manager**: pastikan domain `laporantelesalesoxygen.my.id` memakai **PHP 8.1, 8.2, atau 8.3**.
2. Buka **cPanel → Select PHP Version → Extensions**: pastikan ekstensi berikut **aktif**:
   - `pdo_mysql`
   - `curl`
   - `mbstring`
   - `json`
   - `fileinfo`
   - `zip`
   - `openssl`

---

## 2. Migrasi & Seed Database (phpMyAdmin cPanel)
1. Buat database baru atau gunakan database existing di **cPanel → MySQL® Databases** dan catat `DB_NAME`, `DB_USER`, dan `DB_PASS`.
2. **Backup dulu database existing** lewat tab **Export** di phpMyAdmin sebelum menjalankan migrasi.
3. Buka **phpMyAdmin → pilih database Anda → tab Import**:
   - Import `database/migrations/001_alfa_wolf_unified.sql` (idempotent `CREATE TABLE IF NOT EXISTS`, tidak menyentuh/menghapus tabel existing).
   - Import `database/seeds/seed_alfa_wolf.sql` (menanamkan akun `yovi` + 12 staff, config komisi Desember 2026, katalog OxyLite, dan 7 S&K Area).
4. **Catatan Password Awal Seed**:
   - Seluruh akun hasil seed memakai flag `must_change_password = 1`, sehingga sistem memaksa ganti password saat login pertama.
   - Disarankan sebelum/sesudah import, perbarui hash password atau ganti password langsung setelah login pertama memakai modal **Ganti Password**.
   - Untuk menghasilkan hash BCrypt baru di terminal server:
     ```bash
     php -r "echo password_hash('PasswordBaruKuatAnda', PASSWORD_BCRYPT) . PHP_EOL;"
     ```

---

## 3. Setup Area Privat & Rahasia di Luar `public_html`
Buka **cPanel → File Manager** (di root home `/home/<USER_CPANEL>/`, **sejajar** dengan `public_html/`, **BUKAN** di dalam `public_html/`):
1. Buat struktur folder:
   - `/home/<USER_CPANEL>/alfa_wolf_private/config/`
   - `/home/<USER_CPANEL>/alfa_wolf_private/cron/`
   - `/home/<USER_CPANEL>/alfa_wolf_private/backups/`
   - `/home/<USER_CPANEL>/alfa_wolf_private/uploads/`
   - `/home/<USER_CPANEL>/alfa_wolf_private/logs/`
2. Salin isi `config/secrets.php.example` ke `/home/<USER_CPANEL>/alfa_wolf_private/config/secrets.php` lalu isi kredensial produksi:
   - `APP_ENV` = `'production'`
   - `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS`
   - `TELEGRAM_BOT_TOKEN` dan `TELEGRAM_CHAT_ID` untuk `NoticeTelesalesBOT`
   - Ganti `<USER_CPANEL>` dengan username cPanel asli Anda.
3. Buat file `/home/<USER_CPANEL>/.my.cnf` dengan permission **`0600`** untuk script backup database (tanpa menaruh password di argumen CLI):
   ```ini
   [client]
   user=NAMA_USER_MYSQL
   password=PASSWORD_MYSQL_ANDA
   host=localhost
   ```

---

## 4. Deploy File Aplikasi ke `public_html/` (Pilih Salah Satu Cara)

### Opsi A — cPanel Git™ Version Control (Direkomendasikan)
1. Pastikan file `.cpanel.yml` sudah disesuaikan bagian `<USER_CPANEL>` dengan username cPanel Anda.
2. Di **cPanel → Git™ Version Control → Create**, clone repository Git Anda ke `/home/<USER_CPANEL>/repositories/skripsi-komisi-telesales`.
3. Buka tab **Manage → Pull or Deploy**, klik **Update from Remote**, lalu klik **Deploy HEAD Commit**.
   - Script `.cpanel.yml` otomatis menyalin `cpanel_src/*` ke `public_html/` dan `cron/*` ke `alfa_wolf_private/cron/` **tanpa menimpa** `secrets.php`, `.well-known/`, `cgi-bin/`, `error_log`, atau `uploads/`.

### Opsi B — GitHub Actions FTPS Otomatis
1. Tambahkan Secrets di GitHub Repository (**Settings → Secrets and variables → Actions**):
   - `FTP_SERVER` (mis. `ftp.laporantelesalesoxygen.my.id`)
   - `FTP_USERNAME` (akun FTP cPanel)
   - `FTP_PASSWORD`
   - `FTP_REMOTE_DIR` (`/public_html/`)
2. Push ke `main` atau jalankan workflow `.github/workflows/deploy-cpanel-ftps.yml` secara manual (`workflow_dispatch`).

### Opsi C — Upload Bundle `.zip` Bersih via File Manager
1. Jalankan `python buat_paket_cpanel.py` di lokal untuk menghasilkan `ALFA_WOLF_CPANEL_DEPLOY.zip` (berisi kode web bersih tanpa secrets/uploads) atau `PATCH_UPDATE_AMAN_TANPA_HAPUS_DATA.zip`.
2. Upload & Extract langsung di `/home/<USER_CPANEL>/public_html/` melalui **cPanel → File Manager** (jangan hapus folder `uploads/`, `.well-known/`, atau `cgi-bin/` yang sudah ada).

---

## 5. Pasang Cron Jobs cPanel
Buka **cPanel → Cron Jobs** dan tambahkan:
1. **Backup Database Harian (02:00 WIB setiap hari, retensi 14 hari):**
   - Cron: `0 2 * * *`
   - Command:
     ```bash
     /bin/bash /home/<USER_CPANEL>/alfa_wolf_private/cron/backup_db.sh >/dev/null 2>&1
     ```
2. **Opsional — Rekap Harian Telegram NoticeTelesalesBOT (17:30 WIB setiap hari):**
   - Cron: `30 17 * * *`
   - Command:
     ```bash
     /usr/local/bin/php /home/<USER_CPANEL>/alfa_wolf_private/cron/daily_telegram_recap.php >/dev/null 2>&1
     ```

---

## 6. Smoke Test & Prosedur Rollback Cepat

### Smoke Test Pasca-Deploy
- Buka `https://laporantelesalesoxygen.my.id/.env`, `/.git/config`, `/config/secrets.php`, dan `/database/migrations/001_alfa_wolf_unified.sql` → pastikan mengembalikan **HTTP `403` / `404`**.
- Pastikan URL AutoSSL `/.well-known/` **tidak diblokir** oleh `.htaccess`.
- Login dengan akun Admin (`yovi` atau `sa_yovi_2026`) dan salah satu Staff (`askih`) → cek auto-record absensi di Menu `2. Absensi Tim`, uji input Lead Qiscus + Export CSV (tanpa kolom Paket), uji upload SA via SheetJS, dan cek **cPanel → Errors** / `error_log` bebas error PHP.

### Prosedur Rollback Cepat
1. **Rollback Kode:** Di cPanel Git™ Version Control, checkout commit sebelumnya lalu klik **Deploy HEAD Commit** (atau extract backup `.zip` kode sebelumnya ke `public_html/`).
2. **Rollback Database:** Ambil file `.sql.gz` terbaru dari `/home/<USER_CPANEL>/alfa_wolf_private/backups/` dan import melalui **phpMyAdmin → Import** (atau rollback per `batch_id` langsung di Menu `5. SA & Komisi`).
