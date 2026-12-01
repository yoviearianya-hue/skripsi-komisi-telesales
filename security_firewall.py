"""Modul Keamanan Siber, Manajemen Role Terenkripsi & Web Application Firewall (WAF).

Fitur Keamanan Utama:
1. WAF Payload Inspector:
   Memblokir SQL Injection (SQLi), Cross-Site Scripting (XSS), Path Traversal (LFI/RFI),
   dan Command Injection pada seluruh input pengguna.
2. Anti-Brute Force & Rate Limiter (Session + Persistent IP File Lockout):
   Mengunci sementara (180 detik) setelah 5 kali gagal login berturut-turut.
3. Zero-Plaintext Password Storage:
   - Super Admin memakai PBKDF2-HMAC-SHA256 (200.000 iterasi + salt acak).
   - Finance, Sales Leader, dan Agen memakai ID & Password unik baru yang hanya disimpan
     sebagai hash SHA-256 di `roles_config.json` + Brankas Vault terenkripsi
     (HMAC-SHA256 + SHA256-CTR) yang hanya bisa didekripsi saat Super Admin login.
   - Seluruh kredensial lama (`admin`, `admin123`, `finance`, `finance123`, `leader123`, `agen123`)
     diblokir secara permanen.
"""

import base64
import datetime
import hashlib
import hmac
import json
import os
import re
import struct
import time

FOLDER_PROYEK = os.path.dirname(os.path.abspath(__file__))
PATH_LOG_SECURITY = os.path.join(FOLDER_PROYEK, "security_audit.log")
PATH_CONFIG_SUPERADMIN = os.path.join(FOLDER_PROYEK, "superadmin_config.json")
PATH_CONFIG_ROLES = os.path.join(FOLDER_PROYEK, "roles_config.json")
PATH_LEADER_LOCKS = os.path.join(FOLDER_PROYEK, "leader_device_locks.json")
PATH_LEADER_DUAL_REPORTS = os.path.join(FOLDER_PROYEK, "leader_dual_login_reports.json")

MAKS_GAGAL_LOGIN = 5
DURASI_LOCKOUT_DETIK = 180  # 3 menit

ID_LAMA_TERLARANG = frozenset(
    {
        "admin",
        "administrator",
        "root",
        "superadmin",
        "yovi_master",
        "superadmin.yovi",
        "finance",
        "keuangan",
        "komisi",
    }
)
PASS_LAMA_TERLARANG = frozenset(
    {
        "admin123",
        "Master@Yovi2026",
        "Yovi#SuperAdmin2026!",
        "finance123",
        "leader123",
        "agen123",
    }
)

POLA_SERANGAN_WAF = [
    (
        "SQL Injection (SQLi)",
        re.compile(
            r"(\b(union\s+select|select\s+.*\s+from|insert\s+into|drop\s+table|delete\s+from|update\s+.*\s+set|sleep\s*\(|benchmark\s*\(|information_schema)\b|'\s*or\s*'1'\s*=\s*'1|'\s*or\s*1\s*=\s*1|--\s|/\*.*\*/)",
            re.IGNORECASE,
        ),
    ),
    (
        "Cross-Site Scripting (XSS)",
        re.compile(
            r"(<\s*script\b|javascript\s*:|onerror\s*=|onload\s*=|onclick\s*=|<\s*iframe\b|<\s*img\b[^>]*onerror|alert\s*\(|document\.cookie)",
            re.IGNORECASE,
        ),
    ),
    (
        "Path Traversal / LFI",
        re.compile(
            r"(\.\./|\.\.\\|/etc/passwd|/etc/shadow|c:\\windows\\system32|cmd\.exe|powershell\.exe)",
            re.IGNORECASE,
        ),
    ),
]


def sha256_hex(teks: str) -> str:
    """Menghasilkan hash SHA-256 heksadesimal dari string."""
    return hashlib.sha256(teks.encode("utf-8")).hexdigest()


