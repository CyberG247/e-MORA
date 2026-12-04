# 02 — Normalized Database Schema & Entity-Relationship Diagrams

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Database Engine:** MySQL 8.0+ (`InnoDB`, `utf8mb4`, `utf8mb4_0900_ai_ci`)  
**Scope:** Multi-state capable schema, initially seeded for **Jigawa State (`JG`)** with all **27 official LGAs** (sample non-official ward/PU coordinates).

---

## 1. Schema Design Principles

1. **Normalisation & Referential Integrity:** Third Normal Form (3NF) across operational, geographic, RBAC, and evidence tables with explicit `FOREIGN KEY` constraints (`RESTRICT` on historical/audit parents, `CASCADE` only on pure pivot/child composition rows where appropriate).
2. **Dual Identifiers:** Internal `BIGINT UNSIGNED AUTO_INCREMENT` primary keys for compact clustered index joins, paired with public `CHAR(36)` UUIDs (`public_id`) or `client_uuid` where external API exposure or mobile offline idempotency is required—preventing sequential ID enumeration.
3. **Selective Soft Deletes & Immutability:**
   - Soft deletes (`deleted_at`) are permitted **only** on recoverable operational/configuration entities (`users`, `states`, `local_government_areas`, `wards`, `polling_units`, `observer_profiles`, `incident_categories`, `operational_announcements`).
   - **Strictly append-only (no `deleted_at`, no `UPDATE`/`DELETE` in app logic):** `audit_logs`, `evidence_access_logs`, `chain_of_custody_records`, `incident_status_histories`, `user_login_histories`, `synchronisation_logs`, `review_records`.
   - **Original Content Preservation:** `observations.description`, `observations.original_captured_at`, `incidents.original_reported_at`, `evidence_files.original_storage_path`, `evidence_files.sha256_hash`, and `result_document_submissions.original_evidence_file_id` are immutable after creation.
4. **Transactions:** Multi-table state changes (observer onboarding, incident status transitions, evidence ingest + initial custody record, result transcription lock, mobile sync batch ingest) execute inside `DB::transaction()`.
5. **Data Minimisation & Retention:**
   - No voter choices, political preferences, or non-essential citizen PII are stored anywhere.
   - `observer_profiles.emergency_contact_encrypted` uses Laravel authenticated application encryption (`Crypt::encryptString`).
   - Retention schedules are governed by `system_settings` and `Compliance` policies (e.g., transient sync logs 90 days; login histories 365 days; election cycle operational/audit records retained per legal counsel schedule, minimum 3–7 years or statutory archive).

---

## 2. Domain ER Diagrams

### 2.1 Identity, RBAC & Geographic Hierarchy

```mermaid
erDiagram
    STATES ||--o{ LOCAL_GOVERNMENT_AREAS : "contains"
    LOCAL_GOVERNMENT_AREAS ||--o{ WARDS : "contains"
    WARDS ||--o{ POLLING_UNITS : "contains"

    STATES ||--o{ USERS : "scopes"
    LOCAL_GOVERNMENT_AREAS ||--o{ USERS : "scopes"
    WARDS ||--o{ USERS : "scopes"

    USERS ||--o{ USER_LOGIN_HISTORIES : "logs"
    USERS ||--o{ DEVICE_REGISTRATIONS : "registers"
    USERS ||--o| OBSERVER_PROFILES : "has_profile"
    USERS ||--o{ MODEL_HAS_ROLES : "assigned"
    ROLES ||--o{ MODEL_HAS_ROLES : "grants"
    ROLES ||--o{ ROLE_HAS_PERMISSIONS : "includes"
    PERMISSIONS ||--o{ ROLE_HAS_PERMISSIONS : "defines"

    OBSERVER_PROFILES ||--o{ OBSERVER_ASSIGNMENTS : "deployed_via"
    OBSERVER_PROFILES ||--o{ TRAINING_RECORDS : "completes"
    POLLING_UNITS ||--o{ OBSERVER_ASSIGNMENTS : "hosts"
```

### 2.2 Observations, Incidents, Evidence & Result Document Review

