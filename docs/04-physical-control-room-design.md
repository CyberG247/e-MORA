# 04 — Physical Election Control Room Design, Network Topology & Bill of Quantities

**Product:** E-Mora (Election Monitoring, Observation, Reporting & Analysis)  
**Organisation:** SecureNet Infrastructure Consult Limited  
**Facility Scope:** State-Level Command Centre (~150 m² recommended footprint, expandable)

---

## 1. Operational Zones (10 Required Functional Areas)

1. **Main Command Area:** Tiered central floor facing the video display wall with supervisor sightlines across all desks.
2. **Video Display Wall:** Front focal wall housing a 2×3 commercial 55" narrow-bezel display matrix.
3. **Operations Desks:** 6–8 dual-monitor workstations for Control Room Operators, LGA Liaison Coordinators, and GIS analysts.
4. **Incident Response Desk:** Dedicated 3-seat rapid-triage and escalation pod with direct line-of-sight to the Command Lead and Incident Queue display.
5. **Technical / Server Area:** Access-controlled, climate-stabilised acoustic enclosure housing the 42U server rack, firewall, core switching, NAS/backup appliance, and rack UPS.
6. **Communications Desk:** Dedicated IP telephony, GSM/VoIP fallback gateway, radio/emergency coordination desk, and status-board console.
7. **Management Office:** Glass-partitioned acoustic office overlooking the Main Command Area for the State Election Operations Director and Control Room Manager.
8. **Secure Evidence & Documentation Station:** Biometric/badge-restricted room/alcove with dedicated evidence-verification terminal, high-speed duplex document scanner, network printer, and fire-rated lockable physical cabinet.
9. **Meeting & Briefing Space:** 8–10 seat conference/briefing room with wall display for shift handovers, legal/compliance reviews, and executive briefings.
10. **UPS & Power Infrastructure Room:** Separate ventilated utility room housing main online UPS battery banks, ATS transfer panel, inverter/LiFePO4 backup, and external acoustic-canopy diesel generator feed.

---

## 2. Physical Room Layout (~15 m × 10 m = 150 m²)

```text
+-----------------------------------------------------------------------------------+
| [ 2. VIDEO DISPLAY WALL: 2x3 55" Narrow-Bezel Matrix ]                            |
|-----------------------------------------------------------------------------------|
|                                                                                   |
|  +---------------------------+    +--------------------------+   +--------------+ |
|  | 3. OPERATIONS DESKS       |    | 4. INCIDENT RESPONSE     |   | 6. COMMS     | |
|  | [WS1] [WS2] [WS3] [WS4]   |    |    DESK                  |   |    DESK      | |
|  | [WS5] [WS6] [WS7] [WS8]   |    | [IR1]  [IR2]  [IR3]      |   | [COM1][COM2] | |
|  +---------------------------+    +--------------------------+   +--------------+ |
|                       1. MAIN COMMAND AREA (Raised Floor / Cable Trays)           |
|-----------------------------------------------------------------------------------|
| +--------------------+  +------------------------+  +------------+ +------------+ |
| | 7. MANAGEMENT      |  | 9. MEETING & BRIEFING  |  | 8. SECURE  | | 5. TECH /  | |
| |    OFFICE          |  |    SPACE               |  |  EVIDENCE  | |   SERVER   | |
| | (Glass Partition)  |  |  (8-10 Pax + Display)  |  |  STATION   | |   ROOM     | |
| +--------------------+  +------------------------+  | (Biometric)| | (42U Rack) | |
|                                                     +------------+ +------------+ |
| [Reception / Badge Airlock & Visitor Log]                          | 10. UPS /  | |
| [Fire Suppression Cylinder Bank & Emergency Exit]                  |   POWER    | |
+-----------------------------------------------------------------------------------+
```

### Ergonomics & Display Wall Specifications
- **Desk Spacing:** Minimum `1.5 m` aisles behind operator chairs; dual `24"` IPS monitors on articulated arms per seat; under-desk power/data raceways separating AC power from Cat6A data by `>= 150 mm`.
- **Video Display Wall (Zone 2):**
  - Configuration: **2 rows × 3 columns** (`6 × 55"` commercial 24/7-rated IPS panels, `1920×1080` or `4K UHD`, `>= 500 nits` brightness, `<= 1.8 mm` combined bezel-to-bezel).
  - Wall Controller: Dedicated 6-output hardware video wall processor fed by a locked wall-display workstation displaying: (1) Executive KPI Dashboard, (2) Live GIS Operational Map, (3) Critical/Open Incident Queue, (4) LGA Coverage Matrix, (5) Real-Time Activity & Alerts Feed, (6) System Health & Queue Monitor.