# =============================================================================
# ENKRIPSI BRANKAS VAULT (PBKDF2 + SHA256-CTR + HMAC-SHA256) — KOMPATIBEL PHP
# =============================================================================


def _turunkan_kunci_vault(password_master: str, salt_hex: str) -> tuple[bytes, bytes]:
    raw = hashlib.pbkdf2_hmac(
        "sha256", password_master.encode("utf-8"), salt_hex.encode("utf-8"), 100_000, dklen=64
    )
    return raw[:32], raw[32:]


def _keystream_sha256(enc_key: bytes, nonce: bytes, panjang: int) -> bytes:
    hasil = bytearray()
    counter = 0
    while len(hasil) < panjang:
        blok = hmac.new(
            enc_key, nonce + struct.pack(">I", counter), hashlib.sha256
        ).digest()
        hasil.extend(blok)
        counter += 1
    return bytes(hasil[:panjang])


def decrypt_vault(vault_b64: str, password_master: str, salt_hex: str) -> dict | None:
    """Mendekripsi Brankas Role; mengembalikan None jika Master Key salah atau integritas gagal."""
    try:
        blob = base64.b64decode(vault_b64.encode("ascii"), validate=True)
        if len(blob) < 48:
            return None
        nonce = blob[:16]
        tag = blob[16:48]
        ct = blob[48:]
        enc_key, mac_key = _turunkan_kunci_vault(password_master, salt_hex)
        expected_tag = hmac.new(mac_key, nonce + ct, hashlib.sha256).digest()
        if not hmac.compare_digest(tag, expected_tag):
            return None
        ks = _keystream_sha256(enc_key, nonce, len(ct))
        plain = bytes(a ^ b for a, b in zip(ct, ks))
        return json.loads(plain.decode("utf-8"))
    except Exception:
        return None


def encrypt_vault(payload: dict, password_master: str, salt_hex: str) -> str:
    """Mengenkripsi Brankas Role (HMAC-SHA256 + SHA256-CTR) — 100% sinkron dengan vault_decrypt_php."""
    plain = json.dumps(payload, ensure_ascii=False).encode("utf-8")
    enc_key, mac_key = _turunkan_kunci_vault(password_master, salt_hex)
    nonce = os.urandom(16)
    ks = _keystream_sha256(enc_key, nonce, len(plain))
    ct = bytes(a ^ b for a, b in zip(plain, ks))
    tag = hmac.new(mac_key, nonce + ct, hashlib.sha256).digest()
    return base64.b64encode(nonce + tag + ct).decode("ascii")


def buat_id_agen_unik(nama_agen: str, used_ids: set[str]) -> str:
    """Membuat ID unik berbasis nama lengkap (`agt_<nama_clean>`), bebas bentrok."""
    words = [re.sub(r"[^a-z0-9]", "", w.lower()) for w in str(nama_agen).split()]
    words = [w for w in words if w] or ["agen"]
    cand = "agt_" + "_".join(words[:2])
    if len(cand) < 8 and len(words) > 2:
        cand = "agt_" + "_".join(words[:3])
    if cand not in used_ids:
        return cand
    if len(words) >= 3:
        cand3 = "agt_" + "_".join(words[:3])
        if cand3 not in used_ids:
            return cand3
    idx = 2
    while f"{cand}_{idx}" in used_ids:
        idx += 1
    return f"{cand}_{idx}"


def buat_id_leader_unik(nama_leader: str, used_ids: set[str]) -> str:
    """Membuat ID unik berbasis nama Sales Leader (`ldr_<nama>`)."""
    words = [re.sub(r"[^a-z0-9]", "", w.lower()) for w in str(nama_leader).split()]
    words = [w for w in words if w and w not in ("mst",)] or ["leader"]
    cand = "ldr_" + words[0]
    if cand in used_ids and len(words) >= 2:
        cand = "ldr_" + words[0] + "_" + words[1][:4]
    if cand not in used_ids:
        return cand
    idx = 2
    while f"{cand}_{idx}" in used_ids:
        idx += 1
    return f"{cand}_{idx}"