```mermaid
erDiagram
    OBSERVER_PROFILES ||--o{ OBSERVATIONS : "submits"
    POLLING_UNITS ||--o{ OBSERVATIONS : "located_at"

    INCIDENT_CATEGORIES ||--o{ INCIDENTS : "classifies"
    USERS ||--o{ INCIDENTS : "reports"
    WARDS ||--o{ INCIDENTS : "occurs_in"
    INCIDENTS ||--o{ INCIDENT_ASSIGNMENTS : "assigned_to"
    INCIDENTS ||--o{ INCIDENT_COMMENTS : "has_notes"
    INCIDENTS ||--o{ INCIDENT_STATUS_HISTORIES : "tracks"

    USERS ||--o{ EVIDENCE_FILES : "uploads"
    INCIDENTS ||--o{ EVIDENCE_FILES : "supported_by"
    OBSERVATIONS ||--o{ EVIDENCE_FILES : "supported_by"
    EVIDENCE_FILES ||--o{ EVIDENCE_ACCESS_LOGS : "audited_by"
    EVIDENCE_FILES ||--o{ CHAIN_OF_CUSTODY_RECORDS : "custody_of"

    EVIDENCE_FILES ||--o{ RESULT_DOCUMENT_SUBMISSIONS : "original_scan"
    RESULT_DOCUMENT_SUBMISSIONS ||--o{ RESULT_DOCUMENT_ENTRIES : "transcribes"
    RESULT_DOCUMENT_SUBMISSIONS ||--o{ REVIEW_RECORDS : "reviewed_in"
    INCIDENTS ||--o{ REVIEW_RECORDS : "reviewed_in"
```

### 2.3 Governance, Audit, Notifications & Offline Synchronisation

```mermaid
erDiagram
    USERS ||--o{ AUDIT_LOGS : "performs"
    USERS ||--o{ NOTIFICATIONS : "receives"
    USERS ||--o{ OPERATIONAL_ANNOUNCEMENTS : "publishes"
    USERS ||--o{ SYNCHRONISATION_LOGS : "syncs"
    DEVICE_REGISTRATIONS ||--o{ SYNCHRONISATION_LOGS : "originates_from"
    USERS ||--o{ SYSTEM_SETTINGS : "updates"
```

---

## 3. Complete 30-Table Schema Specification

### 3.1 Identity, Access Control & Sessions (Tables 1–7)

#### 1. `users`
| Column | Type | Constraints / Notes |
|---|---|---|
| `id` | `BIGINT UNSIGNED` | PK, auto-increment |
| `public_id` | `CHAR(36)` | `UNIQUE`, UUIDv4 for API/URLs |
| `name` | `VARCHAR(150)` | `NOT NULL` |
| `email` | `VARCHAR(190)` | `UNIQUE`, `NOT NULL` |
| `phone` | `VARCHAR(30)` | `UNIQUE`, `NULLABLE` |
| `password` | `VARCHAR(255)` | `NOT NULL` (Argon2id hash) |
| `mfa_secret` | `TEXT` | `NULLABLE` (encrypted TOTP secret) |
| `mfa_recovery_codes` | `TEXT` | `NULLABLE` (encrypted JSON) |
| `mfa_confirmed_at` | `TIMESTAMP` | `NULLABLE` |
| `account_status` | `ENUM('pending_approval','active','suspended','expired','deactivated')` | `NOT NULL`, default `'pending_approval'`, indexed |
| `approved_by` | `BIGINT UNSIGNED` | `NULLABLE`, FK -> `users.id` |
| `approved_at` | `TIMESTAMP` | `NULLABLE` |
| `expires_at` | `TIMESTAMP` | `NULLABLE` (temporary user expiration), indexed |
| `failed_login_attempts` | `SMALLINT UNSIGNED` | `NOT NULL`, default `0` |
| `locked_until` | `TIMESTAMP` | `NULLABLE` |
| `password_changed_at` | `TIMESTAMP` | `NULLABLE` |
| `last_login_at` | `TIMESTAMP` | `NULLABLE` |
| `last_login_ip` | `VARCHAR(45)` | `NULLABLE` |
| `assigned_state_id` | `BIGINT UNSIGNED` | `NULLABLE`, FK -> `states.id` |
| `assigned_lga_id` | `BIGINT UNSIGNED` | `NULLABLE`, FK -> `local_government_areas.id` |
| `assigned_ward_id` | `BIGINT UNSIGNED` | `NULLABLE`, FK -> `wards.id` |
| `notification_preferences` | `JSON` | `NULLABLE` |
| `remember_token` | `VARCHAR(100)` | `NULLABLE` |
| `created_at`, `updated_at`, `deleted_at` | `TIMESTAMP` | Standard timestamps + soft delete |

