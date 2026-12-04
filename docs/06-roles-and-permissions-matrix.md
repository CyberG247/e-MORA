# 06 — Roles, Geographic Scoping & Permissions Matrix

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Organisation:** SecureNet Infrastructure Consult Limited  
**Principle:** Least Privilege + Geographic Isolation + Dual-Control Governance  

---

## 1. The 12 System Roles

| # | Role Slug | Role Title | Geographic Scope | Primary Filament Dashboard |
|---|---|---|---|---|
| 1 | `super_admin` | Super Administrator | All States (System-Wide) | Super Administrator Dashboard |
| 2 | `state_director` | State Election Operations Director | Assigned State | State Operations Director Dashboard |
| 3 | `control_room_manager` | Control Room Manager | Assigned State | Control Room Manager Dashboard |
| 4 | `lga_coordinator` | LGA Coordinator | Assigned LGA only | LGA Coordinator Dashboard |
| 5 | `ward_coordinator` | Ward Coordinator | Assigned Ward only | Mobile + Scoped Web View (if enabled) |
| 6 | `field_observer` | Field Observer | Assigned PU / Ward (own reports only) | Mobile App Primary (no admin panel) |
| 7 | `incident_response_officer` | Incident Response Officer | Assigned State / LGAs | Incident Response Officer Dashboard |
| 8 | `evidence_officer` | Evidence and Documentation Officer | Assigned State | Control Room / Evidence Queue |
| 9 | `legal_compliance_officer` | Legal and Compliance Officer | Assigned State | State Operations / Compliance Queue |
| 10 | `cybersecurity_admin` | Cybersecurity Administrator | System-Wide (Security & Infra) | Super Admin / Security View |
| 11 | `management_viewer` | Read-Only Management Viewer | Assigned State (Aggregates) | State Operations Read-Only View |
| 12 | `auditor` | Auditor | Assigned State / System Audit | Auditor Dashboard |

> **6 Specialized Filament Dashboards:** (1) Super Administrator, (2) State Operations Director, (3) Control Room Manager, (4) LGA Coordinator, (5) Incident Response Officer, (6) Auditor. Roles 8, 9, 10, and 11 reuse tailored scoped panels/widgets derived from these 6 core command views according to their exact policy permissions.

---

## 2. Module & Action Permission Matrix

Legend: **C** = Create, **R** = Read (Scoped), **U** = Update, **A** = Approve/Verify/Assign, **E** = Export, **—** = Denied.

| Capability / Module | Super Admin | State Director | Control Room Mgr | LGA Coord | Ward Coord | Field Observer | Incident Officer | Evidence Officer | Legal & Compliance | Cybersec Admin | Mgmt Viewer | Auditor |
|---|---|---|---|---|---|---|---|---|---|---|---|---|
| **Users & Roles Config** | C R U A | R (state) | R (state) | — | — | — | — | — | — | R U (security) | — | R (audit) |
| **Account Approval / Suspend** | A | A (state) | — | — | — | — | — | — | — | A (suspend) | — | — |
| **MFA / Device Revocation** | A | — | — | — | — | — | — | — | — | A | — | R |
| **Geography (State/LGA/Ward/PU)** | C R U | C R U | R | R (own LGA) | R (own Ward) | R (assigned) | R | R | R | R | R | R |
| **Geography CSV Import** | C A | C A | — | — | — | — | — | — | — | — | — | — |
| **Observers & Assignments** | C R U A E | C R U A E | R U (assign) | R (own LGA) | R (own Ward) | R (self) | R (minimal) | — | R | R | R (agg) | R |
| **Observations (Submit)** | C R | R | R | C R (own LGA) | C R (own Ward) | C R (self) | R | R | R | — | R (agg) | R |
| **Observations (Verify/Review)** | A | A | A | — | — | — | A | R | A | — | — | R |
| **Incidents (Create / Note)** | C R U | C R U | C R U | C R (own LGA) | C R (own Ward) | C R (self) | R U | R | R U | — | R (agg) | R |
| **Incidents (Assign / Escalate)** | A | A | A | — | — | — | A (triage) | — | A (refer) | — | — | — |
| **Incidents (Closure Approval)** | A | A | A | — | — | — | U (propose) | — | A | — | — | — |
| **Evidence (Upload)** | C R | C R | C R | C R (own LGA) | C R (own Ward) | C (self) | C R | C R | R | — | — | R (meta) |
| **Evidence (Original Download & Custody)** | R E | R E | R | — | — | — | R (assigned) | R U E | R E | — | — | R (logs) |
| **Result Docs (Upload & Transcribe)** | C R | R | C R | C R (own LGA) | — | C (self) | — | C R U | R | — | — | R |
| **Result Docs (Verify / Flag)** | A | A | A | — | — | — | — | A | A | — | — | R |
| **GIS Map Precision Tier** | Exact | Exact | Exact | Ward Centroid | Ward Centroid | None (Self) | Exact (Assigned) | Ward Centroid | Exact | None | LGA Agg | LGA Agg |
| **Reports & Exports (PDF/XLSX/CSV)** | R E | R E | R E | R E (own LGA) | — | — | R E (own) | R E (evidence) | R E | R E (sec) | R E (agg) | R E (audit) |
| **AI Advisory Trigger & View** | R U | R U | R U | — | — | — | R U | R | R | — | — | R |
| **Audit Logs (View / Verify Chain)** | R | R (state) | — | — | — | — | — | — | R (compliance) | R E | — | R E |
| **Audit Logs (Modify / Delete)** | **— (Never)** | **—** | **—** | **—** | **—** | **—** | **—** | **—** | **—** | **—** | **—** | **—** |
| **System Settings & Announcements** | C R U | C R (announce) | C R (announce) | — | — | R (announce) | R | R | R | C R U (sec) | R | R |

---

## 3. GIS Coordinate Precision Tiers (Privacy Control)

Per Module 8, precise observer or incident GPS coordinates are never exposed without operational necessity:
1. **`Exact`:** Full `latitude`/`longitude` visible only to `super_admin`, `state_director`, `control_room_manager`, `legal_compliance_officer`, and `incident_response_officer` (restricted to assigned incidents).
2. **`Ward Centroid`:** Map renders jittered/ward-centroid markers for `lga_coordinator`, `ward_coordinator`, and `evidence_officer` (exact observer device GPS suppressed).
3. **`LGA Aggregate`:** Map renders choropleth/cluster counts per LGA for `management_viewer` and `auditor`.
4. **`None`:** No map access to other observers' coordinates (`field_observer`, `cybersecurity_admin`).

---

## 4. Separation of Duties & Governance Rules

1. **No Self-Approval:** An officer who creates/transcribes an incident or result submission cannot alone mark it `verified_finding` or approve final `closed` status where dual-control applies.
2. **Strict Auditor Independence:** `auditor` is 100% read-only across all operational records, result reviews, and audit logs; cannot approve, edit, delete, or assign records.
3. **Zero Cross-LGA Leakage:** `lga_coordinator` and `ward_coordinator` queries enforce `WHERE lga_id = user.assigned_lga_id` (and `ward_id` for Ward Coordinators). Cross-LGA URLs return `403 Forbidden`.
4. **Immutable Original Submissions:** No role (including `super_admin`) may overwrite an observer's original `description` or `original_captured_at` timestamp; corrections are appended via `review_records` or `incident_comments`.
5. **Immutable Audit Trail:** No role has permission to `UPDATE` or `DELETE` rows in `audit_logs`, `evidence_access_logs`, `chain_of_custody_records`, or `incident_status_histories`.