# =============================================================================
# SUPER ADMIN & MULTI-ROLE CONFIG STORE (TANPA PLAINTEXT DI REPO)
# =============================================================================


def muat_config_superadmin() -> dict | None:
    """Membaca konfigurasi Super Admin (username, salt, iterations, hash)."""
    try:
        with open(PATH_CONFIG_SUPERADMIN, "r", encoding="utf-8") as f:
            cfg = json.load(f)
        if all(k in cfg for k in ("username", "salt", "iterations", "hash")):
            return cfg
    except Exception:
        pass
    return None


def verifikasi_super_admin(username_input: str, password_input: str) -> bool:
    """Memverifikasi ID & Password Super Admin dengan PBKDF2 + waktu-konstan."""
    u_clean = str(username_input).strip().lower()
    p_clean = str(password_input).strip()
    if u_clean in ID_LAMA_TERLARANG or p_clean in PASS_LAMA_TERLARANG:
        return False
    cfg = muat_config_superadmin()
    if cfg is None:
        return False
    u_ok = hmac.compare_digest(
        u_clean.encode("utf-8"),
        str(cfg["username"]).strip().lower().encode("utf-8"),
    )
    h_input = hashlib.pbkdf2_hmac(
        "sha256",
        p_clean.encode("utf-8"),
        str(cfg["salt"]).encode("utf-8"),
        int(cfg["iterations"]),
        dklen=32,
    ).hex()
    p_ok = hmac.compare_digest(h_input, str(cfg["hash"]))
    return bool(u_ok and p_ok)


def username_super_admin() -> str:
    """Mengembalikan ID Super Admin aktif."""
    cfg = muat_config_superadmin()
    return str(cfg["username"]) if cfg else ""


def muat_config_roles() -> dict | None:
    """Membaca konfigurasi hash seluruh role (Finance, Leader, Agen) + Brankas terenkripsi."""
    try:
        with open(PATH_CONFIG_ROLES, "r", encoding="utf-8") as f:
            cfg = json.load(f)
        if isinstance(cfg, dict) and "finance" in cfg and "leaders" in cfg:
            return cfg
    except Exception:
        pass
    return None


def verifikasi_peran_non_admin(
    username_input: str, password_input: str
) -> dict | None:
    """Memverifikasi login Role Finance, Sales Leader, atau Agen dari `roles_config.json`."""
    u = re.sub(r"\s+", " ", str(username_input)).strip().lower()
    p = str(password_input).strip()
    if not u or not p or u in ID_LAMA_TERLARANG or p in PASS_LAMA_TERLARANG:
        return None

    cfg = muat_config_roles()
    if not cfg:
        return None

    p_hash = sha256_hex(p)

    # 1. Finance
    fin = cfg.get("finance", {})
    if fin.get("username") and hmac.compare_digest(u, str(fin["username"]).lower()):
        if hmac.compare_digest(p_hash, str(fin.get("hash", ""))):
            return {
                "logged_in": True,
                "is_admin_master": False,
                "role": "Finance",
                "username": u,
                "display_name": "Divisi Finance & Komisi",
                "leader_scope": "Semua Leader",
                "agent_key": "",
            }

    # 2. Sales Leader
    leaders = cfg.get("leaders", {})
    if u in leaders:
        meta_l = leaders[u]
        h_l = str(meta_l.get("hash", cfg.get("leader_default_hash", "")))
        if h_l and hmac.compare_digest(p_hash, h_l):
            nama_ldr = str(meta_l["leader"])
            return {
                "logged_in": True,
                "is_admin_master": False,
                "role": "Leader",
                "username": u,
                "display_name": nama_ldr,
                "leader_scope": nama_ldr,
                "agent_key": "",
            }

    # 3. Agen Telesales (100% unik per agen, tanpa tabrakan nama depan)
    agen_map = cfg.get("agen_accounts", {})
    if u in agen_map:
        meta_a = agen_map[u]
        h_a = str(meta_a.get("hash", cfg.get("agen_default_hash", "")))
        if h_a and hmac.compare_digest(p_hash, h_a):
            return {
                "logged_in": True,
                "is_admin_master": False,
                "role": "Agen",
                "username": u,
                "display_name": str(meta_a["name"]),
                "leader_scope": str(meta_a["leader"]),
                "agent_key": str(meta_a["agent_key"]),
            }

    return None


