#!/usr/bin/env bash
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

AI_PID=""
cleanup() {
  if [[ -n "$AI_PID" ]] && kill -0 "$AI_PID" 2>/dev/null; then
    kill "$AI_PID" 2>/dev/null || true
  fi
}
trap cleanup EXIT INT TERM

echo "================================================================="
echo " E-Mora (Election Monitoring, Observation, Reporting & Analysis)"
echo " SecureNet Infrastructure Consult Limited — Node.js Runtime"
echo "================================================================="

if [[ -x "${ROOT_DIR}/ai-service/.venv/bin/uvicorn" ]]; then
  echo "[E-Mora] Starting FastAPI Advisory AI service on http://127.0.0.1:8090 ..."
  (
    cd "${ROOT_DIR}/ai-service"
    PYTHONPATH=. .venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8090
  ) &
  AI_PID=$!
fi

echo "[E-Mora] Starting Node.js Control Room & Field Portal on http://127.0.0.1:8088 ..."
echo "  -> Portal Home:        http://127.0.0.1:8088/"
echo "  -> Control Room (/admin): http://127.0.0.1:8088/admin"
echo "  -> Emergency SOS:      http://127.0.0.1:8088/emergency"
echo "  -> Agents Forum:       http://127.0.0.1:8088/forum"
echo "  -> API Health:         http://127.0.0.1:8088/api/v1/health"
echo "  -> Demo Super Admin:   superadmin@emora.local / Emora@2026!Secure"
echo "================================================================="

cd "${ROOT_DIR}/server"
exec node src/index.js