---

## 3. Segmented Network Topology (7 VLANs)

> **Hard Security Rule:** Internal application and database servers (`VLAN 30`) are **never** exposed directly to the public internet. External field observer mobile traffic terminates at hardened cloud/DMZ reverse proxies or encrypted VPN tunnels; control-room staff access internal/cloud services via authenticated TLS and NGFW policy.

```mermaid
flowchart TB
    ISP1["Primary ISP: Fiber Broadband"] --> NGFW
    ISP2["Secondary ISP: Starlink / Enterprise 4G-5G LTE"] --> NGFW
    NGFW["Enterprise NGFW / Dual-WAN Router<br/>(HA Failover, IPS, Geo-IP, VPN)"] --> CORE["Core Managed L3 Switch (24/48-Port 10G Uplinks)"]

    CORE --> V10["VLAN 10: Administration<br/>(Management Office & Admin Terminals)"]
    CORE --> V20["VLAN 20: Operations Workstations<br/>(Ops, Incident, Comms, Display Wall)"]
    CORE --> V30["VLAN 30: Application & DB Servers<br/>(Local Cache/Standby, NAS, Evidence Station)"]
    CORE --> V40["VLAN 40: CCTV & Physical Access<br/>(IP Cameras, NVR, Biometric Door Controllers)"]
    CORE --> V50["VLAN 50: Staff Wi-Fi<br/>(WPA3-Enterprise / RADIUS, Isolated)"]
    CORE --> V60["VLAN 60: Guest Wi-Fi<br/>(Internet-Only Captive Portal, Client Isolation)"]
    CORE --> V99["VLAN 99: Network Management<br/>(Switch/Firewall/AP/UPS/iDRAC Out-of-Band)"]
```

### Inter-VLAN Firewall ACL Matrix
- `VLAN 20 (Ops)` -> `VLAN 30 (Servers)`: Allow HTTPS (`443`) / WSS (`8080` proxied) only. Deny SSH/DB direct from operator desks.
- `VLAN 10 (Admin)` -> `VLAN 30` / `VLAN 99`: Allow HTTPS & SSH/Admin via jump host + MFA/VPN only.
- `VLAN 40 (CCTV/Access)`: Completely isolated; no internet egress; accessible only by Security Admin from `VLAN 10/99`.
- `VLAN 50 (Staff Wi-Fi)`: HTTPS internet + authenticated portal only; denied access to `VLAN 30/40/99`.
- `VLAN 60 (Guest Wi-Fi)`: Internet HTTP/HTTPS/DNS only; strict RFC 1918 block against all internal VLANs.

---

## 4. Equipment List & Bill of Quantities (BoQ)

*Note: Unit specifications and quantities represent a complete state-level baseline. Pricing must be obtained via formal vendor RFQ prior to procurement.*

