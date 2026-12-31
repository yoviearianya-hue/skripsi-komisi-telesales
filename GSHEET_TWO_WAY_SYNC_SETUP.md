# Panduan Aktivasi Sync 2-Arah (System ↔ Google Sheet)

Aplikasi **ALFA WOLF SQUAD** (`laporantelesalesoxygen.my.id`) sudah dilengkapi arsitektur sinkronisasi 2-arah tanpa Composer dan ringan untuk cPanel ArenHost **Paket Student**:
- **Google Sheet → System:**
  1. **Tarik manual / harian** via **Menu `3. Input Lead Data` → `Sync GSheet / Import Excel` → `Sync Semua Staff Aktif (11)`** *(sudah aktif sekarang)*
  2. **Otomatis saat staff mengedit baris di Google Sheet** via Google Apps Script `onEditHandler` → `POST /api/gsheet_webhook.php`
- **System → Google Sheet:**
  1. **Otomatis** setiap kali ada `Simpan`, `Edit`, `Sudah TMS`, atau `Hapus` di **Menu `3. Input Lead Data`** (non-blocking timeout 6 detik)
  2. **Manual massal** via tombol **`Push Sistem → GSheet`** di modal Sync

## Langkah Setup (Sekali Saja, ~5 Menit)

### 1. Tempel Script ke Google Sheet
1. Buka Google Sheet: `https://docs.google.com/spreadsheets/d/1-j9gP-S0OozbFO7LgRgcyb_GEuj670MKWvYgyX3XmIM/edit`
2. Klik menu **Ekstensi → Apps Script**.
3. Hapus kode bawaan di `Code.gs`, lalu tempel seluruh isi file [`integrations/google_apps_script/alfa_wolf_two_way_sync.gs`](integrations/google_apps_script/alfa_wolf_two_way_sync.gs).
4. Klik **Simpan** (Ctrl+S).

### 2. Isi Script Properties (Rahasia Shared Token)
1. Buat string acak minimal 24 karakter (jangan dibagikan ke chat/Git).
2. Di editor Apps Script, klik ikon **Setelan Project (⚙️)** → gulir ke **Properti skrip (Script Properties)** → tambahkan 2 properti:
   - `ALFA_API_URL` = `https://laporantelesalesoxygen.my.id/api/gsheet_webhook.php`
   - `ALFA_SYNC_SECRET` = `<secret acak Anda>`

### 3. Deploy Web App
1. Klik **Terapkan (Deploy) → Deployment baru**.
2. Jenis: **Aplikasi web (Web app)**.
3. **Jalankan sebagai:** `Saya (Me)` | **Yang memiliki akses:** `Siapa saja (Anyone)`.
4. Klik **Terapkan**, izinkan akses, lalu salin **URL Web App** (`https://script.google.com/macros/s/.../exec`).

### 4. Pasang di `/home/laporant/alfa_wolf_private/config/secrets.php`
Tambahkan 2 baris ini ke dalam array `return [...]` di **File Manager cPanel → `/home/laporant/alfa_wolf_private/config/secrets.php`**:
```php
'GSHEET_WEBHOOK_URL'    => 'https://script.google.com/macros/s/.../exec',
'GSHEET_WEBHOOK_SECRET' => '<secret acak yang SAMA PERSIS dengan ALFA_SYNC_SECRET>',
```

### 5. Aktifkan Trigger Otomatis & Rapikan Typo Tahun di Sheet
1. Di editor Apps Script, klik ikon **Pemicu (Triggers / jam)** → **Tambahkan Pemicu**:
   - Fungsi: `onEditHandler`
   - Sumber acara: **Dari spreadsheet**
   - Jenis acara: **Saat diedit (On edit)**
2. Muat ulang Google Sheet → akan muncul menu **`ALFA WOLF SYNC`** di bar atas:
   - Klik **`1. Test Koneksi ke Server`** → pastikan muncul **`TERHUBUNG`**.
   - Klik **`4. Perbaiki Typo Tahun (0206/1026/2027-07-27 -> 2026)`** untuk merapikan langsung 15 baris typo tahun di Google Sheet (`Dwi Afiriyani` row `1133`, `Anisa Rahmawati` rows `1016–1022` & `2222–2228`).

## Catatan Keamanan
- Jangan pernah menulis `GSHEET_WEBHOOK_URL` atau `GSHEET_WEBHOOK_SECRET` ke dalam Git, JavaScript frontend, atau chat.
- Script menggunakan `hash_equals()` di PHP dan XOR constant-time check di Apps Script; `onEditHandler` tidak memicu *infinite loop* saat server menulis balik lewat `doPost()`.
