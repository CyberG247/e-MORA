#!/usr/bin/env bash
set -euo pipefail

BACKUP_DIR="${BACKUP_DIR:-/var/backups/emora}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_NAME="${DB_NAME:-emora_prod}"
DB_USER="${DB_USER:-emora_backup}"
GPG_RECIPIENT="${GPG_RECIPIENT:-}"
RETENTION_DAYS="${RETENTION_DAYS:-30}"
TIMESTAMP="$(date -u +%Y%m%dT%H%M%SZ)"

mkdir -p "$BACKUP_DIR"
OUT_SQL="${BACKUP_DIR}/emora_${DB_NAME}_${TIMESTAMP}.sql.gz"

echo "[E-Mora Backup] Starting MySQL backup for ${DB_NAME} at ${TIMESTAMP}..."
mysqldump \
  --host="$DB_HOST" \
  --port="$DB_PORT" \
  --user="$DB_USER" \
  --single-transaction \
  --routines \
  --triggers \
  --set-gtid-purged=OFF \
  "$DB_NAME" | gzip -c > "$OUT_SQL"

FINAL_FILE="$OUT_SQL"
if [[ -n "$GPG_RECIPIENT" ]]; then
  gpg --batch --yes --trust-model always --encrypt --cipher-algo AES256 -r "$GPG_RECIPIENT" -o "${OUT_SQL}.gpg" "$OUT_SQL"
  shred -u "$OUT_SQL" || rm -f "$OUT_SQL"
  FINAL_FILE="${OUT_SQL}.gpg"
fi

sha256sum "$FINAL_FILE" > "${FINAL_FILE}.sha256"
find "$BACKUP_DIR" -type f -mtime +"$RETENTION_DAYS" -delete
echo "[E-Mora Backup] Completed cleanly: ${FINAL_FILE}"
