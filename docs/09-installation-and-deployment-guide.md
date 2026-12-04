# 09 — Installation & Production Deployment Guide

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Organisation:** SecureNet Infrastructure Consult Limited  

---

## 1. Local Development Setup

### 1.1 Prerequisites
- **PHP 8.3+** (`8.4`/`8.5` supported) with `bcmath`, `curl`, `exif`, `fileinfo`, `gd`, `intl`, `mbstring`, `openssl`, `pdo_mysql`, `pdo_sqlite`, `redis`, `sodium`, `zip`
- **Composer 2.8+**
- **Flutter SDK 3.47+** (for mobile development)
- **Python 3.12+** (for optional AI microservice)

### 1.2 Backend Setup (Local SQLite)
```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
touch database/database.sqlite
php artisan migrate:fresh --seed
php artisan emora:audit-verify
php artisan serve --host=127.0.0.1 --port=8088
```

### 1.3 AI Microservice Setup (Optional)
```bash
cd ai-service
python3 -m venv .venv
.venv/bin/pip install -r requirements.txt
EMORA_AI_TOKEN="emora-internal-ai-dev-token" PYTHONPATH=. .venv/bin/uvicorn app.main:app --host 127.0.0.1 --port 8090
```

### 1.4 Mobile App Setup
```bash
cd mobile
flutter pub get
flutter test
# Connect Android device or emulator:
flutter run
```

---

## 2. Ubuntu Server LTS Production Deployment (Docker Compose)

### 2.1 Server Hardening Baseline
1. Provision Ubuntu 24.04 LTS inside a private VPC/firewall segment (`UFW`: allow `22/tcp` from VPN/bastion only, `80/tcp` and `443/tcp` from load balancer/edge).
2. Enable LUKS disk encryption and automatic unattended security upgrades.
3. Install Docker Engine & Docker Compose plugin.

### 2.2 Environment & Secrets Configuration
1. Copy `backend/.env.mysql.example` to `backend/.env` and set strong unique values for `APP_KEY`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, `REDIS_PASSWORD`, `AWS_ACCESS_KEY_ID`, `AWS_SECRET_ACCESS_KEY`, `EMORA_AI_TOKEN`, and `REVERB_APP_*`.
2. Set `chmod 600 backend/.env`.
3. Place valid TLS 1.3 certificates (`fullchain.pem`, `privkey.pem`) inside `infra/certs/` (or mount Let's Encrypt `/etc/letsencrypt/live/<domain>`).

### 2.3 Launch & Database Hardening
```bash
docker compose up -d --build
docker compose exec app php artisan migrate --force
docker compose exec app php artisan db:seed --class=RolesAndPermissionsSeeder --force
docker compose exec app php artisan db:seed --class=IncidentCategorySeeder --force
docker compose exec app php artisan db:seed --class=SystemSettingsSeeder --force
docker compose exec app php artisan optimize
```

> **Important:** Do **not** run `DemoUsersSeeder` in production (`app()->environment(['local', 'testing'])` already blocks it). Create initial `super_admin` interactively via `php artisan tinker` or a dedicated provisioning command, and immediately enroll TOTP MFA.

### 2.4 MySQL Append-Only Privilege Separation
Grant the `emora_app` MySQL user `SELECT, INSERT` ONLY (no `UPDATE`, no `DELETE`) on `audit_logs`, `evidence_access_logs`, `chain_of_custody_records`, and `incident_status_histories` so even a compromised application container cannot alter historical records.

### 2.5 Scheduled Cron Tasks
Add to host root/deploy crontab:
- Laravel scheduler (`* * * * *`): `docker compose exec -T app php artisan schedule:run >> /var/log/emora-cron.log 2>&1`
- Encrypted DB backup (`0 1 * * *`, and every 15 mins during election window): `/opt/e-mora/infra/scripts/backup-db.sh`
- Hourly audit chain verification: `docker compose exec -T app php artisan emora:audit-verify`
