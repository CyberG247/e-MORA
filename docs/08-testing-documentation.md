# 08 — Testing & Verification Documentation

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Organisation:** SecureNet Infrastructure Consult Limited  

---

## 1. Automated Test Architecture

E-Mora verifies every layer independently and end-to-end across three automated test runners:

| Layer | Runner | Location | Coverage Scope |
|---|---|---|---|
| **Laravel Backend & Filament** | PHPUnit (`php artisan test`) | `backend/tests/Feature/` & `Unit/` | Auth, Argon2id, TOTP MFA, 5-attempt lockout, 12-role RBAC, State/LGA isolation, offline sync idempotency, immutability, incident dual-control closure, malware/EICAR/spoofed MIME rejection, SHA-256 custody, result discrepancy flagging, audit hash-chain tamper detection, all 6 Filament dashboards, GIS precision tiers, PDF/XLSX/CSV exports, AI advisory fallback |
| **Flutter Mobile App** | `flutter analyze` & `flutter test` | `mobile/test/` | AES-256-CBC ciphertext confidentiality, duplicate `client_uuid` prevention, SHA-256 hashing, secure wipe on logout, offline-to-online sync recovery, 10-screen UI flow & non-official banner |
| **Python FastAPI AI Service** | `pytest` | `ai-service/tests/` | Token auth (`401`), categorisation & completeness hints, extractive summarisation, trigram duplicate detection, Hausa/Yoruba/Igbo/Pidgin glossary assistance, z-score anomaly flagging, ethical guardrail `400` refusal |

---

## 2. Running All Automated Checks

### 2.1 Backend (PHPUnit + Audit CLI)
```bash
cd /home/bmk/Music/e-mora/backend
php artisan test
php artisan emora:audit-verify
```

### 2.2 Mobile (Flutter Analyzer + Tests)
```bash
cd /home/bmk/Music/e-mora/mobile
flutter analyze
flutter test
```

### 2.3 AI Service (Pytest)
```bash
cd /home/bmk/Music/e-mora/ai-service
PYTHONPATH=. .venv/bin/pytest -v tests
```

### 2.4 Infrastructure Scripts Syntax
```bash
bash -n /home/bmk/Music/e-mora/infra/scripts/*.sh
```

---

## 3. Security & Compliance Verification Checklist

1. **Zero Cross-LGA Data Leakage:** Confirmed in `GeographicIsolationAndRbacTest` and `FilamentControlRoomTest` (Ikeja Coordinator cannot list or open Surulere incidents via API or `/admin/incidents/{id}`).
2. **Auditor Read-Only Separation:** Confirmed in `GeographicIsolationAndRbacTest` and `FilamentControlRoomTest` (`canCreate`, `canEdit`, `canDelete`, `canDeleteAny` all `false`; API mutations return `403`).
3. **Evidence Malware & Spoofing Resistance:** Confirmed in `EvidenceCustodyAndMalwareTest` (`<?php` disguised as `.jpg` and EICAR test string inside `.pdf` both return `422` and write `evidence.malware_rejected` audit entry).
4. **Tamper-Evident Audit Chain:** Confirmed in `AuditHashChainIntegrityTest` (direct SQL `UPDATE` on `audit_logs` causes `emora:audit-verify` to exit `1` and report the tampered row ID).
5. **Non-Official Labelling:** Confirmed across portal `/`, Filament login/banner, API `meta.disclaimer`, PDF/CSV/XLSX exports, `result_document_submissions.is_official_result = false`, and Flutter `NonOfficialBanner`.