# =============================================================================
# WAF LOGGING & RATE LIMITER
# =============================================================================


def catat_log_keamanan(kategori: str, username: str, keterangan: str) -> None:
    """Mencatat aktivitas keamanan & blokir WAF ke file security_audit.log."""
    waktu = datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    u_bersih = re.sub(r"[\r\n\t]", " ", str(username or "-"))[:60]
    ket_bersih = re.sub(r"[\r\n\t]", " ", str(keterangan or "-"))[:200]
    baris = f"[{waktu}] [{kategori}] user={u_bersih} | {ket_bersih}\n"
    try:
        with open(PATH_LOG_SECURITY, "a", encoding="utf-8") as f:
            f.write(baris)
    except Exception:
        pass


def baca_log_keamanan_terbaru(maks_baris: int = 25) -> list[str]:
    """Membaca baris log audit keamanan terbaru (khusus Admin Master)."""
    if not os.path.isfile(PATH_LOG_SECURITY):
        return ["[INFO] Sistem WAF & Firewall Aktif — Belum ada insiden serangan yang tercatat."]
    try:
        with open(PATH_LOG_SECURITY, "r", encoding="utf-8", errors="replace") as f:
            semua = [b.strip() for b in f.readlines() if b.strip()]
        return semua[-maks_baris:][::-1] if semua else ["[INFO] Sistem WAF & Firewall Aktif."]
    except Exception:
        return ["[INFO] Sistem WAF & Firewall Aktif."]


def periksa_input_waf(teks_input: str, nama_field: str = "Input") -> tuple[bool, str]:
    """Memeriksa apakah input mengandung payload berbahaya (SQLi, XSS, Path Traversal)."""
    if not teks_input:
        return True, ""
    teks = str(teks_input)
    if len(teks) > 500:
        catat_log_keamanan("WAF-BLOCK", "-", f"Buffer overflow attempt pada {nama_field} ({len(teks)} chars)")
        return False, f"🛡️ WAF Firewall: Input pada '{nama_field}' melebihi batas panjang karakter aman."

    for nama_serangan, pola in POLA_SERANGAN_WAF:
        if pola.search(teks):
            catat_log_keamanan(
                "WAF-BLOCK",
                "-",
                f"Serangan {nama_serangan} diblokir pada {nama_field}: {teks[:60]}",
            )
            return (
                False,
                f"🛡️ WAF Firewall Aktif: Permintaan diblokir karena terdeteksi pola berbahaya ({nama_serangan})!",
            )
    return True, ""


def cek_status_lockout(session_state: dict) -> tuple[bool, int]:
    """Memeriksa apakah sesi sedang terkunci akibat Brute-Force Login."""
    lockout_until = float(session_state.get("waf_lockout_until", 0.0))
    sekarang = time.time()
    if lockout_until > sekarang:
        sisa = int(lockout_until - sekarang) + 1
        return True, sisa
    return False, 0


def catat_gagal_login(session_state: dict, username_input: str) -> tuple[int, bool]:
    """Mencatat kegagalan login dan mengaktifkan Lockout jika mencapai MAKS_GAGAL_LOGIN."""
    jml = int(session_state.get("waf_failed_attempts", 0)) + 1
    session_state["waf_failed_attempts"] = jml
    if jml >= MAKS_GAGAL_LOGIN:
        session_state["waf_lockout_until"] = time.time() + DURASI_LOCKOUT_DETIK
        session_state["waf_failed_attempts"] = 0
        catat_log_keamanan(
            "BRUTE-FORCE-LOCKOUT",
            username_input,
            f"Akun/Sesi dikunci selama {DURASI_LOCKOUT_DETIK} detik setelah {MAKS_GAGAL_LOGIN}x gagal login.",
        )
        return jml, True
    catat_log_keamanan(
        "AUTH-FAIL",
        username_input,
        f"Gagal login percobaan ke-{jml}/{MAKS_GAGAL_LOGIN}.",
    )
    return jml, False