#### 2. `roles`
- `id` (`BIGINT UNSIGNED` PK), `name` (`VARCHAR(100)` `UNIQUE`), `guard_name` (`VARCHAR(50)` default `'web'`), `description` (`VARCHAR(255)`), `geo_scope_level` (`ENUM('national','state','lga','ward','polling_unit','self')`), `created_at`, `updated_at`.

#### 3. `permissions`
- `id` (`BIGINT UNSIGNED` PK), `name` (`VARCHAR(150)` `UNIQUE`), `guard_name` (`VARCHAR(50)` default `'web'`), `module` (`VARCHAR(60)`, indexed), `created_at`, `updated_at`.

#### 4. `role_has_permissions`
- `permission_id` (`BIGINT UNSIGNED` FK -> `permissions.id` CASCADE), `role_id` (`BIGINT UNSIGNED` FK -> `roles.id` CASCADE), composite PK `(permission_id, role_id)`.

#### 5. `model_has_roles`
- `role_id` (`BIGINT UNSIGNED` FK -> `roles.id` CASCADE), `model_type` (`VARCHAR(150)`), `model_id` (`BIGINT UNSIGNED`), composite PK `(role_id, model_id, model_type)`, index `(model_id, model_type)`.

#### 6. `model_has_permissions`
- `permission_id` (`BIGINT UNSIGNED` FK -> `permissions.id` CASCADE), `model_type` (`VARCHAR(150)`), `model_id` (`BIGINT UNSIGNED`), composite PK `(permission_id, model_id, model_type)`, index `(model_id, model_type)`.

#### 7. `user_login_histories` *(Append-Only)*
- `id` (`BIGINT UNSIGNED` PK), `user_id` (`BIGINT UNSIGNED NULL` FK -> `users.id` SET NULL), `attempted_identifier` (`VARCHAR(190)`), `outcome` (`ENUM('success','failed_password','failed_mfa','locked','expired','suspended')`, indexed), `ip_address` (`VARCHAR(45)`), `user_agent` (`VARCHAR(512)`), `device_registration_id` (`BIGINT UNSIGNED NULL` FK -> `device_registrations.id`), `correlation_id` (`CHAR(36)`), `created_at` (`TIMESTAMP`, indexed).

---

### 3.2 Geographic Hierarchy (Tables 8–11)

#### 8. `states`
- `id` (`BIGINT UNSIGNED` PK), `code` (`VARCHAR(16)` `UNIQUE`, e.g., `JG`), `name` (`VARCHAR(120)` `UNIQUE`), `is_active` (`BOOLEAN` default `false`, indexed), `center_lat` (`DECIMAL(10,7)`), `center_lng` (`DECIMAL(10,7)`), `data_source` (`VARCHAR(190)`), `source_reference` (`VARCHAR(255)`), `verification_status` (`ENUM('unverified','source_verified','disputed')` default `'unverified'`), `created_at`, `updated_at`, `deleted_at`.

#### 9. `local_government_areas`
- `id` (`BIGINT UNSIGNED` PK), `state_id` (`BIGINT UNSIGNED` FK -> `states.id` RESTRICT), `code` (`VARCHAR(32)`), `name` (`VARCHAR(120)`), `center_lat` (`DECIMAL(10,7) NULL`), `center_lng` (`DECIMAL(10,7) NULL`), `data_source` (`VARCHAR(190)`), `source_reference` (`VARCHAR(255)`), `verification_status` (`ENUM('unverified','source_verified','disputed')`), `created_at`, `updated_at`, `deleted_at`.
- Constraints: `UNIQUE (state_id, code)`, `UNIQUE (state_id, name)`.

