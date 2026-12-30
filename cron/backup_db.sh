#!/usr/bin/env bash
# ==============================================================================
# Cron Job Backup Database Harian cPanel (Retensi 14 Hari)
# Jadwal cPanel: 0 2 * * *
# Gunakan ~/.my.cnf (chmod 600) agar password DB TIDAK ditulis di argumen CLI.
# ==============================================================================

set -euo pipefail

PRIVATE_DIR="${HOME}/alfa_wolf_private"
BACKUP_DIR="${PRIVATE_DIR}/backups"
MY_CNF="${HOME}/.my.cnf"
DB_NAME="${1:-}"

if [[ -z "${DB_NAME}" ]]; then
  SECRETS_PHP="${PRIVATE_DIR}/config/secrets.php"
  if [[ -f "${SECRETS_PHP}" ]] && command -v php >/dev/null 2>&1; then
    DB_NAME="$(php -r '$c = @include $argv[1]; echo is_array($c) ? ($c["DB_NAME"] ?? "") : "";' "${SECRETS_PHP}")"
  fi
fi

if [[ -z "${DB_NAME}" || "${DB_NAME}" == "u_cpanel_alfawolf_db" ]]; then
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

# Rotasi otomatis: hapus backup lebih lama dari 14 hari
find "${BACKUP_DIR}" -type f -name "*.sql.gz" -mtime +14 -delete

echo "OK: Backup tersimpan di ${OUT_FILE}"
