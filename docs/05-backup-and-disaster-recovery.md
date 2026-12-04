# 05 — System Availability, Backup & Disaster Recovery Guide

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Organisation:** SecureNet Infrastructure Consult Limited  

---

## 1. Recovery Objectives (RPO & RTO)

| System Tier | Data / Component | RPO Target | RTO Target | Primary Mechanism |
|---|---|---|---|---|
| **Tier 1 (Critical Operational)** | MySQL 8 Database (`incidents`, `observations`, `audit_logs`, `users`) | `<= 15 minutes` (binlog PITR) | `<= 30 minutes` | Automated snapshots + continuous binary-log shipping |
| **Tier 1 (Evidentiary)** | S3-Compatible Evidence Originals (`originals/`) | `0` (synchronous/near-real-time replication) | `<= 1 hour` | S3 cross-region/off-site bucket replication + Object Lock |
| **Tier 2 (Application & Queues)** | Laravel App, Filament, Reverb, Redis/Valkey | `<= 1 hour` (config in Git) | `<= 30 minutes` | Immutable Docker images + automated Compose redeploy |
| **Tier 3 (Control Room Edge)** | Physical Control Room Connectivity & Power | `0` (local battery/UPS) | `<= 15 seconds` (failover) | Dual-WAN (Fiber + Starlink/LTE) + N+1 Online UPS + ATS Generator |
| **Tier 4 (Field Capture)** | Flutter Mobile App Offline Submissions | `0` (persisted locally before upload) | Self-healing on reconnect | Encrypted SQLite queue + idempotent sync (`client_uuid`) |

---

## 2. Automated Encrypted Backup Architecture

### 2.1 Database Backups (MySQL 8)
- **Full Logical + Consistent Snapshot:** Daily at `01:00 WAT` (`mysqldump --single-transaction --routines --triggers --master-data=2` or Percona XtraBackup for hot physical backups).
- **Incremental Binary Logs / Election-Day High-Frequency Snapshots:** During active election windows (T-48h to T+72h), automated encrypted snapshots run **every 15 minutes** and binary logs flush off-site continuously.
- **Encryption:** Every archive is compressed (`zstd`/`gzip`) and encrypted before leaving the database host using **AES-256 / GPG public-key encryption** (`gpg --encrypt --cipher-algo AES256`). Decryption private keys are stored offline in hardware/vault custody separate from the backup storage account.

### 2.2 Evidence & Audit Anchor Replication
- **Evidence Originals:** Replicated asynchronously to an independent off-site S3-compatible bucket with **Object Lock (Governance/Compliance mode)** so compromised app credentials cannot purge historical evidence.
- **Audit Log Hash Anchors:** Hourly export of `(max_audit_id, latest_entry_hash, row_count, timestamp)` written to immutable off-site storage for independent tamper detection.

### 2.3 Retention Schedule (Grandfather-Father-Son)
| Tier | Cadence | Retention |
|---|---|---|
| Election-Window High Frequency | Every 15 minutes | 72 hours |
| Hourly | Every hour | 48 hours |
| Daily | 01:00 WAT daily | 30 days |
| Weekly | Sunday 02:00 WAT | 12 weeks |
| Election Cycle Archive | Post-election freeze | 3–7 years (per Nigerian legal/NDPA counsel schedule) |

---

## 3. Mandatory Backup Restoration Test Procedure

A backup that has not been restored is assumed unverified. Restoration drills run **monthly** and **14 days prior to any election deployment**:

1. Provision an isolated ephemeral MySQL 8 instance (never targeting production).
2. Pull the latest encrypted backup + binlogs from off-site S3 storage.
3. Decrypt using the offline/vault verification key and restore into the staging schema.
4. Execute automated verification assertions:
   - Compare table row counts against production telemetry.
   - Run `php artisan emora:audit-verify` to confirm **0 broken links** in `audit_logs` hash chain.
   - Sample 10 random `evidence_files` records, fetch from replicated S3, and verify `SHA-256` equality against `evidence_files.sha256_hash`.
5. Record drill duration (actual RTO), data currency (actual RPO), and sign-off in the Maintenance Log; destroy the ephemeral staging instance afterward.

---

## 4. Monitoring, Health Checks & Observability

- **Application Health Endpoint (`GET /api/v1/health` & `/up`):** Verifies PHP-FPM, MySQL read/write query, Redis/Valkey ping, queue worker heartbeat, and S3 storage reachability without exposing sensitive internals publicly.
- **Queue & Horizon/Worker Monitoring:** Alerts if queue wait time exceeds `60 seconds` or failed-job count rises (`failed_jobs` dead-letter triage).
- **System Telemetry:** CPU, RAM, disk saturation alerts at `75%` warning / `85%` critical, TLS certificate expiry warning at `< 21 days`.
- **Log Rotation:** Structured JSON logs (`laravel.log`, `nginx/access.log`, `nginx/error.log`, `audit-verifier.log`) rotated daily via `logrotate`, compressed, and retained 90 days locally + shipped to central syslog/SIEM.

---

## 5. Temporary Internet Outage & Continuity Protocol

### 5.1 Field Observer Level
- Observers operate offline-first: observations, incidents, and attached media are encrypted locally in SQLite and queued with original `captured_at` timestamps and `client_uuid`.
- Upon cellular/Wi-Fi restoration, exponential-backoff sync uploads reports without altering timestamps or duplicating entries.

### 5.2 Control Room Level
- **WAN Link Failure:** Enterprise NGFW fails over from Primary Fiber to Secondary Starlink / 4G-5G LTE within `5–15 seconds` with active session continuity.
- **Complete Regional Internet Blackout:**
  - Control room switches to voice/SMS fallback at the Communications Desk (Zone 6) to receive urgent field escalations.
  - Local Control Room Server (Zone 5) continues hosting read-only recent state cache and offline intake queue so operators can log phone/radio reports locally and reconcile upstream once WAN returns.

---

## 6. Disaster Recovery Runbooks

1. **Database Corruption / Accidental Loss:** Freeze writes (maintenance mode) -> identify last clean timestamp -> restore latest full snapshot + replay binlogs to `T - 1s` -> verify `emora:audit-verify` -> resume traffic -> log post-incident audit.
2. **Primary Host / Cloud Region Failure:** Provision replacement compute from IaC/Docker Compose -> restore DB + env secrets from vault -> point DNS/reverse proxy to recovery host -> validate S3 evidence mount & Reverb WebSockets -> notify operations leadership.
3. **Suspected Credential or Key Compromise:** Immediately revoke Sanctum tokens and active sessions -> rotate `APP_KEY`, DB/S3/AI credentials -> run `emora:audit-verify` and inspect `user_login_histories` + `evidence_access_logs` -> engage `Cybersecurity Administrator` and `Legal & Compliance Officer`.