#### 10. `wards`
- `id` (`BIGINT UNSIGNED` PK), `lga_id` (`BIGINT UNSIGNED` FK -> `local_government_areas.id` RESTRICT), `code` (`VARCHAR(32)`), `name` (`VARCHAR(150)`), `center_lat` (`DECIMAL(10,7) NULL`), `center_lng` (`DECIMAL(10,7) NULL`), `data_source` (`VARCHAR(190)`), `source_reference` (`VARCHAR(255)`), `verification_status` (`ENUM('unverified','source_verified','disputed')`), `created_at`, `updated_at`, `deleted_at`.
- Constraints: `UNIQUE (lga_id, code)`.

#### 11. `polling_units`
- `id` (`BIGINT UNSIGNED` PK), `ward_id` (`BIGINT UNSIGNED` FK -> `wards.id` RESTRICT), `code` (`VARCHAR(40)`), `name` (`VARCHAR(200)`), `latitude` (`DECIMAL(10,7) NULL`), `longitude` (`DECIMAL(10,7) NULL`), `location_notes` (`VARCHAR(255) NULL`), `data_source` (`VARCHAR(190)`), `source_reference` (`VARCHAR(255)`), `verification_status` (`ENUM('unverified','source_verified','disputed')`), `is_active` (`BOOLEAN` default `true`), `created_at`, `updated_at`, `deleted_at`.
- Constraints: `UNIQUE (ward_id, code)`, index `(latitude, longitude)`.

---

### 3.3 Observer Management & Training (Tables 12–14)

#### 12. `observer_profiles`
- `id` (`BIGINT UNSIGNED` PK), `user_id` (`BIGINT UNSIGNED UNIQUE` FK -> `users.id` RESTRICT), `observer_code` (`VARCHAR(40) UNIQUE`, e.g., `EMR-JG-0001`), `state_id` (`BIGINT UNSIGNED` FK -> `states.id`), `lga_id` (`BIGINT UNSIGNED` FK -> `local_government_areas.id`), `ward_id` (`BIGINT UNSIGNED NULL` FK -> `wards.id`), `polling_unit_id` (`BIGINT UNSIGNED NULL` FK -> `polling_units.id`), `coordinator_user_id` (`BIGINT UNSIGNED NULL` FK -> `users.id`), `training_status` (`ENUM('not_started','in_progress','completed','expired')`, indexed), `operational_status` (`ENUM('pending','active','inactive','suspended','reassigned')`, indexed), `emergency_contact_encrypted` (`TEXT NULL`), `onboarded_at` (`TIMESTAMP NULL`), `approved_by` (`BIGINT UNSIGNED NULL` FK -> `users.id`), `approved_at` (`TIMESTAMP NULL`), `created_at`, `updated_at`, `deleted_at`.

#### 13. `observer_assignments`
- `id` (`BIGINT UNSIGNED` PK), `observer_profile_id` (`BIGINT UNSIGNED` FK -> `observer_profiles.id`), `state_id` (`BIGINT UNSIGNED` FK -> `states.id`), `lga_id` (`BIGINT UNSIGNED` FK -> `local_government_areas.id`), `ward_id` (`BIGINT UNSIGNED NULL` FK -> `wards.id`), `polling_unit_id` (`BIGINT UNSIGNED NULL` FK -> `polling_units.id`), `assigned_by` (`BIGINT UNSIGNED` FK -> `users.id`), `supervisor_user_id` (`BIGINT UNSIGNED NULL` FK -> `users.id`), `effective_from` (`TIMESTAMP`), `effective_to` (`TIMESTAMP NULL`), `is_current` (`BOOLEAN` default `true`, indexed), `notes` (`TEXT NULL`), `created_at`, `updated_at`.