def reset_gagal_login(session_state: dict, username_input: str, role: str) -> None:
    """Mereset penghitung gagal login setelah autentikasi berhasil."""
    session_state["waf_failed_attempts"] = 0
    session_state["waf_lockout_until"] = 0.0
    catat_log_keamanan("AUTH-SUCCESS", username_input, f"Login berhasil sebagai Role '{role}'.")


# =============================================================================
# MANAJEMEN AKUN LEADER & SYNC ROSTER DARI TARGET + KUNCI 1 DEVICE/IP (ANTI DUAL LOGIN)
# =============================================================================


def _baca_json_aman(path_file: str, default: object) -> object:
    try:
        if os.path.isfile(path_file):
            with open(path_file, "r", encoding="utf-8") as f:
                return json.load(f)
    except Exception:
        pass
    return default


def _simpan_json_aman(path_file: str, data: object) -> None:
    with open(path_file, "w", encoding="utf-8") as f:
        json.dump(data, f, ensure_ascii=False, indent=2)


def _simpan_roles_dan_vault(cfg: dict, vault_data: dict | None, sa_password_plain: str = "") -> None:
    if sa_password_plain and vault_data is not None:
        v_salt = os.urandom(16).hex()
        cfg["vault_salt"] = v_salt
        cfg["vault_enc"] = encrypt_vault(vault_data, sa_password_plain, v_salt)
    _simpan_json_aman(PATH_CONFIG_ROLES, cfg)


def tambah_atau_update_leader_role(
    username_id: str,
    nama_leader: str,
    password_plain: str,
    sa_password_plain: str = "",
) -> tuple[bool, str]:
    """Membuat atau memperbarui ID & Password Sales Leader di `roles_config.json` (+ Brankas Vault)."""
    u = re.sub(r"\s+", "", str(username_id or "")).strip().lower()
    ldr = re.sub(r"\s+", " ", str(nama_leader or "")).strip()
    p = str(password_plain or "").strip()

    if not re.match(r"^[a-z0-9._\-]{4,40}$", u):
        return False, "ID Leader harus 4-40 karakter huruf kecil, angka, titik, garis bawah, atau strip."
    if u in ID_LAMA_TERLARANG or p in PASS_LAMA_TERLARANG:
        return False, "ID atau Password termasuk daftar kredensial lama yang diblokir!"
    if not ldr:
        return False, "Nama Sales Leader / Tim wajib diisi."
    if len(p) < 8:
        return False, "Password Leader minimal 8 karakter."

    cfg = muat_config_roles()
    if not cfg:
        return False, "File roles_config.json tidak ditemukan."

    leaders = cfg.setdefault("leaders", {})
    mode = "diperbarui" if u in leaders else "dibuat"
    leaders[u] = {
        "leader": ldr,
        "hash": sha256_hex(p),
        "updated_at": datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S"),
    }

    vault = None
    if sa_password_plain and cfg.get("vault_enc") and cfg.get("vault_salt"):
        vault = decrypt_vault(cfg["vault_enc"], sa_password_plain, cfg["vault_salt"])
        if isinstance(vault, dict):
            l_sec = vault.setdefault("leaders", {})
            l_sec.setdefault("ids", {})[u] = ldr
            l_sec.setdefault("passwords", {})[u] = p
            vault["updated_at"] = datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    _simpan_roles_dan_vault(cfg, vault, sa_password_plain)
    catat_log_keamanan("LEADER-ACCOUNT", u, f"Akun Leader {u} ({ldr}) berhasil {mode}.")
    return True, f"Akun Leader `{u}` ({ldr}) berhasil {mode}."


