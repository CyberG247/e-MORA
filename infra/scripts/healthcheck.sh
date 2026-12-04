#!/usr/bin/env bash
set -euo pipefail

APP_URL="${APP_URL:-http://127.0.0.1:8088}"
AI_URL="${AI_URL:-http://127.0.0.1:8090}"
BACKEND_DIR="${BACKEND_DIR:-/home/bmk/Music/e-mora/backend}"

echo "[E-Mora Health] Checking Laravel API health..."
curl -fsS "${APP_URL}/api/v1/health" | grep -q '"healthy"'

echo "[E-Mora Health] Checking FastAPI AI advisory health..."
curl -fsS "${AI_URL}/health" | grep -q '"healthy"'

echo "[E-Mora Health] Checking audit chain..."
php "${BACKEND_DIR}/artisan" emora:audit-verify

DISK_USED_PCT="$(df -P "$BACKEND_DIR" | awk 'NR==2 {gsub("%","",$5); print $5}')"
echo "[E-Mora Health] Disk usage: ${DISK_USED_PCT}%"
if (( DISK_USED_PCT >= 96 )); then
  echo "[E-Mora Health] WARNING: Disk usage >= 96%" >&2
fi
echo "[E-Mora Health] All checks passed."