#### 14. `training_records`
- `id` (`BIGINT UNSIGNED` PK), `observer_profile_id` (`BIGINT UNSIGNED` FK -> `observer_profiles.id`), `module_name` (`VARCHAR(150)`), `status` (`ENUM('enrolled','completed','failed','certified')`), `score` (`DECIMAL(5,2) NULL`), `completed_at` (`TIMESTAMP NULL`), `expires_at` (`TIMESTAMP NULL`), `verified_by` (`BIGINT UNSIGNED NULL` FK -> `users.id`), `certificate_ref` (`VARCHAR(100) NULL`), `created_at`, `updated_at`.

---

### 3.4 Observations & Incidents (Tables 15–20)

#### 15. `observations`
- `id` (`BIGINT UNSIGNED` PK), `public_id` (`CHAR(36) UNIQUE`), `client_uuid` (`CHAR(36) UNIQUE` — idempotency key from mobile), `observer_profile_id` (`BIGINT UNSIGNED` FK -> `observer_profiles.id`), `user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `state_id` (`BIGINT UNSIGNED` FK -> `states.id`), `lga_id` (`BIGINT UNSIGNED` FK -> `local_government_areas.id`), `ward_id` (`BIGINT UNSIGNED NULL` FK -> `wards.id`), `polling_unit_id` (`BIGINT UNSIGNED NULL` FK -> `polling_units.id`), `category` (`VARCHAR(80)`, indexed), `urgency` (`ENUM('low','medium','high','critical')`, indexed), `description` (`TEXT` — immutable original text), `original_captured_at` (`TIMESTAMP` — immutable device/submit time), `received_at` (`TIMESTAMP`), `latitude` (`DECIMAL(10,7) NULL`), `longitude` (`DECIMAL(10,7) NULL`), `location_consent_granted` (`BOOLEAN` default `false`), `verification_status` (`ENUM('submitted','unverified_allegation','under_review','corroborated_observation','verified_finding','referred_to_authority','closed')` default `'submitted'`, indexed), `is_internal_non_official` (`BOOLEAN` default `true`), `ai_advisory_payload` (`JSON NULL`), `created_at`, `updated_at`.
- Indexes: `(state_id, lga_id, verification_status, original_captured_at)`, `(observer_profile_id, created_at)`.

#### 16. `incident_categories`
- `id` (`BIGINT UNSIGNED` PK), `slug` (`VARCHAR(80) UNIQUE`), `name` (`VARCHAR(120)`), `description` (`TEXT NULL`), `default_severity` (`ENUM('low','medium','high','critical')`), `default_sla_minutes` (`INT UNSIGNED`), `requires_legal_review` (`BOOLEAN` default `false`), `is_active` (`BOOLEAN` default `true`), `created_at`, `updated_at`, `deleted_at`.

#### 17. `incidents`
- `id` (`BIGINT UNSIGNED` PK), `public_id` (`CHAR(36) UNIQUE`), `reference_code` (`VARCHAR(40) UNIQUE`, e.g., `EMR-INC-2026-00001`), `client_uuid` (`CHAR(36) UNIQUE`), `incident_category_id` (`BIGINT UNSIGNED` FK -> `incident_categories.id`), `reporter_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `observer_profile_id` (`BIGINT UNSIGNED NULL` FK -> `observer_profiles.id`), `state_id` (`BIGINT UNSIGNED` FK -> `states.id`), `lga_id` (`BIGINT UNSIGNED` FK -> `local_government_areas.id`), `ward_id` (`BIGINT UNSIGNED NULL` FK -> `wards.id`), `polling_unit_id` (`BIGINT UNSIGNED NULL` FK -> `polling_units.id`), `title` (`VARCHAR(200)`), `description` (`TEXT` — immutable original text), `severity` (`ENUM('low','medium','high','critical')`, indexed), `lifecycle_status` (`ENUM('submitted','received','assigned','under_review','verified','unverified','escalated','resolved','closed')` default `'submitted'`, indexed), `verification_status` (`ENUM('submitted','unverified_allegation','under_review','corroborated_observation','verified_finding','referred_to_authority','closed')` default `'submitted'`, indexed), `people_affected_aggregate` (`INT UNSIGNED NULL`), `immediate_safety_concern` (`BOOLEAN` default `false`, indexed), `requested_response` (`TEXT NULL`), `latitude` (`DECIMAL(10,7) NULL`), `longitude` (`DECIMAL(10,7) NULL`), `location_consent_granted` (`BOOLEAN` default `false`), `original_reported_at` (`TIMESTAMP`), `received_at` (`TIMESTAMP`), `sla_due_at` (`TIMESTAMP NULL`, indexed), `resolved_at` (`TIMESTAMP NULL`), `resolution_notes` (`TEXT NULL`), `closure_approved_by` (`BIGINT UNSIGNED NULL` FK -> `users.id`), `closure_approved_at` (`TIMESTAMP NULL`), `is_internal_non_official` (`BOOLEAN` default `true`), `ai_advisory_payload` (`JSON NULL`), `created_at`, `updated_at`.
- Composite indexes: `(state_id, lga_id, lifecycle_status, severity)`, `(verification_status, created_at)`.

