"""Generator Paket Web cPanel Terproteksi WAF & Firewall + ALFA WOLF SQUAD Unified
Domain Target: https://laporantelesalesoxygen.my.id

Menghasilkan & menyinkronkan paket siap-ekstrak untuk `public_html` dari `cpanel_src/`:
1. .htaccess                 (Hardened Apache/LiteSpeed WAF, Force HTTPS kecualikan .well-known/, blokir sensitif, no-store /api/*)
2. .user.ini                 (Limit upload 64MB, memory 768M, timeout 180s)
3. index.php + assets/       (Command Center ALFA WOLF SQUAD + Login RBAC Terpadu)
4. legacy_portal.php         (Portal 11 Leader, Rekap Harian Blm Produktif, Monitoring WO & PNG Super-HD)
5. engine.php                (Parser Excel .xlsx/.xls/.csv & Mesin Perhitungan SA/Komisi resmi)
6. config/, lib/, api/       (Bootstrap secrets di luar public_html, PDO MySQL/MariaDB, REST JSON API)
7. data_komisi.json & uploads/ (Dataset sinkron lokal — di-gitignore agar rahasia & data mentah aman)
8. ALFA_WOLF_CPANEL_DEPLOY.zip & PATCH_UPDATE_AMAN_TANPA_HAPUS_DATA.zip & UPLOAD_KE_CPANEL_PUBLIC_HTML.zip
"""

import json
import logging
import os
import shutil
import subprocess
import warnings
import zipfile

warnings.filterwarnings("ignore")
logging.disable(logging.WARNING)

import app as modul_app
import security_firewall as sf

FOLDER_PROYEK = os.path.dirname(os.path.abspath(__file__))
FOLDER_SRC = os.path.join(FOLDER_PROYEK, "cpanel_src")
FOLDER_CPANEL = os.path.join(FOLDER_PROYEK, "cpanel_public_html")
FOLDER_UPLOADS = os.path.join(FOLDER_CPANEL, "uploads")
PATH_ZIP = os.path.join(FOLDER_PROYEK, "UPLOAD_KE_CPANEL_PUBLIC_HTML.zip")
PATH_ZIP_CLEAN = os.path.join(FOLDER_PROYEK, "ALFA_WOLF_CPANEL_DEPLOY.zip")
PATH_ZIP_PATCH = os.path.join(FOLDER_PROYEK, "PATCH_UPDATE_AMAN_TANPA_HAPUS_DATA.zip")
PHP_PORTABLE = r"C:\Users\yovie\.gemini\antigravity\brain\0eb9316b-02ba-4f62-91bd-5e1e85424634\scratch\php\php.exe"


def _sync_cpanel_src_to_public() -> list[str]:
    """Menyalin seluruh source bersih dari `cpanel_src/` ke `cpanel_public_html/`."""
    copied_rel: list[str] = []
    for root, _, files in os.walk(FOLDER_SRC):
        for fname in files:
            if fname in ("secrets.php", "secrets.local.php", ".env"):
                continue
            src_abs = os.path.join(root, fname)
            rel = os.path.relpath(src_abs, FOLDER_SRC).replace("\\", "/")
            dst_abs = os.path.join(FOLDER_CPANEL, rel)
            os.makedirs(os.path.dirname(dst_abs), exist_ok=True)
            shutil.copy2(src_abs, dst_abs)
            copied_rel.append(rel)
    return sorted(copied_rel)


