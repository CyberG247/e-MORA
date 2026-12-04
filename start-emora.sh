#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
export PATH="$HOME/.config/herd-lite/bin:$PATH"
export PHP_INI_SCAN_DIR="$HOME/.config/herd-lite/bin"

AI_PID=""
cleanup() {
  if [[ -n "$AI_PID" ]] && kill -0 "$AI_PID" 2>/dev/null; then
    kill "$AI_PID" 2>/dev/null || true
  fi
}
trap cleanup EXIT INT TERM

echo "================================================================="
echo " E-Mora (Election Monitoring, Observation, Reporting & Analysis)"
echo " SecureNet Infrastructure Consult Limited"
echo "================================================================="

if [[ -x "${ROOT_DIR}/ai-service/.venv/bin/uvicorn" ]]; then
  echo "[E-Mora] Starting FastAPI Advisory AI service on http://127.0.0.1:8090 ..."
  (
    cd "${ROOT_DIR}/ai-service"
    PYTHONPATH=. .venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8090
  ) &
  AI_PID=$!
fi

echo "[E-Mora] Starting Laravel + Filament Control Room on http://127.0.0.1:8088 ..."
echo "  -> Portal Home:        http://127.0.0.1:8088/"
echo "  -> Control Room Login: http://127.0.0.1:8088/admin/login"
echo "  -> API Health:         http://127.0.0.1:8088/api/v1/health"
echo "  -> Demo Super Admin:   superadmin@emora.local / Emora@2026!Secure"
echo "================================================================="

cd "${ROOT_DIR}/backend"
exec php artisan serve --host=127.0.0.1 --port=8088