#### 18. `incident_assignments`
- `id` (`BIGINT UNSIGNED` PK), `incident_id` (`BIGINT UNSIGNED` FK -> `incidents.id` CASCADE), `assigned_to_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `assigned_by_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `role_context` (`VARCHAR(80)`), `assigned_at` (`TIMESTAMP`), `unassigned_at` (`TIMESTAMP NULL`), `is_active` (`BOOLEAN` default `true`, indexed), `notes` (`TEXT NULL`), `created_at`, `updated_at`.

#### 19. `incident_comments`
- `id` (`BIGINT UNSIGNED` PK), `incident_id` (`BIGINT UNSIGNED` FK -> `incidents.id` CASCADE), `user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `visibility` (`ENUM('internal','compliance','observer_reply')` default `'internal'`), `body` (`TEXT`), `created_at`, `updated_at`.

#### 20. `incident_status_histories` *(Append-Only)*
- `id` (`BIGINT UNSIGNED` PK), `incident_id` (`BIGINT UNSIGNED` FK -> `incidents.id`), `changed_by_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `from_lifecycle_status` (`VARCHAR(40) NULL`), `to_lifecycle_status` (`VARCHAR(40)`), `from_verification_status` (`VARCHAR(40) NULL`), `to_verification_status` (`VARCHAR(40)`), `reason` (`TEXT NULL`), `correlation_id` (`CHAR(36)`), `created_at` (`TIMESTAMP`, indexed).

---

### 3.5 Evidence Management & Chain of Custody (Tables 21–23)

#### 21. `evidence_files`
- `id` (`BIGINT UNSIGNED` PK), `public_id` (`CHAR(36) UNIQUE`), `client_uuid` (`CHAR(36) NULL UNIQUE`), `uploader_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `state_id` (`BIGINT UNSIGNED` FK -> `states.id`), `lga_id` (`BIGINT UNSIGNED` FK -> `local_government_areas.id`), `observation_id` (`BIGINT UNSIGNED NULL` FK -> `observations.id`), `incident_id` (`BIGINT UNSIGNED NULL` FK -> `incidents.id`), `original_filename` (`VARCHAR(255)`), `mime_type` (`VARCHAR(100)`), `detected_magic_mime` (`VARCHAR(100)`), `size_bytes` (`BIGINT UNSIGNED`), `sha256_hash` (`CHAR(64)`, indexed), `hash_recorded_at` (`TIMESTAMP`), `quarantine_path` (`VARCHAR(500) NULL`), `original_storage_path` (`VARCHAR(500)` — immutable once promoted), `preview_storage_path` (`VARCHAR(500) NULL` — separate derivative), `scan_status` (`ENUM('pending','scanning','clean','infected','rejected')` default `'pending'`, indexed), `scan_engine` (`VARCHAR(80) NULL`), `scanned_at` (`TIMESTAMP NULL`), `description` (`TEXT NULL`), `captured_at` (`TIMESTAMP NULL`), `uploaded_at` (`TIMESTAMP`), `is_locked` (`BOOLEAN` default `true`), `created_at`, `updated_at`.

#### 22. `evidence_access_logs` *(Append-Only)*
- `id` (`BIGINT UNSIGNED` PK), `evidence_file_id` (`BIGINT UNSIGNED` FK -> `evidence_files.id`), `user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `access_type` (`ENUM('view_metadata','view_preview','download_original','export_bundle','verify_hash')`, indexed), `ip_address` (`VARCHAR(45)`), `user_agent` (`VARCHAR(512)`), `justification` (`VARCHAR(255) NULL`), `correlation_id` (`CHAR(36)`), `created_at` (`TIMESTAMP`, indexed).