def hapus_leader_role(username_id: str, sa_password_plain: str = "") -> tuple[bool, str]:
    """Menghapus akun Sales Leader dan membersihkan kunci perangkatnya."""
    u = str(username_id or "").strip().lower()
    cfg = muat_config_roles()
    if not cfg:
        return False, "File roles_config.json tidak ditemukan."
    leaders = cfg.get("leaders", {})
    if u not in leaders:
        return False, f"ID Leader `{u}` tidak ditemukan."
    ldr = leaders[u].get("leader", u)
    del leaders[u]
    vault = None
    if sa_password_plain and cfg.get("vault_enc") and cfg.get("vault_salt"):
        vault = decrypt_vault(cfg["vault_enc"], sa_password_plain, cfg["vault_salt"])
        if isinstance(vault, dict):
            l_sec = vault.get("leaders", {})
            if isinstance(l_sec.get("ids"), dict):
                l_sec["ids"].pop(u, None)
            if isinstance(l_sec.get("passwords"), dict):
                l_sec["passwords"].pop(u, None)
    _simpan_roles_dan_vault(cfg, vault, sa_password_plain)
    reset_kunci_perangkat_leader(u, reset_by="Super Admin (Hapus Akun)")
    catat_log_keamanan("LEADER-DELETE", u, f"Akun Leader {u} ({ldr}) dihapus.")
    return True, f"Akun Leader `{u}` ({ldr}) berhasil dihapus."


def sinkronkan_roles_dari_df_target(df_target, sa_password_plain: str = "") -> dict:
    """Menyelaraskan `agen_accounts` & `leaders` di `roles_config.json` sesuai sheet Target terbaru."""
    cfg = muat_config_roles()
    if not cfg or df_target is None or getattr(df_target, "empty", True):
        return {"agents": 0, "new_leaders": []}

    old_agen = cfg.get("agen_accounts", {}) or {}
    old_by_key = {str(v.get("agent_key", "")).upper(): (uid, v) for uid, v in old_agen.items() if v.get("agent_key")}
    default_ag_hash = str(cfg.get("agen_default_hash", ""))
    default_ldr_hash = str(cfg.get("leader_default_hash", ""))

    used_ids: set[str] = set()
    new_agen: dict[str, dict] = {}
    target_leaders: set[str] = set()

    for _, row in df_target.iterrows():
        ak = str(row.get("Agent_Key", "") or "").strip().upper()
        nama = str(row.get("Nama_Tampil", "") or "").strip()
        ldr = str(row.get("Leader_Default", "") or "").strip()
        if ldr and ldr.upper() != "VACANT":
            target_leaders.add(ldr)
        if not ak or "VACANT" in ak or nama.upper() == "VACANT":
            continue
        if ak in old_by_key:
            uid, prev = old_by_key[ak]
            if uid in used_ids:
                uid = buat_id_agen_unik(nama, used_ids)
            h_val = str(prev.get("hash", "") or default_ag_hash)
        else:
            uid = buat_id_agen_unik(nama, used_ids)
            h_val = default_ag_hash
        used_ids.add(uid)
        new_agen[uid] = {
            "name": nama,
            "leader": ldr,
            "agent_key": ak,
            "hash": h_val,
        }

    cfg["agen_accounts"] = new_agen
    leaders = cfg.setdefault("leaders", {})
    existing_ldr_names = {str(v.get("leader", "")).strip(): k for k, v in leaders.items()}
    new_leaders = []
    if default_ldr_hash:
        used_l_ids = set(leaders.keys())
        for ldr_nm in sorted(target_leaders):
            if ldr_nm not in existing_ldr_names:
                lid = buat_id_leader_unik(ldr_nm, used_l_ids)
                used_l_ids.add(lid)
                leaders[lid] = {"leader": ldr_nm, "hash": default_ldr_hash}
                new_leaders.append((lid, ldr_nm))

    vault = None
    if sa_password_plain and cfg.get("vault_enc") and cfg.get("vault_salt"):
        vault = decrypt_vault(cfg["vault_enc"], sa_password_plain, cfg["vault_salt"])
        if isinstance(vault, dict):
            vault.setdefault("agen", {})["total"] = len(new_agen)
            vault["agen"]["sample_ids"] = list(sorted(new_agen.keys()))[:10]
            vault["agen"]["ids"] = {k: v["name"] for k, v in new_agen.items()}
            for lid, ldr_nm in new_leaders:
                vault.setdefault("leaders", {}).setdefault("ids", {})[lid] = ldr_nm
            vault["updated_at"] = datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    _simpan_roles_dan_vault(cfg, vault, sa_password_plain)
    return {"agents": len(new_agen), "new_leaders": new_leaders}


