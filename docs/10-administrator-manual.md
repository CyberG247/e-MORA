# 10 — Control Room Administrator & Operations Manual

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Organisation:** SecureNet Infrastructure Consult Limited  

---

## 1. Accessing the Control Room (`/admin`)
- Open the Control Room URL (`/admin/login`) in an approved workstation browser.
- Confirm the top Deep Forest compliance banner reads:
  **"E-Mora — Internal Party Observation System • Non-Official Data (Not Affiliated with INEC)"**.
- Note: `field_observer`, `pending_approval`, and `suspended` accounts are blocked (`403`) from the web administration panel.

---

## 2. The 6 Specialized Command Dashboards
Depending on your assigned role, `/admin` renders your scoped command view:
1. **Super Administrator Command:** Full multi-state KPIs, Audit Integrity ledger status, incident charts, user/role administration.
2. **State Operations Director Command:** State-wide observer readiness, LGA coverage gaps, high-priority escalations, CSV geography imports.
3. **Control Room Manager Command:** Live triage queue, incident officer assignment, result document review oversight.
4. **LGA Coordinator Command:** Strictly filtered to your assigned LGA (`assigned_lga_id`), displaying local coverage, observers, and incidents.
5. **Incident Response Command:** Assigned incidents queue, SLA countdowns, internal notes, and resolution proposal workflow.
6. **Auditor Compliance Command:** Read-only system KPIs, tamper-evident `Audit Ledger`, and one-click `Verify Hash Chain`.

---

## 3. Core Operational Workflows

### 3.1 Onboarding & Approving Field Observers
1. Navigate to **Operations → Observers** (or create via API).
2. Verify observer identity, assigned State/LGA/Ward/Polling Unit, and training completion.
3. Click **Approve** on pending records to activate both the `ObserverProfile` and linked `User` account (action is logged to `audit_logs`).
4. Use **Reassign** to move an observer while preserving historical `observer_assignments`.

### 3.2 Importing Geographic Hierarchy via CSV
1. Open **Geography → Polling Units → Import CSV**.
2. Paste CSV with headers: `state_code,state_name,lga_code,lga_name,ward_code,ward_name,pu_code,pu_name,latitude,longitude,data_source`.
3. Run first with **Dry Run = ON** to validate column counts, required fields, and coordinate ranges; then re-run with **Dry Run = OFF**.

### 3.3 Incident Triage, Verification & Dual-Control Closure
1. Open **Command & Monitoring → Incidents**.
2. Click **Assign** to dispatch an `Incident Response Officer`.
3. Click **Transition** to advance `lifecycle_status` and `verification_status` through governed steps (`under_review` -> `corroborated_observation` -> `verified_finding` / `resolved`).
4. **Dual-Control Closure:** The original reporter or the officer who marked an incident `resolved` **cannot** self-approve final `closed` status; an independent user with `incidents.close.approve` (e.g., `Legal & Compliance Officer` or `Control Room Manager`) must complete closure.

### 3.4 Evidence Custody & Result Document Review
- **Evidence Custody:** Inspect verified magic MIME type, `scan_status`, and `SHA-256` hash. Use **Download Original** only with operational justification; every download writes an immutable row to `evidence_access_logs`.
- **Result Document Review:** Review observer-transcribed sheets. Submissions with conflicting figures at the same Polling Unit are automatically highlighted (`discrepancy_flagged = true`). Use **Human Review** to record rationale; transcribed figures remain strictly **non-official**.

### 3.5 GIS Operational Map & Report Exports
- **GIS Operational Map (`Reporting & GIS`):** Filter by LGA or severity; inspect wards with zero reports in the **Coverage Gaps** table.
- **Reports & Exports (`Reporting & GIS`):** Choose report type, format (`PDF`, `XLSX`, `CSV`), LGA filter, and date range to download watermarked internal reports.
