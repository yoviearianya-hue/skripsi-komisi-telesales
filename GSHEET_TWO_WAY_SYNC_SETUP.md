# Panduan Private Google Sheet Sync (Tanpa Buka Link Publik)

Aplikasi **ALPHA WOLF SQUAD** (`laporantelesalesoxygen.my.id`) kini mendukung **Private Bridge** melalui Google Apps Script. Dengan cara ini, **kedua spreadsheet tetap 100% `Dibatasi (Private)`** — tidak ada siapa pun yang bisa membuka lewat link umum, **namun aplikasi Anda tetap bisa membaca dan menyinkronkan data per staff/agent dengan 1 klik**.

## Daftar Spreadsheet Private yang Sudah Terdaftar di Whitelist
1. **Master Input Lead Qiscus + Rekap Remarks 1 Bulan (`gid=972519136`):**
   `https://docs.google.com/spreadsheets/d/1-j9gP-S0OozbFO7LgRgcyb_GEuj670MKWvYgyX3XmIM/edit?gid=972519136#gid=972519136`
2. **DATA_RAPIH_WA_ADS_KANTOR (`gid=2007179006`):**
   `https://docs.google.com/spreadsheets/d/102cJ8iQZDEkAkbmfW6nPG8IWpYtPOPpLCjVMspLQd-Y/edit?gid=2007179006#gid=2007179006`

*(Keduanya cukup dipasangi **1 Apps Script saja** di spreadsheet utama `1-j9gP-...`, karena script berjalan atas nama akun pemilik `yoviearian.ya@gmail.com` dan membaca kedua spreadsheet via whitelist `DEFAULT_ALLOWED_SHEET_IDS`.)*

---

## Langkah Setup Sekali Saja (~5 Menit)

### 1. Kunci Kedua Google Sheet ke `Dibatasi`
Di masing-masing spreadsheet (`1-j9gP-...` dan `102cJ8i...`):
- Klik **Bagikan → Akses umum → pilih `Dibatasi` (Restricted)**.
- Hanya akun pemilik (atau email staff tertentu yang Anda undang secara eksplisit) yang bisa membuka file.

### 2. Tempel Script ke Spreadsheet Utama (`1-j9gP-...`)
1. Buka `https://docs.google.com/spreadsheets/d/1-j9gP-S0OozbFO7LgRgcyb_GEuj670MKWvYgyX3XmIM/edit`
2. Klik menu **Ekstensi → Apps Script**.
3. Hapus kode bawaan di `Code.gs`, lalu tempel seluruh isi file [`integrations/google_apps_script/alfa_wolf_two_way_sync.gs`](integrations/google_apps_script/alfa_wolf_two_way_sync.gs).
4. Klik **Simpan** (`Ctrl+S`).

### 3. Isi Script Properties (Token Rahasia Bersama)
1. Buat string acak minimal 32 karakter (contoh: lewat password generator — **jangan dikirim ke chat atau Git**).
2. Di editor Apps Script, klik **Setelan Project (⚙️) → Properti skrip (Script Properties)** → tambahkan:
   - `ALFA_API_URL` = `https://laporantelesalesoxygen.my.id/api/gsheet_webhook.php`
   - `ALFA_SYNC_SECRET` = `<secret acak Anda>`
   - *(Opsional bila nanti ada spreadsheet ke-3)* `ALFA_ALLOWED_SHEET_IDS` = `<ID spreadsheet tambahan, pisah koma>`

### 4. Deploy Web App (Tetap Aman Meski Sheet Private!)
1. Klik **Terapkan (Deploy) → Deployment baru → Aplikasi web (Web app)**.
2. **Jalankan sebagai (Execute as):** `Saya (Me)` *(penting! agar script punya hak pemilik membaca sheet yang `Dibatasi`)*.
3. **Yang memiliki akses:** `Siapa saja (Anyone)` *(agar server cPanel bisa menghubungi endpoint Apps Script; **tanpa `ALFA_SYNC_SECRET` yang cocok, Web App menolak semua request** dan tidak mengembalikan data apa pun!)*.
4. Klik **Terapkan**, izinkan akses Google Sheets (ketika diminta otorisasi, ini memberi izin ke akun Anda sendiri — bukan publik), lalu salin **URL Web App** (`https://script.google.com/macros/s/.../exec`).

### 5. Pasang URL & Secret di cPanel (`secrets.php`)
Buka **File Manager cPanel → `/home/laporant/alfa_wolf_private/config/secrets.php`**, tambahkan 2 baris berikut ke dalam `return [...]`:
```php
'GSHEET_WEBHOOK_URL'    => 'https://script.google.com/macros/s/.../exec',
'GSHEET_WEBHOOK_SECRET' => '<secret acak yang SAMA PERSIS dengan ALFA_SYNC_SECRET>',
```
Simpan file (**Save Changes**).

### 6. Uji Koneksi & Trigger Real-Time
1. Muat ulang Google Sheet utama (`1-j9gP-...`) → muncul menu **`ALPHA WOLF SYNC`**.
2. Klik **`1. Test Koneksi ke Server`** → pastikan muncul **`TERHUBUNG`**.
3. Klik **`5. Cek Akses Sheet Private WA Ads`** → pastikan muncul **`OK:`** untuk **kedua** spreadsheet (`1-j9gP-...` dan `102cJ8i...`).
4. *(Opsional untuk auto-push edit real-time dari Sheet → Aplikasi)*: Di editor Apps Script, klik **Pemicu (Triggers / ikon jam) → Tambahkan Pemicu**: Fungsi `onEditHandler`, Sumber acara **Dari spreadsheet**, Jenis acara **Saat diedit (On edit)**.
5. Buka kembali aplikasi `laporantelesalesoxygen.my.id`:
   - Di **Menu `3. Input Lead Data` → `Sync GSheet / Import Excel`**, status otomatis berubah hijau: **`Private Bridge & Sync 2-Arah AKTIF`**.
   - Di **Menu `4. Progres & Remarks`**, tombol **`Sync Rekap Remarks`** bisa menarik tab **`Qiscus (gid=972519136)`** dan **`WA Ads Kantor (gid=2007179006)`** meskipun kedua file **`Dibatasi`**.

---

## Opsi Alternatif (Jika Tidak Ingin Memakai Apps Script)
Anda juga dapat memakai **Google Cloud Service Account + Google Sheets API v4** (membuat project Google Cloud, mengaktifkan Sheets API, membuat Service Account JSON key, membagikan kedua Sheet hanya ke email `...@...iam.gserviceaccount.com`, lalu menyimpan file key di `/home/laporant/alfa_wolf_private/config/google_sa.json`). Namun **Private Apps Script Bridge** di atas jauh lebih cepat (~5 menit), tidak butuh Google Cloud Console, tidak perlu menyimpan file private key `.json` di server, dan langsung sekaligus mengaktifkan sync 2-arah.

## Catatan Keamanan
- Jangan pernah menaruh `GSHEET_WEBHOOK_URL`, `GSHEET_WEBHOOK_SECRET`, atau key JSON di Git, JavaScript frontend, maupun chat.
- Validasi menggunakan `hash_equals()` (PHP) dan constant-time XOR (`timingSafeEq_`) di Apps Script, ditambah whitelist `DEFAULT_ALLOWED_SHEET_IDS` sehingga endpoint hanya bisa mengakses spreadsheet yang Anda izinkan.
- **RBAC tetap ketat:** di aplikasi, **Admin** melihat semua staff + total tim; **Staff** hanya melihat data miliknya sendiri.
