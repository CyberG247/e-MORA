# E-Mora — Election Monitoring, Observation, Reporting & Analysis

Developed by **SecureNet Infrastructure Consult Limited**

> **IMPORTANT DISCLAIMER:** E-Mora is an **internal party-operated election monitoring and observation system**. It is **not affiliated with INEC** or any official electoral commission, never replaces official channels, never collects citizens' voting choices, and treats every field observation, SOS alert, or AI summary as **non-official** and requiring authorised human review.

---

## Architecture & Visual Design

- **Backend & Control Room (`server/`):** **Node.js (v26)** + **Express 5** + built-in **`node:sqlite`** (`WAL` mode), SHA-256 hash-chained `audit_logs`, `crypto.scrypt` password hashing, and 12-role geo-scoped RBAC.
- **Visual System & Typography:** **Inter, Roboto, Lora, and Playfair Display** typography paired with the **APC Civic Logo Palette** (`#3BA656` Green, `#FFFFFF` White, `#5DC4E7` Sky Blue, `#E62B34` Red, `#885623` Accent).
- **Geography (`JG` — Jigawa State):** All **27 official LGAs**, **287 wards**, and **4,509 polling units** plotted on Leaflet + MarkerCluster with blinking dot beacons and role-tiered coordinate protection (`exact`, `ward_centroid`, `lga_aggregate`, `none`).
- **Polling Agent Emergency SOS & Beep Alarm:** Direct field SOS triggers from `/emergency` and Flutter mobile (`/api/v1/emergency-alerts`) sound a loud multi-pulse **Web Audio API emergency siren/beep** across `/admin` until acknowledged.
- **Shared Polling Agents Group Chat Forum:** Embedded WhatsApp-style group chat across `/forum`, `/emergency`, `/admin/polling-agents-forum`, and Flutter mobile connecting all authorised agents across all 27 LGAs.
- **AI Advisory Microservice (`ai-service/`):** Python FastAPI service (`:8090`) providing categorisation, summarisation, duplicate detection, and translation as advisory flags only.
- **Mobile Field App (`mobile/`):** Flutter Android-first app with AES-256-CBC encrypted offline queue, Emergency SOS screen, and Agents Group Chat Forum.

---

## Quick Start

```bash
cd /home/bmk/Music/e-mora
npm start      # Starts FastAPI (:8090) and Node.js Control Room (:8088)
npm test       # Runs Node.js tests, SHA-256 audit verification, FastAPI pytest, and Flutter tests
```

- **Portal Home:** `http://127.0.0.1:8088/`
- **Admin Control Room:** `http://127.0.0.1:8088/admin` (`superadmin@emora.local` / `Emora@2026!Secure`)
- **Polling Agent Emergency SOS:** `http://127.0.0.1:8088/emergency` (`observer.dutse@emora.local` / `Emora@2026!Secure`)
- **Agents Group Chat Forum:** `http://127.0.0.1:8088/forum` (`observer.hadejia@emora.local` / `Emora@2026!Secure`)
