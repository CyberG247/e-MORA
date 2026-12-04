# 01 — System Architecture & Requirements Specification

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Tagline:** *Situational Awareness. Responsible Reporting. Secure Operations.*  
**Organisation:** SecureNet Infrastructure Consult Limited  
**Document Version:** 1.0 (Phase 1 Baseline)  
**Initial Deployment Scope:** Single Nigerian state (**Jigawa State** across all **27 Local Government Areas**, with sample non-official ward/polling-unit coordinates), architected for multi-state and nationwide expansion.

---

## 1. Purpose & Legal/Ethical Boundaries

### 1.1 Operational Purpose
**E-Mora (Election Monitoring, Observation, Reporting & Analysis)** is an enterprise platform built for a political party operating an internal election monitoring, field observation, incident escalation, evidence custody, and situational awareness programme in Nigeria. It unifies field observers, ward/LGA coordinators, incident response officers, evidence officers, legal/compliance reviewers, and executive leadership within strict access and verification boundaries.

### 1.2 Non-Negotiable Legal & Ethical Guardrails
E-Mora is strictly an **internal party-operated observation platform**. By architecture and policy, the platform **must not**:
1. Replace the Independent National Electoral Commission (INEC) or any official electoral body.
2. Interfere with official accreditation, voting, counting, collation, or result declaration.
3. Enable voter intimidation, coercion, suppression, harassment, or manipulation.
4. Collect citizens' individual voting choices, ballot preferences, or voter-profiling attributes.
5. Conduct unauthorised surveillance or collect unnecessary personal data (data minimisation).
6. Publish unverified allegations as established facts, or present party-submitted figures as certified/official results.
7. Modify official election records or imitate official INEC branding/visual motifs.

### 1.3 Mandatory Verification & Labelling Standards
- Every observation, incident, result document submission, dashboard metric, and exported report **must** display an explicit **"INTERNAL PARTY OBSERVATION — NON-OFFICIAL DATA"** notice.
- Every report must carry one of seven explicit verification states (`submitted`, `unverified_allegation`, `under_review`, `corroborated_observation`, `verified_finding`, `referred_to_authority`, `closed`).
- Sensitive reports, escalations, and external referrals **require human review** recorded in `review_records`.
- Qualified Nigerian electoral law (**Electoral Act 2022**), privacy (**Nigeria Data Protection Act 2023 — NDPA**), and cybersecurity (**Cybercrimes Prohibition, Prevention, etc. Act**) legal & Data Protection Officer (DPO) sign-off is required before live operational deployment.

### 1.4 Visual Identity & Nigerian Green-White Civic Enterprise Palette
- **Theme Tokens:** Primary National Green (`#008751`), Deep Forest (`#005A36`), Crisp White (`#FFFFFF`), Warm Neutral (`#F6F9F7`), Dark Command Surface (`#0B1510`), Advisory Gold (`#B4821E`), Critical Crimson (`#DC2626`).
- **Anti-Impersonation Guardrail:** Despite using the Nigerian green-white civic enterprise palette, every web view, mobile header, GIS overlay, and exported report displays a persistent non-official banner (*"E-Mora — Internal Party Observation System • Non-Official Data (Not Affiliated with INEC)"*) and uses zero INEC or federal government seals/emblems.

---

## 2. System Context & Component Architecture (Components A–K)

The E-Mora architecture separates presentation, API transport, domain business logic, database persistence, immutable object storage, real-time messaging, optional advisory AI, and observability/DR services.