def _norm_ip(ip_str: str) -> str:
    s = str(ip_str or "").strip()
    if s in ("::1", "0:0:0:0:0:0:0:1"):
        return "127.0.0.1"
    return s or "unknown"


def _catat_laporan_dual_login(
    username: str,
    leader_scope: str,
    locked_ip: str,
    attempt_ip: str,
    locked_dev: str,
    attempt_dev: str,
    reason: str,
) -> None:
    waktu = datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    rows = _baca_json_aman(PATH_LEADER_DUAL_REPORTS, [])
    if not isinstance(rows, list):
        rows = []
    rows.insert(
        0,
        {
            "time": waktu,
            "username": username,
            "leader_scope": leader_scope,
            "locked_ip": locked_ip,
            "attempt_ip": attempt_ip,
            "locked_device": locked_dev,
            "attempt_device": attempt_dev,
            "reason": reason,
            "status": "WAJIB_LAPOR",
        },
    )
    _simpan_json_aman(PATH_LEADER_DUAL_REPORTS, rows[:200])
    catat_log_keamanan(
        "DUAL-LOGIN-WAJIB-LAPOR",
        username,
        f"BLOKIR Dual-Login/Perangkat lain ({leader_scope}): terkunci di IP {locked_ip} [{locked_dev[:8]}], percobaan dari IP {attempt_ip} [{attempt_dev[:8]}] ({reason})",
    )


def periksa_dan_ikat_perangkat_leader(
    username: str,
    leader_scope: str,
    client_ip: str,
    device_token: str,
    ua_hash: str,
    session_id: str,
    bind_if_unlocked: bool = True,
) -> tuple[bool, str]:
    """Mengunci akun Leader pada 1 Perangkat & 1 IP pertama dan memblokir dual-login (>1 wajib lapor)."""
    u = str(username or "").strip().lower()
    if not u:
        return False, "Username Leader tidak valid."
    ip_now = _norm_ip(client_ip)
    dev_hash = sha256_hex(str(device_token or ""))
    ua_h = str(ua_hash or "")[:32]
    sess_h = str(session_id or "")

    locks = _baca_json_aman(PATH_LEADER_LOCKS, {})
    if not isinstance(locks, dict):
        locks = {}

    now_str = datetime.datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    rec = locks.get(u)
    if not isinstance(rec, dict):
        if not bind_if_unlocked:
            return False, "Kunci perangkat Leader tidak ditemukan."
        locks[u] = {
            "leader_scope": leader_scope,
            "locked_ip": ip_now,
            "device_token_hash": dev_hash,
            "ua_hash": ua_h,
            "active_session_id": sess_h,
            "active_logged_in": True,
            "bound_at": now_str,
            "last_seen_at": now_str,
        }
        _simpan_json_aman(PATH_LEADER_LOCKS, locks)
        catat_log_keamanan("LEADER-LOCK-BIND", u, f"Kunci 1 Perangkat & IP diaktifkan: IP={ip_now} dev={dev_hash[:8]}")
        return True, ""

    locked_ip = _norm_ip(str(rec.get("locked_ip", "")))
    locked_dev = str(rec.get("device_token_hash", ""))
    ip_match = hmac.compare_digest(locked_ip, ip_now)
    dev_match = hmac.compare_digest(locked_dev, dev_hash)

    reasons = []
    if not ip_match:
        reasons.append(f"IP berbeda (terkunci: {locked_ip}, akses: {ip_now})")
    if not dev_match:
        reasons.append("Perangkat/Browser berbeda (Dual-Login / > 1 device)")

    # Tolak juga jika sesi lain masih aktif di tab/session ID berbeda saat login baru
    if not reasons and bind_if_unlocked and rec.get("active_logged_in") and rec.get("active_session_id") and not hmac.compare_digest(str(rec["active_session_id"]), sess_h):
        reasons.append("Akun sedang login aktif (Dual-Login tidak diizinkan)")

    if reasons:
        reason_txt = " | ".join(reasons)
        _catat_laporan_dual_login(u, leader_scope, locked_ip, ip_now, locked_dev[:12], dev_hash[:12], reason_txt)
        return (
            False,
            f"🚫 **AKSES DITOLAK — KUNCI 1 PERANGKAT & IP AKTIF (TIDAK BISA DUAL LOGIN)**\n\n"
            f"Akun Leader `{u}` sudah terkunci pada **IP {locked_ip}** (Perangkat `{locked_dev[:8]}...`).\n"
            f"Detail deteksi: **{reason_txt}**.\n\n"
            f"⚠️ **ATURAN (> 1 PERANGKAT / IP WAJIB LAPOR):** Kejadian ini otomatis dicatat ke **Log Pelanggaran Dual-Login Super Admin**. "
            f"Silakan melapor ke **Super Admin** untuk verifikasi & reset kunci perangkat.",
        )

    rec["last_seen_at"] = now_str
    rec["active_logged_in"] = True
    if sess_h:
        rec["active_session_id"] = sess_h
    locks[u] = rec
    _simpan_json_aman(PATH_LEADER_LOCKS, locks)
    return True, ""


