#!/usr/bin/env bash
set -euo pipefail

APP_URL="${APP_URL:-http://127.0.0.1:8088}"
AI_URL="${AI_URL:-http://127.0.0.1:8090}"
SERVER_DIR="${SERVER_DIR:-/home/bmk/Music/e-mora/server}"

echo "[E-Mora Health] Checking Node.js API health..."
curl -fsS "${APP_URL}/api/v1/health" | grep -q '"healthy"'

echo "[E-Mora Health] Checking FastAPI AI advisory health..."
curl -fsS "${AI_URL}/health" | grep -q '"healthy"'

echo "[E-Mora Health] Checking SHA-256 audit chain..."
(cd "$SERVER_DIR" && npm run audit:verify)

DISK_USED_PCT="$(df -P "$SERVER_DIR" | awk 'NR==2 {gsub("%","",$5); print $5}')"
echo "[E-Mora Health] Disk usage: ${DISK_USED_PCT}%"
if (( DISK_USED_PCT >= 96 )); then
  echo "[E-Mora Health] WARNING: Disk usage >= 96%" >&2
fi
echo "[E-Mora Health] All checks passed."