```mermaid
flowchart TB
    subgraph Field["Field & Mobile Layer"]
        MOB["D. Flutter Field Observer App<br/>(Android-first, Offline Encrypted SQLite)"]
    end

    subgraph Web["Control Room & Web Clients"]
        WEB["C. Filament Admin & Command UI<br/>(6 Role-Specific Dashboards + G. Leaflet GIS)"]
    end

    subgraph Edge["Network Edge & Reverse Proxy"]
        NGX["Nginx Reverse Proxy & TLS 1.3<br/>(Rate Limiting, CSP, HSTS, WAF Headers)"]
    end

    subgraph Core["Central Application Platform (Laravel 12)"]
        API["E. REST API v1 (Sanctum + FormRequests)"]
        DOM["A. Domain Services, Policies & Audit Engine"]
        QUE["Laravel Queues & Workers"]
        REV["F. Laravel Reverb (WebSocket Server)"]
    end

    subgraph Data["Data & Evidence Persistence"]
        SQL[("B. MySQL 8 Database<br/>(30 Normalized Tables)")]
        RED[("Redis / Valkey<br/>(Cache, Queues, PubSub, Rate Limits)")]
        S3[("H. S3-Compatible Object Storage<br/>(Quarantine -> Malware Scan -> Immutable Originals)")]
    end

    subgraph OptionalAI["Advisory Intelligence (Internal Only)"]
        AI["I. Python FastAPI AI Microservice<br/>(Categorise, Summarise, Dedup, Translate, Anomaly Flag)"]
    end

    subgraph Ops["Operations, Monitoring & Continuity"]
        MON["J. Central Monitoring & Structured Logs"]
        BKP["K. Encrypted Backup & Off-Site DR Service"]
    end

    MOB -->|"HTTPS/TLS + Sanctum Token + Idempotent Sync"| NGX
    WEB -->|"HTTPS/TLS + Session/MFA + WSS"| NGX
    NGX --> API
    NGX --> WEB
    NGX --> REV
    API --> DOM
    WEB --> DOM
    DOM --> SQL
    DOM --> RED
    DOM --> QUE
    QUE --> REV
    QUE --> S3
    QUE -->|"Internal mTLS/Token, Advisory Only"| AI
    DOM --> MON
    SQL --> BKP
    S3 --> BKP
```

### Component Inventory (A–K)
| ID | Component | Technology | Responsibility |
|---|---|---|---|
| **A** | Central Application | Laravel 12 (PHP 8.3+) | Modular domain services, validation, transactions, RBAC Policies, tamper-evident hash-chained audit logging |
| **B** | Relational Database | MySQL 8 (`InnoDB`) | Normalized multi-state operational, geographic, observer, incident, evidence custody, result-review, and audit tables |
| **C** | Administration Interface | Filament + Tailwind CSS | 6 role-scoped command dashboards, CRUD resources, review queues, approval workflows, export builders |
| **D** | Field Observer App | Flutter (Android-first) | 10 screens, encrypted local storage, offline capture, background sync, consented GPS, secure upload |
| **E** | REST API | Laravel Sanctum + JSON API v1 | Versioned mobile/integration endpoints with idempotency keys (`client_uuid`), rate limits, and standardized error envelopes |
| **F** | Real-Time & Notifications | Laravel Reverb + Queue Workers | Live dashboard updates, incident escalation alerts, in-app, email, push (FCM), optional SMS gateway |
| **G** | GIS & Mapping Module | Leaflet + OpenStreetMap tiles | State/LGA/Ward/PU hierarchy visualization, clustering, coverage gap overlays, role-based coordinate redaction |
| **H** | Evidence Storage Service | S3-compatible (MinIO / S3) + ClamAV | Quarantine upload, MIME/magic-byte check, malware scan, SHA-256 checksum, WORM-style original retention, separate previews |
| **I** | Optional AI Microservice | Python FastAPI | Strictly advisory NLP: categorisation, summarisation, duplicate detection, Nigerian language translation assistance, anomaly flagging |
| **J** | Monitoring & Logging | Structured JSON logs + `/health` probes | Application health, queue lag, failed logins, error tracking, log rotation |
| **K** | Backup & DR Services | `mysqldump`/physical snapshots + GPG + Rclone/S3 | Automated encrypted backups, off-site replication, periodic restoration verification |

---

## 3. Mandatory Verification State Machine

To uphold Section 2 legal/ethical rules, operational reports and incidents transition strictly through governed states with human review gates:

```mermaid
stateDiagram-v2
    [*] --> submitted : "Field/Control Room submission"
    submitted --> unverified_allegation : "Intake triage (uncorroborated)"
    submitted --> under_review : "Assigned to reviewer"
    unverified_allegation --> under_review : "Reviewer opens investigation"
    under_review --> corroborated_observation : "Independent supporting evidence logged"
    under_review --> unverified_allegation : "Insufficient corroboration"
    corroborated_observation --> verified_finding : "Human reviewer + Compliance/Manager sign-off"
    verified_finding --> referred_to_authority : "Legal & Compliance Officer referral"
    under_review --> closed : "Resolved / No further action (approval required)"
    corroborated_observation --> closed : "Resolved & documented"
    verified_finding --> closed : "Resolved & documented"
    referred_to_authority --> closed : "Referral completed & archived"
```

> **Invariant:** No automated job or AI microservice may transition a record into `verified_finding`, `referred_to_authority`, or `closed`. Every such transition requires an authenticated human actor with policy permission and writes both a `review_records` row and an `audit_logs` entry.

