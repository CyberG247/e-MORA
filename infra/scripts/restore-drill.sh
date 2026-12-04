#!/usr/bin/env bash
set -euo pipefail

BACKUP_FILE="${1:-}"
STAGING_DB="${STAGING_DB:-emora_restore_drill}"
DB_HOST="${DB_HOST:-127.0.0.1}"
DB_PORT="${DB_PORT:-3306}"
DB_USER="${DB_USER:-root}"
BACKEND_DIR="${BACKEND_DIR:-/var/www/html}"

if [[ -z "$BACKUP_FILE" || ! -f "$BACKUP_FILE" ]]; then
  echo "Usage: $0 <path-to-backup.sql.gz(.gpg)>" >&2
  exit 1
fi

if [[ -f "${BACKUP_FILE}.sha256" ]]; then
  sha256sum -c "${BACKUP_FILE}.sha256"
fi

echo "[E-Mora DR Drill] Creating isolated staging database ${STAGING_DB}..."
mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -e "DROP DATABASE IF EXISTS \`${STAGING_DB}\`; CREATE DATABASE \`${STAGING_DB}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

if [[ "$BACKUP_FILE" == *.gpg ]]; then
  gpg --batch --yes --decrypt "$BACKUP_FILE" | gunzip -c | mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$STAGING_DB"
else
  gunzip -c "$BACKUP_FILE" | mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" "$STAGING_DB"
fi

echo "[E-Mora DR Drill] Verifying audit ledger hash chain..."
DB_DATABASE="$STAGING_DB" php "${BACKEND_DIR}/artisan" emora:audit-verify

echo "[E-Mora DR Drill] Destroying ephemeral staging database ${STAGING_DB}..."
mysql -h "$DB_HOST" -P "$DB_PORT" -u "$DB_USER" -e "DROP DATABASE IF EXISTS \`${STAGING_DB}\`;"
echo "[E-Mora DR Drill] Restoration verification passed."
