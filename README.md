# E-Mora (Election Monitoring, Observation, Reporting & Analysis)

**Tagline:** *Situational Awareness. Responsible Reporting. Secure Operations.*  
**Developed by:** SecureNet Infrastructure Consult Limited

---

## Executive Overview

**E-Mora (Election Monitoring, Observation, Reporting & Analysis)** is an enterprise-grade, multi-tier election monitoring, field observation, incident management, evidence custody, and situational awareness platform designed for a political party operating an internal election observation programme at state level in Nigeria (initially configured for **Jigawa State** across all **27 official Local Government Areas**), and architected for multi-state and nationwide expansion.

> **Important Legal, Ethical, and Non-Official Notice**
> - E-Mora is strictly an **internal party-operated monitoring and observation system**.
> - It **does not** replace the Independent National Electoral Commission (INEC) or any official electoral authority, and **does not** conduct official accreditation, voting, counting, collation, or result declaration.
> - All party-submitted observations, incident reports, and transcribed result documents are explicitly labelled as **internal and non-official** and follow a mandatory verification workflow (`submitted` → `unverified_allegation` → `under_review` → `corroborated_observation` / `verified_finding` / `referred_to_authority` → `closed`).
> - E-Mora **never** collects citizens' individual voting choices or voter-profiling data, **never** facilitates voter intimidation or harassment, and **requires human review** before sensitive reports are escalated or published.
> - Any AI-assisted capabilities are strictly **advisory** (`machine_generated_advisory = true`) and never autonomously declare electoral fraud, assign criminal responsibility, or determine election validity.
> - Formal Nigerian legal and data-protection review (Electoral Act 2022, Nigeria Data Protection Act 2023, Cybercrimes Act) is required prior to live deployment.

---

## Target Monorepo Architecture

```text
e-mora/
├── DEVELOPMENT_PROGRESS.md          # Living phase tracker, DB log, test results, environment state
├── README.md                        # Project overview & documentation index
├── docker-compose.yml               # Planned (Phases 7–9): Nginx, PHP-FPM, MySQL 8, Redis, Reverb, FastAPI, MinIO
├── docs/                            # Engineering, security, DB, physical control room, DR & user manuals
├── backend/                         # Planned (Phase 2): Laravel 12 + Filament Admin + Sanctum API + Reverb + GIS
├── mobile/                          # Planned (Phase 4): Flutter Android-first offline-first field observer app
├── ai-service/                      # Planned (Phase 6): Optional FastAPI advisory intelligence microservice
└── infra/                           # Planned (Phases 7–9): Nginx TLS, backup/restore scripts, CI/CD, health checks
```

---

## Core Technology Stack

| Layer | Technology |
|---|---|
| **Backend & REST API** | Laravel 12, PHP 8.3+, MySQL 8 (`InnoDB`), Laravel Sanctum, Policies & Gates, Laravel Queues, Redis/Valkey, Laravel Reverb (WebSockets) |
| **Control Room Web UI** | Filament Admin Panel, Tailwind CSS, Role-specific dashboards (6 specialized views across 12 roles) |
| **Mobile Field App** | Flutter (Android-first), offline-first encrypted local storage, background sync, optional consented GPS, chunked media upload |
| **GIS & Mapping** | Leaflet + OpenStreetMap-compatible layers, State → LGA → Ward → Polling Unit hierarchy, clustering, role-tiered coordinate redaction |
| **Optional AI Service** | Python FastAPI (categorisation, summarisation, duplicate detection, Nigerian language translation assistance, anomaly flagging — strictly advisory) |
| **Infrastructure** | Ubuntu Server LTS, Docker & Docker Compose, Nginx + TLS 1.3, S3-compatible object storage, encrypted off-site backups |

### Visual Identity & Color Palette
E-Mora uses a **Nigerian Green-White Civic Enterprise Palette** designed for high-contrast command-room readability while strictly avoiding any INEC or government-agency seal/endorsement imitation:
- **Primary National Green:** `#008751` (Deep Forest `#005A36`)
- **Crisp White & Warm Neutral:** `#FFFFFF` / `#F6F9F7`
- **Dark Command Surface:** `#0B1510`
- **Advisory Gold:** `#B4821E` | **Critical Crimson:** `#DC2626`
- **Mandatory Banner:** *"E-Mora — Internal Party Observation System • Non-Official Data (Not Affiliated with INEC)"*

---

## Documentation Index (Phase 1 Deliverables)

| Document | Description |
|---|---|
| [01 — System Architecture & Requirements](docs/01-architecture-and-requirements.md) | Component architecture (A–K), 12 core module specs, verification state machine, legal/ethical guardrails, monorepo layout, 9-phase roadmap |
| [02 — Database Schema & ER Diagrams](docs/02-database-schema-and-erd.md) | Normalized 30-table MySQL 8 schema, constraints, indexes, retention rules, and domain Mermaid ERDs |
| [03 — Security Architecture](docs/03-security-architecture.md) | Threat model, MFA & session controls, geo-scoped RBAC, malware-scanned SHA-256 evidence custody, hash-chained audit logs, mobile & network security |
| [04 — Physical Election Control Room Design & BoQ](docs/04-physical-control-room-design.md) | 10-zone facility layout, 2×3 display wall, 7-VLAN network topology, equipment BoQ, power/UPS/generator, cooling, physical access & fire safety |
| [05 — Backup, Availability & Disaster Recovery](docs/05-backup-and-disaster-recovery.md) | RPO/RTO targets, encrypted off-site backups, mandatory restoration drill procedure, health monitoring, outage continuity & DR runbooks |
| [06 — Roles & Permissions Matrix](docs/06-roles-and-permissions-matrix.md) | 12-role specification, module/action matrix, GIS coordinate precision tiers, export controls, 6 Filament dashboards, separation of duties |
| [07 — REST API v1 Documentation](docs/07-api-documentation.md) | Complete 44-endpoint API reference, auth/MFA, sync, custody, GIS, exports & AI advisory |
| [08 — Testing & Verification Documentation](docs/08-testing-documentation.md) | Automated PHPUnit, Flutter, Pytest & security verification matrix |
| [09 — Installation & Deployment Guide](docs/09-installation-and-deployment-guide.md) | Local dev setup and Ubuntu Server LTS Docker Compose / TLS / MySQL deployment |
| [10 — Administrator Manual](docs/10-administrator-manual.md) | Control Room operations across 6 dashboards, triage, custody & exports |
| [11 — Field Observer Manual](docs/11-field-observer-manual.md) | Android field app 10-screen guide, offline sync & legal conduct rules |
| [12 — System Maintenance Manual](docs/12-system-maintenance-manual.md) | Daily/weekly/monthly/pre-election maintenance, queue, log & DR checklists |
| [Development Progress Tracker](DEVELOPMENT_PROGRESS.md) | Environment audit, phase milestones, module status, schema & test logs |

---

## Current Phase Status

- **Phases 1–9:** **Implemented & Verified** (Laravel 12 + Filament 3.3 Control Room, Flutter 10-Screen Offline Mobile App, FastAPI Advisory AI Service, Docker/Nginx/Backup Infrastructure, and Full Documentation Suite).