---

## 4. Core Module Functional & Non-Functional Requirements

### Module 1: Executive Dashboard
- **Metrics:** Total registered observers, active observers, inactive observers, participating LGAs, participating wards, reports received, reports awaiting review, verified observations, open incidents, critical incidents, resolved incidents, recent operational activity, evidence submitted, system health, geographic coverage percentage.
- **Controls:** Date range, State, LGA, Ward, and verification/lifecycle status filters; charts, KPI cards, tables, and embedded GIS overview.
- **Compliance:** Persistent banner marking all displayed figures as *"Internal Party Observation — Not Official INEC Results"*.

### Module 2: Geographical Management
- **Hierarchy:** `State -> Local Government Area (LGA) -> Ward -> Polling Unit`.
- **Capabilities:** CRUD management, validated CSV bulk import with dry-run validation report, coordinator/observer assignment, coverage mapping, reporting activity heat/counts by location, missing-report gap identification, incident filtering by geography.
- **Data Provenance:** Every geographic record stores `data_source`, `source_reference`, and `verification_status` (`unverified`, `source_verified`, `disputed`) so unvalidated coordinates/names are explicitly tracked.

### Module 3: Observer Management
- **Data Fields:** Full name, unique observer identification code (e.g., `EMR-JG-0001`), phone number, email, assigned state, LGA, ward, optional polling-unit reference, assigned coordinator, training status, account status, and encrypted emergency contact (restricted access).
- **Capabilities:** Onboarding workflow, administrative approval before activation, assignment & reassignment history, training completion tracking, status management, activity timeline, suspension, and restricted-access exportable deployment rosters.
- **Privacy Guardrail:** Explicitly prohibits fields for voter choices, political opinions, NIN/BVN unless legally mandated and separately governed, or non-essential personal details.

### Module 4: Mobile Field Application (Flutter — Android-First)
- **10 Required Screens:**
  1. Login (with MFA challenge & device registration status)
  2. Dashboard (sync status, assigned area summary, quick actions)
  3. My Assignment (assigned State/LGA/Ward/PU, coordinator contact)
  4. Submit Observation (category, captured timestamp, assigned location, description, optional photo/doc, optional consented GPS, urgency, submission status)
  5. Report Incident (category, description, timestamp, location, severity, non-identifying aggregate `people_affected`, supporting evidence, immediate safety concerns, requested response)
  6. Upload Evidence (camera/file picker, SHA-256 client pre-hash, upload queue & progress)
  7. My Reports (local queued + synced reports with read-only original payload & server status)
  8. Notifications (privacy-preserving alerts)
  9. Emergency Guidance (offline-cached safety protocols & escalation contacts)
  10. Profile & Settings (session expiry countdown, biometric/PIN lock, secure logout & local wipe)
- **Offline & Integrity Requirements:** Encrypted local SQLite/secure storage, background sync when connectivity returns, retry with exponential backoff, `client_uuid` idempotency to prevent duplicates, server-side validation, immutable original `captured_at` timestamp and original submission body (amendments create append-only addenda/comments rather than overwriting observer history).

### Module 5: Incident Management
- **Lifecycle Statuses:** `submitted` -> `received` -> `assigned` -> `under_review` -> (`verified` | `unverified`) -> `escalated` -> (`resolved` | `closed`).
- **Verification Status:** Tracked orthogonally using the 7 mandatory verification states so an incident's operational workflow state never implies legal proof.
- **Categories:** Public safety concerns, infrastructure problems, accessibility concerns, administrative observations, communications outages, equipment failures, suspected procedural irregularities, other authorised categories.
- **Features:** Classification, severity (`low`, `medium`, `high`, `critical`), officer assignment, internal timestamped notes, configurable escalation rules & SLA deadlines, immutable `incident_status_histories`, resolution notes, dual-control closure approval, and resolution-time analytics.

### Module 6: Evidence Management
- **Supported Formats:** JPEG, PNG, PDF, MP4 (plus explicitly admin-allowlisted MIME types verified by magic bytes, not extension alone).
- **Controls:** Size limits (configurable, e.g. 25 MB images/docs, 100 MB video), quarantine ingestion -> ClamAV malware scan -> immutable S3 storage, SHA-256 hash calculated and timestamped at upload, uploader identity, linked observation/incident/result submission, separate preview/thumbnail path (never mutating the original), access control, signed temporary URLs, `evidence_access_logs`, `chain_of_custody_records`, and controlled bundle export.
- **Evidentiary Notice:** UI and exports explicitly note that SHA-256 proves file bit-integrity since ingest, **not** truthfulness or origin authenticity.