#### 23. `chain_of_custody_records` *(Append-Only)*
- `id` (`BIGINT UNSIGNED` PK), `evidence_file_id` (`BIGINT UNSIGNED` FK -> `evidence_files.id`), `actor_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `custody_event` (`ENUM('ingested','malware_scanned','promoted_immutable','preview_generated','reviewed','hash_verified','exported','referred')`, indexed), `sha256_at_event` (`CHAR(64)`), `storage_location` (`VARCHAR(255)`), `notes` (`TEXT NULL`), `correlation_id` (`CHAR(36)`), `created_at` (`TIMESTAMP`, indexed).

---

### 3.6 Result Document Observation & Review (Tables 24–26)

#### 24. `result_document_submissions`
- `id` (`BIGINT UNSIGNED` PK), `public_id` (`CHAR(36) UNIQUE`), `evidence_file_id` (`BIGINT UNSIGNED` FK -> `evidence_files.id` RESTRICT), `submitted_by_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `state_id` (`BIGINT UNSIGNED` FK -> `states.id`), `lga_id` (`BIGINT UNSIGNED` FK -> `local_government_areas.id`), `ward_id` (`BIGINT UNSIGNED` FK -> `wards.id`), `polling_unit_id` (`BIGINT UNSIGNED NULL` FK -> `polling_units.id`), `stated_location_text` (`VARCHAR(255)`), `stated_source` (`VARCHAR(150)`), `document_type` (`VARCHAR(80)`), `received_at` (`TIMESTAMP`), `verification_status` (`ENUM('submitted','unverified_allegation','under_review','corroborated_observation','verified_finding','referred_to_authority','closed')` default `'submitted'`, indexed), `discrepancy_flagged` (`BOOLEAN` default `false`, indexed), `discrepancy_summary` (`TEXT NULL`), `is_official_result` (`BOOLEAN` default `false` — enforced `false` by check/app invariant), `created_at`, `updated_at`.

#### 25. `result_document_entries`
- `id` (`BIGINT UNSIGNED` PK), `submission_id` (`BIGINT UNSIGNED` FK -> `result_document_submissions.id` CASCADE), `entry_key` (`VARCHAR(100)` — e.g., party acronym or form line), `entry_label` (`VARCHAR(150)`), `recorded_value_raw` (`VARCHAR(60)` — exact transcription string), `recorded_numeric_value` (`INT UNSIGNED NULL`), `transcribed_by_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `transcription_notes` (`VARCHAR(255) NULL`), `created_at`, `updated_at`.
- Constraints: `UNIQUE (submission_id, entry_key)`.

#### 26. `review_records` *(Append-Only Human Review Trail)*
- `id` (`BIGINT UNSIGNED` PK), `reviewable_type` (`VARCHAR(150)`), `reviewable_id` (`BIGINT UNSIGNED`), `reviewer_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `previous_status` (`VARCHAR(60)`), `new_status` (`VARCHAR(60)`), `decision` (`ENUM('comment','corroborate','verify','flag_discrepancy','refer','reject_to_unverified','close')`), `rationale` (`TEXT`), `ai_advisory_referenced` (`BOOLEAN` default `false`), `correlation_id` (`CHAR(36)`), `created_at` (`TIMESTAMP`).
- Index: `(reviewable_type, reviewable_id, created_at)`.

---

### 3.7 Notifications, Tamper-Evident Audit, Settings & Mobile Sync (Tables 27–31)

#### 27. `notifications`
- `id` (`CHAR(36)` PK — Laravel UUID notification PK), `type` (`VARCHAR(200)`), `notifiable_type` (`VARCHAR(150)`), `notifiable_id` (`BIGINT UNSIGNED`), `channel` (`ENUM('database','broadcast','email','push','sms')`), `data` (`JSON`), `read_at` (`TIMESTAMP NULL`), `created_at`, `updated_at`. Index: `(notifiable_type, notifiable_id, read_at)`.

