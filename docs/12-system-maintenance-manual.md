# 12 — System Maintenance & Operations Manual

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Organisation:** SecureNet Infrastructure Consult Limited  

---

## 1. Routine Maintenance Schedule

| Cadence | Task | Command / Action | Owner |
|---|---|---|---|
| **Hourly (Election Day)** | Verify audit ledger hash chain | `php artisan emora:audit-verify` | Cybersecurity Admin / Cron |
| **Daily** | Run healthcheck probe & check disk saturation | `infra/scripts/healthcheck.sh` | DevOps / Control Room Tech |
| **Daily (01:00 WAT)** | Encrypted database snapshot + SHA-256 manifest | `infra/scripts/backup-db.sh` | Automated Cron |
| **Weekly** | Inspect `failed_jobs`, `user_login_histories` lockouts, and dependency CVEs | `composer audit` / `pip-audit` | Cybersecurity Admin |
| **Weekly (Facility)** | Control Room 30-min generator load test, UPS SNMP & dual-WAN failover | See `docs/04-physical-control-room-design.md` | Facility Ops |
| **Monthly & T-14d** | Mandatory isolated backup restoration drill | `infra/scripts/restore-drill.sh <file>` | DevOps + Auditor |

---

## 2. Queue Worker & Log Management
- **Queue Health:** Monitor `jobs` and `failed_jobs` tables; inspect errors in `storage/logs/laravel.log` and retry safely via `php artisan queue:retry all` after fixing downstream storage/network faults.
- **Log Rotation:** Configure `/etc/logrotate.d/emora` to rotate `storage/logs/*.log` and Nginx logs daily, keeping 90 compressed days.

---

## 3. Incident Response & Key Rotation
- If a workstation, mobile device, or credential is suspected compromised:
  1. Suspend the user in **Security & Audit → Users & Roles** (automatically revokes all Sanctum tokens).
  2. Run `php artisan emora:audit-verify` and review `user_login_histories` + `evidence_access_logs`.
  3. Rotate `EMORA_AI_TOKEN`, S3 keys, or `APP_KEY` as required and document in the post-incident report.