### Module 7: Result Document Observation & Review
- **Capabilities:** Authorised upload of observer-submitted result-sheet photographs/scans (`result_document_submissions`), stated location & source, received timestamp, exact transcription lines (`result_document_entries`), immutable original file retention, side-by-side comparison of independent submissions for the same polling unit/ward, automated discrepancy flagging for human review, reviewer notes (`review_records`), and full audit history.
- **Hard Rules:** Originals are never modified; transcribed figures are strictly labelled *"Non-Official Party Observation Transcription"*; no automated fraud claims.

### Module 8: GIS Operational Map
- **Features:** Interactive Leaflet/OSM map displaying observer deployment coverage, reporting density, open incidents by severity, coverage gaps (wards/PUs without reports), clustering, and filters (LGA, Ward, category, severity, time window) with slide-over incident detail panels.
- **Privacy Redaction:** Precise observer/incident coordinates are masked to ward centroids or LGA aggregates for roles without legitimate operational need (see [06 — Roles & Permissions Matrix](06-roles-and-permissions-matrix.md)).

### Module 9: Communication & Notification
- **Channels:** In-app notification centre, Laravel Reverb live toast/feed updates, email, push notifications (FCM), and optional SMS gateway adapter.
- **Privacy:** Push/SMS/lock-screen payloads contain only generic reference codes and severity alerts (e.g., *"E-Mora Alert: New High-Priority Assignment #EMR-INC-2026-0142"*), never raw incident descriptions, names, or coordinates.

### Module 10: Reporting & Analytics
- **Report Types:** Observer deployment, geographic coverage, incident distribution, incident resolution SLA/time, verification status breakdown, evidence submissions, operational activity, system health/performance, training completion.
- **Export Formats:** PDF, Excel (`.xlsx`), CSV.
- **Mandatory Footer/Header:** Reporting period, generation timestamp, geographic/role data scope, classification, and non-official/unverified data disclaimer.

### Module 11: AI-Assisted Operational Intelligence (Optional FastAPI Service)
- **Allowed Advisory Functions:** Suggested incident categorisation, long-text summarisation, semantic/fuzzy duplicate detection, translation assistance for supported Nigerian languages (Hausa, Yoruba, Igbo, Nigerian Pidgin) to English, incomplete-report checklists, statistical anomaly flagging for human review, and role-scoped semantic search assistance.
- **Mandatory Guardrails:** Every response includes `machine_generated_advisory: true` and model/prompt provenance; results are persisted as advisory suggestions only; strictly prohibited from voter profiling, opponent targeting, guilt determination, evidence synthesis, or declaring fraud/outcomes.

### Module 12: Cybersecurity & Tamper-Evident Audit
- Enforces MFA, Argon2id hashing, TLS 1.3, CSRF, strict input validation, parameterized ORM/queries, XSS output encoding, rate limiting, Sanctum token hygiene, encrypted backups, and hash-chained `audit_logs` (`user_id`, `action`, `auditable_type/id`, `before_values`, `after_values`, `metadata`, `correlation_id`, `prev_hash`, `entry_hash`). Audit log deletion/modification is blocked at application and DB-role layers.

---

## 5. Monorepo & Modular Laravel Structure