#### 28. `audit_logs` *(Append-Only Hash-Chained Ledger)*
- `id` (`BIGINT UNSIGNED` PK), `user_id` (`BIGINT UNSIGNED NULL` FK -> `users.id` RESTRICT), `action` (`VARCHAR(120)`, indexed), `auditable_type` (`VARCHAR(150) NULL`), `auditable_id` (`BIGINT UNSIGNED NULL`), `before_values` (`JSON NULL`), `after_values` (`JSON NULL`), `metadata` (`JSON NULL`), `correlation_id` (`CHAR(36)`, indexed), `ip_address` (`VARCHAR(45) NULL`), `user_agent` (`VARCHAR(512) NULL`), `prev_hash` (`CHAR(64)` — genesis `'0' * 64` for row 1), `entry_hash` (`CHAR(64) UNIQUE`), `created_at` (`TIMESTAMP(6)`, indexed).
- Index: `(auditable_type, auditable_id, created_at)`.

#### 29. `system_settings`
- `id` (`BIGINT UNSIGNED` PK), `group` (`VARCHAR(80)`), `key` (`VARCHAR(120) UNIQUE`), `value` (`JSON`), `is_encrypted` (`BOOLEAN` default `false`), `description` (`VARCHAR(255) NULL`), `updated_by_user_id` (`BIGINT UNSIGNED NULL` FK -> `users.id`), `created_at`, `updated_at`.

#### 30. `operational_announcements`
- `id` (`BIGINT UNSIGNED` PK), `title` (`VARCHAR(200)`), `body` (`TEXT`), `severity` (`ENUM('info','advisory','urgent','maintenance')`), `target_state_id` (`BIGINT UNSIGNED NULL` FK -> `states.id`), `target_lga_id` (`BIGINT UNSIGNED NULL` FK -> `local_government_areas.id`), `target_roles` (`JSON NULL`), `published_by_user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `published_at` (`TIMESTAMP NULL`), `expires_at` (`TIMESTAMP NULL`), `created_at`, `updated_at`, `deleted_at`.

#### 31. `device_registrations`
- `id` (`BIGINT UNSIGNED` PK), `user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `device_identifier_hash` (`CHAR(64)`), `device_name` (`VARCHAR(120)`), `platform` (`ENUM('android','ios','web')` default `'android'`), `os_version` (`VARCHAR(40) NULL`), `app_version` (`VARCHAR(40) NULL`), `push_token_encrypted` (`TEXT NULL`), `approval_status` (`ENUM('pending','approved','revoked')` default `'pending'`, indexed), `approved_by` (`BIGINT UNSIGNED NULL` FK -> `users.id`), `last_seen_at` (`TIMESTAMP NULL`), `revoked_at` (`TIMESTAMP NULL`), `created_at`, `updated_at`.
- Constraint: `UNIQUE (user_id, device_identifier_hash)`.

#### 32. `synchronisation_logs` *(Append-Only)*
- `id` (`BIGINT UNSIGNED` PK), `user_id` (`BIGINT UNSIGNED` FK -> `users.id`), `device_registration_id` (`BIGINT UNSIGNED NULL` FK -> `device_registrations.id`), `batch_uuid` (`CHAR(36) UNIQUE`), `client_uuid` (`CHAR(36) NULL`, indexed), `entity_type` (`VARCHAR(60)`), `items_received` (`INT UNSIGNED`), `items_accepted` (`INT UNSIGNED`), `items_deduplicated` (`INT UNSIGNED`), `items_rejected` (`INT UNSIGNED`), `error_summary` (`JSON NULL`), `started_at` (`TIMESTAMP`), `completed_at` (`TIMESTAMP NULL`), `created_at` (`TIMESTAMP`).

*(Note: All 28 explicitly requested domain tables plus Spatie RBAC pivot tables and `user_login_histories` are accounted for across these 32 normalized tables.)*
