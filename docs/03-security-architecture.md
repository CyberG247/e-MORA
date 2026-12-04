# 03 — Cybersecurity & Tamper-Evident Audit Architecture

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Organisation:** SecureNet Infrastructure Consult Limited  
**Classification:** Internal Architecture & Security Baseline  

---

## 1. Threat Model & Operational Risk Profile

Election monitoring operations face heightened threat actors, tight operational timelines, and strict legal scrutiny. Key threat scenarios addressed by E-Mora's architecture:

| Threat Vector | Impact | Primary Architectural Mitigations |
|---|---|---|
| **Credential Compromise / Phishing** | Unauthorized access to incidents, observers, or dashboards | Mandatory TOTP MFA for control room & privileged roles, Argon2id hashing, lockout, login anomaly alerts |
| **Horizontal Privilege Escalation (IDOR / Cross-LGA Access)** | Observer or LGA coordinator reading another LGA's restricted records | UUID public IDs, policy + Eloquent global/local geographic scope enforcement (`state_id`/`lga_id`/`ward_id`), zero-trust API checks |
| **Evidence Tampering or Malware Upload** | Compromise of control-room servers or disputed evidentiary integrity | Quarantine bucket, magic-byte MIME validation, ClamAV scanning, immutable S3 originals, SHA-256 hash + chain of custody |
| **Insider Audit-Log Deletion / Silent Modification** | Undetected tampering with verification status or original submissions | Append-only `audit_logs` with SHA-256 hash chaining, immutable original report text/timestamps, DB privilege separation |
| **Lost / Seized Field Mobile Device** | Exposure of offline observations, observer contacts, or session tokens | Encrypted local SQLite (SQLCipher) keyed via Android Keystore, short-lived Sanctum tokens, remote device revocation, secure wipe on logout |
| **Lock-Screen / Channel Data Leakage** | Sensitive incident or location details exposed via SMS or push notifications | Generic reference-only push/SMS payloads; sensitive details require authenticated in-app retrieval |
| **Automated AI Overreach / Misuse** | AI declaring fraud, profiling voters, or fabricating findings | Isolated FastAPI service, advisory-only schema (`machine_generated_advisory=true`), human-review gate |
| **DDoS / Edge Exploitation** | Control room unavailability during polling/collation window | Nginx rate limiting, strict TLS 1.3, CSP/HSTS, separated internal network segments, offline-tolerant mobile queue |

---

## 2. Authentication, Session & Account Lifecycle Security

### 2.1 Password & Credential Policy
- **Hashing:** `PASSWORD_ARGON2ID` (minimum memory 64 MiB, 4 iterations, 1 thread or platform-tuned equivalent).
- **Complexity:** Minimum 12 characters (14+ recommended for admin/security roles), breached-password check, no username/email reuse, password history enforcement, forced change on temporary passwords.

### 2.2 Multi-Factor Authentication (MFA)
- **TOTP (RFC 6238)** required for all Control Room web roles (Super Admin, State Operations Director, Control Room Manager, LGA/Ward Coordinators, Incident Response, Evidence Officer, Legal & Compliance, Cybersecurity Admin, Auditor, Management Viewer).
- Recovery codes hashed at rest and single-use; MFA resets require out-of-band identity verification by a `Super Administrator` or `Cybersecurity Administrator` and generate a high-severity audit event.

### 2.3 Account Lifecycle, Lockout & Sessions
- **Approval Gate:** Newly registered observers/staff remain `pending_approval` until activated by an authorised administrator.
- **Temporary Account Expiration:** `users.expires_at` automatically invalidates temporary election-day or audit accounts via scheduled enforcement and auth middleware checks.
- **Failed-Login Protection:** Progressive throttling + temporary lockout (e.g., 5 failed attempts -> 15-minute lockout), persisted in `user_login_histories`, triggering security alerts to `Cybersecurity Administrator`.
- **Session & Token Hygiene:**
  - Web: HttpOnly, Secure, `SameSite=Lax` encrypted cookies; idle timeout (e.g., 30 minutes) and absolute lifetime (12 hours); session regeneration on login/privilege change.
  - Mobile API: Laravel Sanctum personal access tokens scoped with abilities (`mobile:observe`, `mobile:incident`, `mobile:evidence`), configurable TTL, and instant revocation via `device_registrations` or user suspension.

---

## 3. Authorization & Geographic Isolation

- **12-Role RBAC + Least Privilege:** Enforced via Laravel Policies, Gates, and Filament resource policies (never UI hiding alone). See [06 — Roles & Permissions Matrix](06-roles-and-permissions-matrix.md).
- **Geographic Boundary Enforcement:**
  - Every geo-scoped query passes through a centralized `GeographicScope` / Policy check verifying `state_id`, `lga_id`, and `ward_id`.
  - Direct API requests (`GET /api/v1/incidents/{uuid}`) targeting records outside the user's assigned LGA/Ward return `403 Forbidden` (or `404` where existence disclosure must be prevented), and the denied attempt is logged.
- **Mass Assignment & Input Validation:** Strict Laravel `FormRequest` validation on every endpoint and Filament form; `$fillable` explicitly whitelisted; `$guarded` never disabled globally.

---

## 4. Evidence Security, Malware Defense & Chain of Custody