```text
e-mora/
├── DEVELOPMENT_PROGRESS.md
├── README.md
├── docker-compose.yml
├── docs/
│   ├── 01-architecture-and-requirements.md
│   ├── 02-database-schema-and-erd.md
│   ├── 03-security-architecture.md
│   ├── 04-physical-control-room-design.md
│   ├── 05-backup-and-disaster-recovery.md
│   ├── 06-roles-and-permissions-matrix.md
│   └── (Phases 2–9: api-docs, testing, installation, deployment, manuals)
├── backend/                         # Laravel 12 (scaffolded in Phase 2)
│   ├── app/
│   │   ├── Domains/
│   │   │   ├── Audit/               # HashChainAuditService, CorrelationContext
│   │   │   ├── Auth/                # MFA, LoginHistory, DeviceRegistration, SessionGuard
│   │   │   ├── Compliance/          # Retention, LegalNotices, VerificationStateMachine
│   │   │   ├── Evidence/            # QuarantineUpload, ClamAVScan, Sha256Custody, PreviewService
│   │   │   ├── Geography/           # HierarchyService, CsvImportValidator, CoverageCalculator
│   │   │   ├── Incidents/           # LifecycleService, EscalationEngine, SlaMonitor
│   │   │   ├── Intelligence/        # FastApiAdvisoryClient (circuit-breaker + fallback)
│   │   │   ├── Notifications/       # MultiChannelDispatcher, PrivacyPayloadFormatter
│   │   │   ├── Observations/        # IngestionService, IdempotencyGuard
│   │   │   ├── Observers/           # Onboarding, AssignmentService, TrainingTracker
│   │   │   ├── Reporting/           # AnalyticsAggregator, Pdf/Xlsx/CsvExporters
│   │   │   └── ResultsReview/       # TranscriptionService, DiscrepancyDetector, ReviewService
│   │   ├── Filament/                # 6 Role Panels/Dashboards, Resources, Widgets, GIS Map Page
│   │   ├── Http/Controllers/Api/V1/ # Thin controllers delegating to Domain Services
│   │   ├── Http/Requests/           # Strict FormRequest validation
│   │   ├── Models/                  # Eloquent models with geo scopes
│   │   └── Policies/                # 12-role + State/LGA/Ward authorization policies
│   ├── database/
│   │   ├── migrations/
│   │   ├── factories/
│   │   └── seeders/                 # Roles/Permissions, Categories, Jigawa State (27 LGAs) Hierarchy
│   └── tests/                       # Unit, Feature, Policy, API, AuditChain tests
├── mobile/                          # Flutter 3.47+ (scaffolded in Phase 4)
├── ai-service/                      # Python FastAPI (built in Phase 6)
└── infra/                           # Nginx, TLS, backup/restore scripts, monitoring (Phase 7)
```

---

## 6. Module Dependency Matrix

| Module | Depends On |
|---|---|
| **Audit & Compliance (M12)** | Database core (foundation for all mutations) |
| **Geography (M2)** | Audit (M12) |
| **Auth, Users & RBAC** | Geography (M2) for geo-scope foreign keys + Audit (M12) |
| **Observers (M3)** | Auth/RBAC + Geography (M2) |
| **Observations & Incidents (M5)** | Observers (M3) + Geography (M2) + Audit (M12) |
| **Evidence Management (M6)** | Observations/Incidents (M5) + S3 + Malware Scanner + Audit (M12) |
| **Result Document Review (M7)** | Evidence (M6) + Geography (M2) + Audit (M12) |
| **Executive Dashboard (M1) & Reporting (M10)** | M2, M3, M5, M6, M7 |
| **GIS Operational Map (M8)** | Geography (M2) + Observations/Incidents (M5) + RBAC coordinate tiers |
| **Notifications & Reverb (M9)** | Auth + Incidents (M5) + Queue/Redis |
| **Mobile App (M4)** | REST API v1 (Auth, M2, M3, M5, M6, M9) |
| **AI Advisory Service (M11)** | Incidents (M5) + Observations + Queue (strictly optional, graceful degradation if offline) |

---

## 7. Phased Implementation Roadmap & Exit Criteria

1. **Phase 1 — Discovery & Architecture:** Monorepo initialized; architecture, 30-table ERD, security, 12-role RBAC matrix, physical control room + BoQ, and DR docs approved.
2. **Phase 2 — Backend Foundation:** Laravel 12 installed; 32-table migrations & Jigawa State (27 LGAs) seeders running on MySQL/SQLite; Sanctum + MFA + geo-scoped policies + hash-chained audit logs passing automated tests.
3. **Phase 3 — Core Web & Filament Control Room:** 6 role-specific dashboards, all core Filament resources, evidence custody, result-sheet review, and PDF/CSV/Excel exports verified by feature & policy tests.
4. **Phase 4 — Mobile Field Application:** Flutter Android app with 10 screens, encrypted offline storage, idempotent sync, and media upload passing `flutter test`.
5. **Phase 5 — GIS & Analytics:** Interactive Leaflet/OSM map with clustering, gap detection, and verified coordinate redaction by role.
6. **Phase 6 — AI & Real-Time:** FastAPI advisory endpoints + Laravel Reverb live updates + multi-channel notification dispatch tested end-to-end.
7. **Phase 7 — Physical Control Room & Container Infra:** `docker-compose.yml`, Nginx TLS, health checks, and encrypted backup/restore scripts ready.
8. **Phase 8 — Security & Full Verification:** Full regression, RBAC/IDOR security tests, load/performance checks, and backup restoration drill passed.
9. **Phase 9 — Production Deployment & Manuals:** Deployment guide, Administrator Manual, Field Observer Manual, and System Maintenance Manual finalized.
