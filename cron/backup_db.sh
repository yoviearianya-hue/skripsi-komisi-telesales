#!/usr/bin/env bash
# ==============================================================================
# Cron Job Backup Database Harian cPanel ArenHost (Paket Student — Retensi 7 Hari)
# Akun: laporant | Path: /home/laporant/alfa_wolf_private/cron/backup_db.sh
# Jadwal cPanel: 0 2 * * *
# Gunakan /home/laporant/.my.cnf (chmod 600) agar password DB TIDAK ditulis di CLI.
# ==============================================================================

set -euo pipefail

PRIVATE_DIR="${HOME:-/home/laporant}/alfa_wolf_private"
BACKUP_DIR="${PRIVATE_DIR}/backups"
MY_CNF="${HOME:-/home/laporant}/.my.cnf"
DB_NAME="${1:-}"

if [[ -z "${DB_NAME}" ]]; then
  SECRETS_PHP="${PRIVATE_DIR}/config/secrets.php"
  PHP_BIN="$(command -v php || command -v /opt/alt/php82/usr/bin/php || command -v /usr/local/bin/php || true)"
  if [[ -f "${SECRETS_PHP}" && -n "${PHP_BIN}" ]]; then
    DB_NAME="$("${PHP_BIN}" -r '$c = @include $argv[1]; echo is_array($c) ? ($c["DB_NAME"] ?? "") : "";' "${SECRETS_PHP}")"
  fi
fi

if [[ -z "${DB_NAME}" || "${DB_NAME}" == "laporant_alfawolf_db" || "${DB_NAME}" == "u_cpanel_alfawolf_db" ]]; then
  echo "ERROR: DB_NAME belum dikonfigurasi (cek ${PRIVATE_DIR}/config/secrets.php)." >&2
  exit 1
fi

if [[ ! -f "${MY_CNF}" ]]; then
  echo "ERROR: ${MY_CNF} belum ditemukan. Buat dengan permission 600 berisi [client] user/password." >&2
  exit 1
fi

mkdir -p "${BACKUP_DIR}"
chmod 700 "${BACKUP_DIR}"

STAMP="$(TZ=Asia/Jakarta date +%Y%m%d_%H%M%S)"
OUT_FILE="${BACKUP_DIR}/${DB_NAME}_${STAMP}.sql.gz"

mysqldump --defaults-extra-file="${MY_CNF}" \
  --single-transaction \
  --routines \
  --triggers \
  --default-character-set=utf8mb4 \
  "${DB_NAME}" | gzip -9 > "${OUT_FILE}"

chmod 600 "${OUT_FILE}"

# Rotasi otomatis hemat disk paket Student ArenHost: hapus backup lebih lama dari 7 hari
find "${BACKUP_DIR}" -type f -name "*.sql.gz" -mtime +7 -delete

echo "OK: Backup tersimpan di ${OUT_FILE}"
