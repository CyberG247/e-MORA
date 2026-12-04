# 11 — Field Observer Mobile App Manual (Android)

**Product:** E-Mora Field (`ng.securenet.emora.emora_field`)  
**Organisation:** SecureNet Infrastructure Consult Limited  

---

## 1. Mandatory Field Conduct & Legal Notice
- You represent an **internal party observation programme**, NOT INEC or any government agency.
- **DO NOT** interfere with INEC officials, accreditation, voting, counting, or collation.
- **DO NOT** ask citizens how they voted, photograph completed ballots inside voting cubicles, or collect personal voter details.
- Report only factual observations, operational disruptions, accessibility needs, or suspected irregularities for control-room human review.

---

## 2. Using the 10 Mobile Screens

1. **Login:** Enter your approved email, password, and MFA code (if enabled). Your offline AES-256 encrypted vault initializes automatically.
2. **Dashboard:** View your assigned Ward/LGA, network status (`Online` / `Offline Mode`), pending queue count, and quick-action tiles. Tap **Sync Now** whenever connectivity is available.
3. **My Assignment:** Confirm your Observer Code (e.g., `EMR-JG-0001`), assigned State/LGA/Ward/Polling Unit, and coordinator contact.
4. **Submit Observation:** Select category and urgency, enter factual details, optionally toggle **Attach Optional GPS Coordinates** (only with your explicit consent), and tap **Save & Sync Observation**.
5. **Report Incident:** Use for safety concerns, outages, equipment failures, or procedural concerns. Enter non-identifying aggregate numbers only for `People Affected`, mark **Immediate Safety Concern** if urgent, and submit.
6. **Upload Evidence:** Attach supported JPEG, PNG, PDF, or MP4 media. The app computes a **SHA-256** hash locally before upload. Remember: SHA-256 proves file integrity, not truthfulness.
7. **My Reports:** Review your queued and synced reports. Original descriptions and capture timestamps are **read-only** and cannot be silently altered. Tap **Retry Sync** if any item failed during poor signal.
8. **Notifications:** Read control-room alerts and announcements (sensitive details are never shown on your phone lock screen).
9. **Emergency Guidance:** Always accessible offline—review de-escalation steps and emergency contact rules.
10. **Profile & Settings:** Check session expiration, toggle offline test mode if needed, and tap **Secure Logout & Wipe Local Cache** at the end of your shift or if device security is at risk.