### 4.1 Upload & Scanning Pipeline
1. **Transport & Limits:** Authenticated multipart/chunked upload over HTTPS; strict server-side size caps (e.g., 25 MB image/PDF, 100 MB MP4) enforced at both Nginx and Laravel.
2. **Type Verification:** Extension, client MIME, and **server-side magic-byte inspection** (`finfo`) must match an explicit allowlist (`image/jpeg`, `image/png`, `application/pdf`, `video/mp4`). Active content (SVG, HTML, PHP, executables, macros) is rejected.
3. **Quarantine & Malware Scan:** File lands in an isolated S3 `quarantine/` prefix (not web-accessible). A queued worker invokes **ClamAV** (`clamd`).
   - If `infected` or unreadable: file is quarantined/purged, `scan_status = 'infected'`, and a security alert is raised.
   - If `clean`: SHA-256 checksum is computed/verified, file is copied to an immutable `originals/` S3 prefix (with Object Lock / versioning where supported), and `quarantine/` object is deleted.
4. **Separate Previews:** Thumbnails or transcoded previews are stored under `previews/` with EXIF/metadata stripped as needed, while the **original file remains untouched**.
5. **Access & Custody Logging:** Original downloads use short-lived (e.g., 60-second) signed URLs or streamed policy-checked responses, writing mandatory rows to `evidence_access_logs` and `chain_of_custody_records`.

> **Legal/Forensic Note:** A SHA-256 checksum proves the file has not changed bit-for-bit since the hash was recorded by E-Mora; it does **not** independently prove the truthfulness or unedited origin of external media prior to upload.

---

## 5. Tamper-Evident Hash-Chained Audit Architecture

All security-critical and operational mutations write to `audit_logs` within the same database transaction (or a guaranteed post-commit security sink for failed auth):

- **Hash-Chain Formula:**
  ```text
  canonical_payload = JSON_CANONICAL({
      id, user_id, action, auditable_type, auditable_id,
      before_values, after_values, correlation_id, created_at_utc
  })
  entry_hash = SHA256(prev_hash || "|" || canonical_payload)
  ```
- **Genesis Anchor:** Row `1` uses `prev_hash = str_repeat('0', 64)`.
- **Immutability Controls:**
  1. Application Eloquent `AuditLog` model throws an exception on `update()` or `delete()`.
  2. Production MySQL application user is granted `SELECT, INSERT` only on `audit_logs`, `evidence_access_logs`, `chain_of_custody_records`, and `incident_status_histories` (`UPDATE` and `DELETE` revoked at DB level).
  3. Scheduled integrity verifier (`emora:audit-verify`) recomputes the chain and alerts `Cybersecurity Administrator` and `Auditor` on any break.
  4. Daily external hash-anchor digest (latest `id` + `entry_hash`) is exported to immutable off-site storage.

---

## 6. Mobile Application Security (Flutter)

- **Encrypted Local Persistence:** Offline SQLite database encrypted using SQLCipher (`sqflite_sqlcipher`), with the database encryption key generated randomly and stored in Android Keystore via `flutter_secure_storage`.
- **Network & Pinning:** HTTPS/TLS 1.2+ (TLS 1.3 preferred) enforced; Android `network_security_config.xml` blocks cleartext HTTP in production builds; optional certificate/SPKI pinning support.
- **Session & Logout:** Auto-lock PIN/biometric prompt after short inactivity; server token expiry enforced; logout wipes local Sanctum token and optionally purges synced local cache.
- **Device Integrity & Consent:** Non-blocking device security posture checks (rooted/emulator/debuggable warning reported in device metadata); GPS coordinates captured **only** when user grants OS permission and toggles location attachment on the report.
- **Privacy-Safe Push Notifications:** FCM payloads carry only opaque IDs (`incident_public_id`, `severity`); the app fetches encrypted details over authenticated TLS after user unlock.

---

## 7. Web, Network, Secrets & Vulnerability Management

- **HTTP Security Headers (Nginx + Laravel Middleware):**
  - `Strict-Transport-Security: max-age=31536000; includeSubDomains`
  - `Content-Security-Policy` restricting script/style/tile sources (`openstreetmap.org` explicitly allowlisted for Leaflet tiles, `frame-ancestors 'none'`)
  - `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`
- **CSRF / XSS / SQLi:** Laravel CSRF tokens on all web routes; Blade/Filament automatic escaping; strict Eloquent/Query Builder parameter binding; zero raw interpolated SQL.
- **Rate Limiting:** Tiered Redis/Valkey rate limiters (`auth`: 5/min/IP, `api-sync`: 60/min/user, `evidence-upload`: 20/min/user, `exports`: 10/min/user).
- **Secrets Management:** No credentials in Git or Dockerfiles. `.env` permissions `0600` on server; encryption keys (`APP_KEY`, DB credentials, S3 keys, AI internal HMAC secret) injected via environment/secrets manager and rotated post-incident or per election cycle.
- **Database Encryption at Rest:** MySQL 8 InnoDB tablespace encryption (`keyring_file` / KMS plugin in production) + LUKS volume encryption on VPS/bare-metal storage + AES-256/GPG backup encryption.
- **Dependency & Vulnerability Scanning:** Automated `composer audit`, `npm audit`, `pip-audit` (for AI service), and `flutter pub outdated`/security checks in CI/CD before release.