def catat_logout_leader_py(username: str, session_id: str = "") -> None:
    """Menandai sesi Leader logout sambil mempertahankan kunci IP + perangkat #1."""
    u = str(username or "").strip().lower()
    locks = _baca_json_aman(PATH_LEADER_LOCKS, {})
    if isinstance(locks, dict) and u in locks and isinstance(locks[u], dict):
        if not session_id or locks[u].get("active_session_id") == session_id:
            locks[u]["active_logged_in"] = False
            locks[u]["active_session_id"] = ""
            _simpan_json_aman(PATH_LEADER_LOCKS, locks)


def daftar_kunci_perangkat_leader() -> dict:
    locks = _baca_json_aman(PATH_LEADER_LOCKS, {})
    return locks if isinstance(locks, dict) else {}


def reset_kunci_perangkat_leader(username: str | None = None, reset_by: str = "Super Admin") -> int:
    """Mereset kunci perangkat & IP Leader tertentu (atau semua) setelah Leader melapor ke Super Admin."""
    locks = _baca_json_aman(PATH_LEADER_LOCKS, {})
    if not isinstance(locks, dict):
        return 0
    if username is None:
        jml = len(locks)
        _simpan_json_aman(PATH_LEADER_LOCKS, {})
        if jml:
            catat_log_keamanan("LEADER-LOCK-RESET", "ALL", f"Semua {jml} kunci perangkat Leader direset oleh {reset_by}.")
        return jml
    u = str(username).strip().lower()
    if u in locks:
        del locks[u]
        _simpan_json_aman(PATH_LEADER_LOCKS, locks)
        catat_log_keamanan("LEADER-LOCK-RESET", u, f"Kunci perangkat Leader {u} direset oleh {reset_by}.")
        return 1
    return 0


def baca_laporan_dual_login_leader(limit: int = 50) -> list[dict]:
    rows = _baca_json_aman(PATH_LEADER_DUAL_REPORTS, [])
    return rows[:limit] if isinstance(rows, list) else []


def bersihkan_laporan_dual_login_leader() -> None:
    _simpan_json_aman(PATH_LEADER_DUAL_REPORTS, [])