| # | Category | Item Description & Minimum Specification | Qty | Zone |
|---|---|---|---|---|
| **1** | **Network & Edge** | Enterprise NGFW / Dual-WAN Security Appliance (Fortinet/Sophos/pfSense Enterprise class, `>= 2 Gbps` IPS throughput) | 2 (HA pair) | Zone 5 |
| **2** | **Network Switching** | Managed L3 Core Switch (24× 1GbE + 4× 10G SFP+) | 1 | Zone 5 |
| **3** | **Network Switching** | Managed L2+ PoE+ Access Switches (48-port PoE+, 370W+ budget) | 2 | Zone 5 |
| **4** | **Wireless** | Business-Grade Wi-Fi 6/6E Ceiling Access Points (VLAN/WPA3-Enterprise capable) | 4 | Zones 1, 7, 9 |
| **5** | **Structured Cabling** | Cat6A LSZH UTP/FTP Cable (305 m boxes), 24-port patch panels, keystone jacks, 2 m/3 m patch cords, wall faceplates | 6 boxes + 96 drops | All Zones |
| **6** | **Workstations** | Operations/Incident/Comms Desktops (Core i7/Ryzen 7, 32 GB RAM, 1 TB NVMe, Dual 24" IPS Monitors) | 14 | Zones 3, 4, 6, 7, 8 |
| **7** | **Display Wall** | 55" Commercial 24/7 Narrow-Bezel Video Wall Panels (`<= 1.8 mm` bezel) + heavy-duty pop-out wall mounts | 6 | Zone 2 |
| **8** | **Wall Controller** | 6-Output Hardware Video Wall Processor + dedicated Display Controller PC | 1 set | Zone 2 / 5 |
| **9** | **Briefing Room** | 75" 4K Interactive/Commercial Display + Conference Audio Bar | 1 | Zone 9 |
| **10** | **Evidence & Print** | Enterprise Network Multifunction Printer + High-Speed Duplex Document Scanner (60 ppm) | 1 + 1 | Zone 8 |
| **11** | **Server & Storage** | 42U Lockable Perforated Server Rack (800×1000 mm) with dual PDUs & environmental sensor | 1 | Zone 5 |
| **12** | **Server & Storage** | Local Control Room Server (Dual Xeon/EPYC, 128 GB ECC RAM, RAID-10 NVMe) for local cache/standby/monitoring | 1 | Zone 5 |
| **13** | **Backup NAS** | 4-Bay or 8-Bay Enterprise NAS (RAID-6, encrypted volumes, 32 TB usable) for local encrypted snapshots | 1 | Zone 5 |
| **14** | **Power (Rack)** | Online Double-Conversion Rack UPS (`6 kVA / 5.4 kW` with extended battery module + SNMP card) | 2 (N+1) | Zone 10 |
| **15** | **Power (Desks)** | Online/Line-Interactive Workstation UPS (`1.5 kVA`) per 2–3 seats or centralized inverter sub-distribution | 8 | Zones 3, 4, 6, 8 |
| **16** | **Power Backup** | Soundproof Diesel Generator (`30–40 kVA`, 3-phase) + Automatic Transfer Switch (ATS) + `10 kVA` Inverter/LiFePO4 bridge | 1 set | Zone 10 / Ext |
| **17** | **Cooling (HVAC)** | Redundant Split/Precision Inverter AC Units (Server room: 2× 2.0 HP duty/standby; Command floor: 3× 2.5 HP) | 5 units | Zones 1, 5, 10 |
| **18** | **Physical Security** | Biometric + RFID Smart-Card Access Control Kits (Main airlock, Server Room, Evidence Station) + Magnetic Locks | 3 doors | Zones 1, 5, 8 |
| **19** | **CCTV** | 4K PoE Dome Cameras (entrance, command floor, server rack, evidence station) + 16-ch NVR (30-day retention) | 8 cams + 1 NVR | All Zones |
| **20** | **Fire Safety** | Clean-Agent Automatic Suppression (FM-200/Novec-1230) in Server/UPS rooms + Smoke/Heat Detectors + 5 kg CO2 Extinguishers | 1 sys + 6 ext | Zones 5, 10, All |
| **21** | **Connectivity** | Primary Dedicated Fiber Circuit + Starlink Business Kit + Dual-SIM 4G/5G Enterprise Cellular Modem | 3 links | Zone 5 / Roof |

---

## 5. Installation, Power, Cooling, Physical Access & Fire Safety

### 5.1 Power & Cooling Sizing
- **Estimated IT & Display Load:** 14 workstations (~2.5 kW) + 6× 55" wall panels (~1.2 kW) + 42U rack/NAS/switches (~2.0 kW) + lighting/access/CCTV (~1.0 kW) = **~6.7 kW continuous IT/AV load**; plus HVAC (~9–12 kW) = **~19 kW total**, comfortably served with headroom by a **30–40 kVA 3-phase generator** and **N+1 6 kVA online UPS** backed by a `10 kVA` LiFePO4 inverter bank to bridge the 10–15 second ATS generator start without flicker.
- **Thermal Target:** Server area maintained at **20–24 °C** and **40–55% relative humidity** with dual duty/standby AC units wired to generator-backed power.

### 5.2 Physical Access Control & Evidence Handling
- All entry doors default-locked (`fail-safe` on fire alarm release for human exits; `fail-secure` on evidence cabinet).
- Mandatory visitor sign-in log, photo badge, and escort policy. No personal USB drives or unauthorised recording devices permitted inside the Main Command Area or Evidence Station (USB mass storage disabled via endpoint policy on operations workstations).

### 5.3 Fire Safety & Preventive Maintenance Plan
- **Fire:** Clean-agent suppression (FM-200/Novec-1230 — non-conductive, equipment-safe) in Server & UPS rooms; water sprinklers prohibited above racks; quarterly smoke-detector and extinguisher pressure inspections.
- **Maintenance Cadence:**
  - *Weekly:* Generator under-load 30-min test run; UPS battery health & SNMP telemetry check; WAN failover test.
  - *Monthly:* HVAC filter cleaning, CCTV storage retention verification, physical access log audit, patch-panel/rack thermal inspection.
  - *Pre-Election (T-14 days):* Full 2-hour simulated grid-power cutover + dual-ISP failover + display-wall burn-in test.