def buat_paket_cpanel() -> None:
    os.makedirs(FOLDER_CPANEL, exist_ok=True)
    os.makedirs(FOLDER_UPLOADS, exist_ok=True)

    # 1. Muat konfigurasi Super Admin & Roles lokal bila tersedia (untuk paket offline lengkap)
    cfg_sa = sf.muat_config_superadmin()
    cfg_roles = sf.muat_config_roles()

    # 2. Sinkronkan seluruh file web bersih dari cpanel_src/ ke cpanel_public_html/
    code_files_rel = _sync_cpanel_src_to_public()

    # 3. Proteksi ketat direktori uploads/ dengan .htaccess (anti-index + anti-eksekusi script PHP/CGI)
    htaccess_uploads = """Options -Indexes -ExecCGI
<FilesMatch "\\.(php[0-9]?|phtml|phar|cgi|pl|py|sh|exe|bat|json|log|sql|xlsx|xls|csv)$">
    <IfModule mod_authz_core.c>
        Require all denied
    </IfModule>
    <IfModule !mod_authz_core.c>
        Order allow,deny
        Deny from all
    </IfModule>
</FilesMatch>
<IfModule mod_authz_core.c>
    Require all denied
</IfModule>
<IfModule !mod_authz_core.c>
    Order allow,deny
    Deny from all
</IfModule>
"""
    with open(os.path.join(FOLDER_UPLOADS, ".htaccess"), "w", encoding="utf-8") as f:
        f.write(htaccess_uploads)

    # 4. Salin store & hitung data default lokal jika file sumber lokal tersedia
    src_target = os.path.join(FOLDER_PROYEK, "TARGET PER MONTH.xlsx")
    if os.path.isfile(src_target):
        shutil.copy2(src_target, os.path.join(FOLDER_UPLOADS, "target_active.xlsx"))
        shutil.copy2(src_target, os.path.join(FOLDER_UPLOADS, "default_target.xlsx"))

    if cfg_sa:
        with open(os.path.join(FOLDER_UPLOADS, "superadmin_store.json"), "w", encoding="utf-8") as f:
            json.dump(cfg_sa, f, ensure_ascii=False, indent=2)
    if cfg_roles:
        with open(os.path.join(FOLDER_UPLOADS, "roles_store.json"), "w", encoding="utf-8") as f:
            json.dump(cfg_roles, f, ensure_ascii=False, indent=2)

    path_engine_dst = os.path.join(FOLDER_CPANEL, "engine.php")
    if os.path.isfile(src_target) and os.path.isfile(PHP_PORTABLE):
        hari_def = int(modul_app.hari_berjalan_int)
        bln_lalu_def = int(modul_app.bulan_lalu_int)
        bln_ini_def = int(modul_app.bulan_ini_int)
        tahun_def = int(modul_app.tahun_int)
        tot_hari_def = int(modul_app.total_hari_int)
        rasio_def = float(modul_app.rasio_paid_float)
        sheet_def = str(modul_app.nama_sheet_target)

        pool_path = os.path.join(FOLDER_UPLOADS, "prospect_pool.json.gz").replace("\\", "/")
        def_pool_path = os.path.join(FOLDER_UPLOADS, "default_prospect_pool.json.gz").replace("\\", "/")
        path_json = os.path.join(FOLDER_CPANEL, "data_komisi.json").replace("\\", "/")
        def_json_path = os.path.join(FOLDER_UPLOADS, "default_data_komisi.json").replace("\\", "/")
        proy_slash = FOLDER_PROYEK.replace("\\", "/")

        php_build_script = (
            f"define('APP_BOOT', true); "
            f"require '{path_engine_dst.replace(chr(92), '/')}'; "
            f"$res = proses_data(["
            f"'target_path' => '{proy_slash}/TARGET PER MONTH.xlsx', "
            f"'sheet' => " + json.dumps(sheet_def) + ", "
            f"'prospects' => ["
            f"['path' => '{proy_slash}/list_prospect September.xlsx', 'name' => 'list_prospect September.xlsx'], "
            f"['path' => '{proy_slash}/list_prospect Oktober.xlsx', 'name' => 'list_prospect Oktober.xlsx'], "
            f"['path' => '{proy_slash}/list_prospect November.xls', 'name' => 'list_prospect November.xls'], "
            f"['path' => '{proy_slash}/list_prospect Desember.xls', 'name' => 'list_prospect Desember.xls']"
            f"], "
            f"'sync_bulan_dari_sheet' => true, "
            f"'bulan_lalu' => {bln_lalu_def}, 'bulan_ini' => {bln_ini_def}, 'tahun' => {tahun_def}, "
            f"'total_hari' => {tot_hari_def}, 'hari_berjalan' => {hari_def}, 'hari_harian' => {hari_def}, 'hari_wo' => {hari_def}, "
            f"'rasio_paid' => {rasio_def}, "
            f"'simpan_pool_path' => '{pool_path}'"
            f"]); "
            f"$res['bot_token_default'] = getenv('TELEGRAM_BOT_TOKEN') ?: ''; "
            f"$res['sumber']['updated_at'] = date('Y-m-d H:i:s'); "
            f"$res['sumber']['updated_by'] = 'Paket Server Terbaru'; "
            f"file_put_contents('{path_json}', json_encode($res, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE)); "
            f"copy('{path_json}', '{def_json_path}'); "
            f"copy('{pool_path}', '{def_pool_path}');"
        )
        subprocess.run([PHP_PORTABLE, "-r", php_build_script], check=True)

    # 5. Buat bundle ZIP bersih (tanpa secrets/uploads) untuk cPanel File Manager / Patch Aman
    with zipfile.ZipFile(PATH_ZIP_CLEAN, "w", zipfile.ZIP_DEFLATED) as zc:
        for rel in code_files_rel:
            abs_p = os.path.join(FOLDER_CPANEL, rel)
            if os.path.isfile(abs_p):
                zc.write(abs_p, arcname=rel)

    with zipfile.ZipFile(PATH_ZIP_PATCH, "w", zipfile.ZIP_DEFLATED) as zp:
        for rel in code_files_rel:
            abs_p = os.path.join(FOLDER_CPANEL, rel)
            if os.path.isfile(abs_p):
                zp.write(abs_p, arcname=rel)

    # 6. Buat bundle penuh lokal (termasuk dataset default)
    with zipfile.ZipFile(PATH_ZIP, "w", zipfile.ZIP_DEFLATED) as zf:
        for root, _, files in os.walk(FOLDER_CPANEL):
            for file in files:
                if file.startswith(("tmp_prospect_", "tmp_target_", "tmp_sync_")) or file in (".waf_ratelimit.json", "security_audit.log", "secrets.php", "secrets.local.php"):
                    continue
                abs_p = os.path.join(root, file)
                rel_p = os.path.relpath(abs_p, FOLDER_CPANEL).replace("\\", "/")
                if ".sessions/" in rel_p or rel_p.startswith("uploads/.sessions"):
                    continue
                if rel_p == "legacy_portal.php" and cfg_sa:
                    with open(abs_p, "r", encoding="utf-8") as rf:
                        txt_lp = rf.read()
                    txt_lp = (
                        txt_lp.replace("__SA_USER__", str(cfg_sa["username"]))
                        .replace("__SA_SALT__", str(cfg_sa["salt"]))
                        .replace("__SA_ITER__", str(int(cfg_sa["iterations"])))
                        .replace("__SA_HASH__", str(cfg_sa["hash"]))
                    )
                    zf.writestr(rel_p, txt_lp.encode("utf-8"))
                    continue
                zf.write(abs_p, arcname=rel_p)

    print("✅ Paket cPanel Terpadu ALFA WOLF SQUAD + laporantelesalesoxygen.my.id berhasil dibuat!")
    print(f"   - File web tersinkron : {len(code_files_rel)} file")
    print(f"   - ZIP BERSIH (Kode)   : {PATH_ZIP_CLEAN} ({round(os.path.getsize(PATH_ZIP_CLEAN)/1024, 1)} KB)")
    print(f"   - PATCH AMAN (Kode)   : {PATH_ZIP_PATCH} ({round(os.path.getsize(PATH_ZIP_PATCH)/1024, 1)} KB)")
    print(f"   - ZIP Lengkap Lokal   : {PATH_ZIP} ({round(os.path.getsize(PATH_ZIP)/1024, 1)} KB)")


if __name__ == "__main__":
    buat_paket_cpanel()
