const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const config = require('../config');
const { appendAuditLog, hashPassword } = require('../services/security');

const INCIDENT_CATEGORIES = [
  { slug: 'public-safety-concern', name: 'Public Safety Concern', description: 'Safety hazards, crowd disturbance, or immediate threats requiring protective coordination.', default_severity: 'critical', default_sla_minutes: 15, requires_legal_review: 1 },
  { slug: 'infrastructure-problem', name: 'Infrastructure Problem', description: 'Access road disruption, shelter/lighting issues, or structural constraints.', default_severity: 'medium', default_sla_minutes: 90, requires_legal_review: 0 },
  { slug: 'accessibility-concern', name: 'Accessibility Concern', description: 'Barriers affecting elderly, pregnant, or persons with disabilities accessing voting areas.', default_severity: 'medium', default_sla_minutes: 60, requires_legal_review: 0 },
  { slug: 'administrative-observation', name: 'Administrative Observation', description: 'Late opening, materials arrival timing, queue management, or procedural administration notes.', default_severity: 'low', default_sla_minutes: 120, requires_legal_review: 0 },
  { slug: 'communications-outage', name: 'Communications Outage', description: 'Mobile network degradation, power failure, or observer connectivity disruption.', default_severity: 'high', default_sla_minutes: 45, requires_legal_review: 0 },
  { slug: 'equipment-failure', name: 'Equipment Failure', description: 'Observed technical or accreditation/verification device malfunction.', default_severity: 'high', default_sla_minutes: 45, requires_legal_review: 0 },
  { slug: 'suspected-procedural-irregularity', name: 'Suspected Procedural Irregularity', description: 'Unverified allegation requiring documented human review and corroboration.', default_severity: 'high', default_sla_minutes: 30, requires_legal_review: 1 },
  { slug: 'other-authorised-observation', name: 'Other Authorised Observation', description: 'General authorised situational report not covered by primary categories.', default_severity: 'low', default_sla_minutes: 180, requires_legal_review: 0 },
  { slug: 'emergency-violence-disruption', name: 'Emergency SOS — Violence / Thugs / Ballot Theft', description: 'Priority emergency alert from polling agent regarding thugs, ballot box stealing, or violence.', default_severity: 'critical', default_sla_minutes: 5, requires_legal_review: 1 },
];

function seedDatabase(db) {
  const existingPus = db.prepare('SELECT COUNT(*) as c FROM polling_units').get().c;
  const dataset = JSON.parse(fs.readFileSync(config.geographyJsonPath, 'utf8'));
  const now = new Date().toISOString();
  const demoPassHash = hashPassword(config.demoPassword);

  db.exec('BEGIN IMMEDIATE;');
  try {
    // 1. Jigawa State
    db.prepare(`
      INSERT INTO states (code, name, is_active, center_lat, center_lng, data_source, verification_status, created_at)
      VALUES (?, ?, 1, ?, ?, ?, 'source_verified', ?)
      ON CONFLICT(code) DO UPDATE SET name = excluded.name, is_active = 1
    `).run('JG', 'Jigawa', 12.2280, 9.5616, dataset.source || 'INEC Polling Units Open Dataset', now);

    const stateId = db.prepare("SELECT id FROM states WHERE code = 'JG'").get().id;

    // 2. All 27 LGAs, 287 Wards, 4,509 Polling Units (bulk fast insert if not already seeded)
    if (existingPus < 4509) {
      const insertLga = db.prepare(`
        INSERT INTO local_government_areas (state_id, code, name, center_lat, center_lng, data_source, verification_status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, 'source_verified', ?)
        ON CONFLICT(state_id, code) DO UPDATE SET name = excluded.name, center_lat = excluded.center_lat, center_lng = excluded.center_lng
      `);
      const insertWard = db.prepare(`
        INSERT INTO wards (lga_id, code, name, center_lat, center_lng, data_source, verification_status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ON CONFLICT(lga_id, code) DO UPDATE SET name = excluded.name, center_lat = excluded.center_lat, center_lng = excluded.center_lng
      `);
      const insertPu = db.prepare(`
        INSERT INTO polling_units (ward_id, code, name, latitude, longitude, location_notes, data_source, verification_status, is_active, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
        ON CONFLICT(ward_id, code) DO UPDATE SET name = excluded.name, latitude = excluded.latitude, longitude = excluded.longitude, verification_status = excluded.verification_status
      `);

      for (const lga of dataset.lgas) {
        insertLga.run(stateId, lga.code, lga.name, lga.lat, lga.lng, dataset.source || 'INEC Open Dataset', now);
        const lgaId = db.prepare('SELECT id FROM local_government_areas WHERE state_id = ? AND code = ?').get(stateId, lga.code).id;

        for (const ward of lga.wards) {
          insertWard.run(lgaId, ward.code, ward.name, ward.lat, ward.lng, dataset.source || 'INEC Open Dataset', ward.verification_status || 'unverified', now);
          const wardId = db.prepare('SELECT id FROM wards WHERE lga_id = ? AND code = ?').get(lgaId, ward.code).id;

          for (const pu of ward.polling_units) {
            const notes = pu.verification_status === 'source_verified'
              ? 'Internal geocoded INEC open-dataset reference'
              : 'Ward-centroid estimated coordinate pending field verification';
            insertPu.run(wardId, pu.code, pu.name, pu.lat, pu.lng, notes, dataset.source || 'INEC Open Dataset', pu.verification_status || 'unverified', now);
          }
        }
      }
    }

    // 3. Incident Categories
    const upsertCat = db.prepare(`
      INSERT INTO incident_categories (slug, name, description, default_severity, default_sla_minutes, requires_legal_review, is_active)
      VALUES (?, ?, ?, ?, ?, ?, 1)
      ON CONFLICT(slug) DO UPDATE SET name = excluded.name, default_severity = excluded.default_severity, default_sla_minutes = excluded.default_sla_minutes
    `);
    for (const c of INCIDENT_CATEGORIES) {
      upsertCat.run(c.slug, c.name, c.description, c.default_severity, c.default_sla_minutes, c.requires_legal_review);
    }

    // 4. Demo Accounts across all 12 roles + 2 Polling Agents (Dutse + Hadejia)
    const dutse = db.prepare("SELECT id FROM local_government_areas WHERE code = 'DUT'").get();
    const hadejia = db.prepare("SELECT id FROM local_government_areas WHERE code = 'HDJ'").get();
    const dutseWard = dutse ? db.prepare('SELECT id FROM wards WHERE lga_id = ? LIMIT 1').get(dutse.id) : null;
    const dutsePu = dutseWard ? db.prepare('SELECT id FROM polling_units WHERE ward_id = ? LIMIT 1').get(dutseWard.id) : null;
    const hadejiaWard = hadejia ? db.prepare('SELECT id FROM wards WHERE lga_id = ? LIMIT 1').get(hadejia.id) : null;
    const hadejiaPu = hadejiaWard ? db.prepare('SELECT id FROM polling_units WHERE ward_id = ? LIMIT 1').get(hadejiaWard.id) : null;

    const accounts = [
      ['Adebayo Super Admin', 'superadmin@emora.local', 'super_admin', stateId, null, null],
      ['Dr. Bello State Director', 'director@emora.local', 'state_director', stateId, null, null],
      ['Aminu Control Manager', 'manager@emora.local', 'control_room_manager', stateId, null, null],
      ['Suleiman Dutse Coordinator', 'dutse.coord@emora.local', 'lga_coordinator', stateId, dutse?.id ?? null, null],
      ['Fatima Hadejia Coordinator', 'hadejia.coord@emora.local', 'lga_coordinator', stateId, hadejia?.id ?? null, null],
      ['Zainab Dutse Ward Coord', 'ward.dutse@emora.local', 'ward_coordinator', stateId, dutse?.id ?? null, dutseWard?.id ?? null],
      ['Kemi Incident Officer', 'incident.officer@emora.local', 'incident_response_officer', stateId, null, null],
      ['Bala Evidence Officer', 'evidence.officer@emora.local', 'evidence_officer', stateId, null, null],
      ['Barr. Zainab Legal Compliance', 'legal@emora.local', 'legal_compliance_officer', stateId, null, null],
      ['Musa Cybersec Admin', 'security@emora.local', 'cybersecurity_admin', stateId, null, null],
      ['Sadiq Read-Only Viewer', 'viewer@emora.local', 'management_viewer', stateId, null, null],
      ['Hauwa Internal Auditor', 'auditor@emora.local', 'auditor', stateId, null, null],
      ['Ibrahim Field Observer', 'observer.dutse@emora.local', 'field_observer', stateId, dutse?.id ?? null, dutseWard?.id ?? null],
      ['Aisha Hadejia Agent', 'observer.hadejia@emora.local', 'field_observer', stateId, hadejia?.id ?? null, hadejiaWard?.id ?? null],
    ];

    const upsertUser = db.prepare(`
      INSERT INTO users (public_id, name, email, phone, password_hash, role, account_status, assigned_state_id, assigned_lga_id, assigned_ward_id, created_at)
      VALUES (?, ?, ?, ?, ?, ?, 'active', ?, ?, ?, ?)
      ON CONFLICT(email) DO UPDATE SET name = excluded.name, role = excluded.role, assigned_state_id = excluded.assigned_state_id, assigned_lga_id = excluded.assigned_lga_id, assigned_ward_id = excluded.assigned_ward_id
    `);

    for (let i = 0; i < accounts.length; i += 1) {
      const [name, email, role, st, lga, ward] = accounts[i];
      const phone = `+234800000${String(100 + i)}`;
      upsertUser.run(crypto.randomUUID(), name, email, phone, demoPassHash, role, st, lga, ward, now);
    }

    const dutseCoord = db.prepare("SELECT id FROM users WHERE email = 'dutse.coord@emora.local'").get();
    const hadejiaCoord = db.prepare("SELECT id FROM users WHERE email = 'hadejia.coord@emora.local'").get();
    const obsDutse = db.prepare("SELECT id FROM users WHERE email = 'observer.dutse@emora.local'").get();
    const obsHadejia = db.prepare("SELECT id FROM users WHERE email = 'observer.hadejia@emora.local'").get();
    const manager = db.prepare("SELECT id FROM users WHERE email = 'manager@emora.local'").get();
    const superAdmin = db.prepare("SELECT id FROM users WHERE email = 'superadmin@emora.local'").get();

    const upsertProfile = db.prepare(`
      INSERT INTO observer_profiles (public_id, user_id, observer_code, state_id, lga_id, ward_id, polling_unit_id, coordinator_user_id, training_status, operational_status, created_at)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'completed', 'active', ?)
      ON CONFLICT(user_id) DO UPDATE SET lga_id = excluded.lga_id, ward_id = excluded.ward_id, polling_unit_id = excluded.polling_unit_id
    `);

    if (obsDutse && dutse) {
      upsertProfile.run(crypto.randomUUID(), obsDutse.id, 'EMR-JG-0001', stateId, dutse.id, dutseWard?.id ?? null, dutsePu?.id ?? null, dutseCoord?.id ?? null, now);
    }
    if (obsHadejia && hadejia) {
      upsertProfile.run(crypto.randomUUID(), obsHadejia.id, 'EMR-JG-0002', stateId, hadejia.id, hadejiaWard?.id ?? null, hadejiaPu?.id ?? null, hadejiaCoord?.id ?? null, now);
    }

    // 5. Default Shared Forum Channel + Pinned Starter Message + Announcement
    db.prepare(`
      INSERT INTO chat_channels (public_id, slug, name, description, state_id, is_active, created_at)
      VALUES (?, 'jigawa-polling-agents-forum', 'Jigawa State Polling Agents General Forum', 'Unified group chat forum for all authorised Jigawa polling agents across 27 LGAs.', ?, 1, ?)
      ON CONFLICT(slug) DO NOTHING
    `).run(crypto.randomUUID(), stateId, now);

    const channel = db.prepare("SELECT id FROM chat_channels WHERE slug = 'jigawa-polling-agents-forum'").get();
    const msgCount = db.prepare('SELECT COUNT(*) as c FROM chat_messages WHERE chat_channel_id = ?').get(channel.id).c;
    if (msgCount === 0 && manager) {
      db.prepare(`
        INSERT INTO chat_messages (public_id, chat_channel_id, user_id, topic, body, is_pinned, is_internal_non_official, created_at)
        VALUES (?, ?, ?, 'guidance', ?, 1, 1, ?)
      `).run(
        crypto.randomUUID(),
        channel.id,
        manager.id,
        'Welcome all Jigawa polling agents across all 27 LGAs! Use this shared group chat to ask questions and share operational updates. Keep all reports factual and non-official.',
        now
      );
    }

    const annCount = db.prepare('SELECT COUNT(*) as c FROM operational_announcements').get().c;
    if (annCount === 0 && manager) {
      db.prepare(`
        INSERT INTO operational_announcements (title, body, severity, target_state_id, published_by_user_id, published_at, created_at)
        VALUES (?, ?, 'info', ?, ?, ?, ?)
      `).run(
        'Jigawa State Monitoring Posture Active (27 LGAs / 287 Wards / 4,509 Polling Units)',
        'All field reports and SOS alerts remain strictly internal and non-official. Never interfere with INEC officials or citizens voting choices.',
        stateId,
        manager.id,
        now,
        now
      );
    }

    seedPresentationData(db, { stateId, channelId: channel.id, demoPassHash, manager, superAdmin, obsDutse, obsHadejia, now });

    db.exec('COMMIT;');
  } catch (err) {
    db.exec('ROLLBACK;');
    throw err;
  }
}

function seedPresentationData(db, ctx) {
  const { stateId, channelId, demoPassHash, manager, superAdmin, obsDutse, obsHadejia } = ctx;
  if (db.prepare('SELECT COUNT(*) as c FROM observations').get().c > 0) {
    return;
  }

  const extraAgents = [
    ['Musa Gumel Agent', 'observer.gumel@emora.local', 'GUM', 'EMR-JG-0003'],
    ['Sadiya Kazaure Agent', 'observer.kazaure@emora.local', 'KZR', 'EMR-JG-0004'],
    ['Kabiru Ringim Agent', 'observer.ringim@emora.local', 'RNG', 'EMR-JG-0005'],
    ['Habiba Birnin Kudu Agent', 'observer.bkudu@emora.local', 'BKD', 'EMR-JG-0006'],
    ['Aliyu Jahun Agent', 'observer.jahun@emora.local', 'JHN', 'EMR-JG-0007'],
    ['Zara Kafin Hausa Agent', 'observer.kfhausa@emora.local', 'KFH', 'EMR-JG-0008'],
    ['Usman Babura Agent', 'observer.babura@emora.local', 'BAB', 'EMR-JG-0009'],
    ['Maryam Maigatari Agent', 'observer.maigatari@emora.local', 'MGT', 'EMR-JG-0010'],
    ['Nuhu Gwaram Agent', 'observer.gwaram@emora.local', 'GWR', 'EMR-JG-0011'],
    ['Rabi Kiyawa Agent', 'observer.kiyawa@emora.local', 'KYW', 'EMR-JG-0012'],
  ];

  const getLga = db.prepare('SELECT id, name, center_lat, center_lng FROM local_government_areas WHERE state_id = ? AND code = ?');
  const getWardPu = db.prepare(`
    SELECT w.id as ward_id, w.name as ward_name, p.id as pu_id, p.name as pu_name, p.code as pu_code, p.latitude, p.longitude
    FROM wards w
    JOIN polling_units p ON p.ward_id = w.id
    WHERE w.lga_id = ?
    ORDER BY p.id ASC
    LIMIT 1 OFFSET 1
  `);

  const sectorAgents = [];
  if (obsDutse) sectorAgents.push({ user: obsDutse, code: 'DUT' });
  if (obsHadejia) sectorAgents.push({ user: obsHadejia, code: 'HDJ' });

  for (let i = 0; i < extraAgents.length; i += 1) {
    const [name, email, lgaCode, obsCode] = extraAgents[i];
    const lga = getLga.get(stateId, lgaCode);
    if (!lga) continue;
    const wp = getWardPu.get(lga.id);
    const createdAt = new Date(Date.now() - (45 + i * 3) * 60000).toISOString();

    db.prepare(`
      INSERT INTO users (public_id, name, email, phone, password_hash, role, account_status, assigned_state_id, assigned_lga_id, assigned_ward_id, created_at)
      VALUES (?, ?, ?, ?, ?, 'field_observer', 'active', ?, ?, ?, ?)
      ON CONFLICT(email) DO NOTHING
    `).run(crypto.randomUUID(), name, email, `+234803555${String(100 + i)}`, demoPassHash, stateId, lga.id, wp?.ward_id ?? null, createdAt);

    const u = db.prepare('SELECT * FROM users WHERE email = ?').get(email);
    if (u) {
      db.prepare(`
        INSERT INTO observer_profiles (public_id, user_id, observer_code, state_id, lga_id, ward_id, polling_unit_id, coordinator_user_id, training_status, operational_status, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'completed', 'active', ?)
        ON CONFLICT(user_id) DO NOTHING
      `).run(crypto.randomUUID(), u.id, obsCode, stateId, lga.id, wp?.ward_id ?? null, wp?.pu_id ?? null, manager?.id ?? null, createdAt);
      sectorAgents.push({ user: u, code: lgaCode });
    }
  }

  // Build lookup helper for all 12 sectors
  const sectors = sectorAgents.map(({ user, code }) => {
    const lga = getLga.get(stateId, code);
    const wp = db.prepare(`
      SELECT w.id as ward_id, w.name as ward_name, p.id as pu_id, p.name as pu_name, p.code as pu_code, p.latitude, p.longitude
      FROM wards w
      JOIN polling_units p ON p.ward_id = w.id
      WHERE w.lga_id = ?
      ORDER BY p.id ASC
      LIMIT 1 OFFSET 2
    `).get(lga.id);
    return { user, code, lga, wp };
  });

  // 16 Realistic Field Observations
  const obsSamples = [
    ['opening_check', 'low', 'Polling unit opened peacefully at 08:25 WAT with orderly voter queue.', 'verified'],
    ['accreditation_bvas', 'low', 'BVAS accreditation proceeding smoothly with zero device downtime.', 'verified'],
    ['materials_arrival', 'medium', 'Sensitive materials verified intact by party agents on site.', 'corroborated'],
    ['queue_management', 'low', 'Separate elderly and female accessibility lane established peacefully.', 'verified'],
    ['accessibility', 'medium', 'Wheelchair access ramp arranged near shaded waiting canopy.', 'under_review'],
    ['logistics', 'low', 'Shade canopies and drinking water stations active outside perimeter.', 'verified'],
    ['accreditation_bvas', 'medium', 'Minor solar battery swap performed on BVAS unit without queue interruption.', 'corroborated'],
    ['opening_check', 'low', 'All party agents checked into observation zone cleanly.', 'verified'],
  ];

  const insertObs = db.prepare(`
    INSERT INTO observations (public_id, client_uuid, user_id, observer_profile_id, state_id, lga_id, ward_id, polling_unit_id, category, urgency, description, original_captured_at, received_at, latitude, longitude, location_consent_granted, verification_status, is_internal_non_official, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, 1, ?)
  `);

  for (let i = 0; i < 16; i += 1) {
    const sec = sectors[i % sectors.length];
    const [cat, urg, desc, ver] = obsSamples[i % obsSamples.length];
    const ts = new Date(Date.now() - (120 - i * 6) * 60000).toISOString();
    const prof = db.prepare('SELECT id FROM observer_profiles WHERE user_id = ?').get(sec.user.id);
    insertObs.run(
      crypto.randomUUID(),
      crypto.randomUUID(),
      sec.user.id,
      prof?.id ?? null,
      stateId,
      sec.lga.id,
      sec.wp?.ward_id ?? null,
      sec.wp?.pu_id ?? null,
      cat,
      urg,
      `${sec.lga.name} (${sec.wp?.ward_name || 'Ward'}): ${desc}`,
      ts,
      ts,
      sec.wp?.latitude ?? sec.lga.center_lat,
      sec.wp?.longitude ?? sec.lga.center_lng,
      ver,
      ts
    );
  }

  // 12 Realistic Incidents across Jigawa LGAs (plotted as blinking beacons on GIS map)
  const incidentSpecs = [
    [0, 'equipment-failure', 'BVAS Battery Replacement Needed', 'Secondary BVAS unit battery drained rapidly; replacement battery requested via INEC SPO.', 'high', 'under_review', 'under_review', 0],
    [1, 'communications-outage', 'Weak Cellular Signal at Ward Axis', 'Mobile network intermittently dropping near riverine ward border; SMS fallback used.', 'medium', 'resolved', 'corroborated', 0],
    [2, 'accessibility-concern', 'Heavy Crowd Congestion at Entry Gate', 'Over 300 voters queuing at narrow entrance; request queue marshals for elderly safety.', 'medium', 'resolved', 'verified', 320],
    [3, 'suspected-procedural-irregularity', 'Queue Counting Protocol Clarification', 'Unverified agent report questioning queue cutoff procedure; awaiting LGA coordinator verification.', 'high', 'under_review', 'submitted', 45],
    [4, 'public-safety-concern', 'Unauthorized Youth Gathering Dispersed', 'Vocal crowd gathered 80m from polling unit perimeter; dispersed calmly after security dialogue.', 'critical', 'resolved', 'verified', 60],
    [5, 'infrastructure-problem', 'Rain Wind Damaged Shade Canopy', 'Afternoon wind loosened temporary waiting canopy; relocated voters safely to school veranda.', 'low', 'closed', 'closed', 25],
    [6, 'equipment-failure', 'Thumbprint Scanner Delay Reported', 'Slow biometric capture reported on older voters; manual backup guidance requested from officials.', 'medium', 'submitted', 'submitted', 18],
    [7, 'public-safety-concern', 'Thugs Intimidation Attempt Outside Gate', 'Unidentified thugs attempted to intimidate voters outside perimeter; quick security intervention restored calm.', 'critical', 'resolved', 'corroborated', 40],
    [8, 'administrative-observation', 'Delayed Mat Arrival Rescheduled', 'Polling materials arrived 35 minutes past schedule due to bridge diversion; accreditation extended.', 'low', 'closed', 'closed', 0],
    [9, 'communications-outage', 'Power Bank Depleted at Border PU', 'Agent device power critically low at Maigatari border ward; backup battery courier dispatched.', 'high', 'under_review', 'under_review', 0],
    [10, 'public-safety-concern', 'Polling Unit Perimeter Tension', 'Heated verbal dispute near ballot stamping table; security personnel intervened safely.', 'critical', 'under_review', 'under_review', 30],
    [11, 'accessibility-concern', 'Elderly Voter Priority Access Needed', 'High turnout of senior citizens waiting in midday sun; shaded seating arranged.', 'medium', 'resolved', 'verified', 55],
  ];

  const getCatId = db.prepare('SELECT id FROM incident_categories WHERE slug = ?');
  const insertInc = db.prepare(`
    INSERT INTO incidents (public_id, reference_code, client_uuid, incident_category_id, reporter_user_id, observer_profile_id, state_id, lga_id, ward_id, polling_unit_id, title, description, severity, lifecycle_status, verification_status, people_affected_aggregate, immediate_safety_concern, requested_response, latitude, longitude, location_consent_granted, original_reported_at, received_at, sla_due_at, is_internal_non_official, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, ?, ?, 1, ?)
  `);

  const createdIncidents = [];
  for (let i = 0; i < incidentSpecs.length; i += 1) {
    const [secIdx, catSlug, title, desc, sev, life, ver, affected] = incidentSpecs[i];
    const sec = sectors[secIdx % sectors.length];
    const cat = getCatId.get(catSlug) || db.prepare('SELECT id FROM incident_categories LIMIT 1').get();
    const prof = db.prepare('SELECT id FROM observer_profiles WHERE user_id = ?').get(sec.user.id);
    const ts = new Date(Date.now() - (95 - i * 7) * 60000).toISOString();
    const refCode = `EMR-INC-2026-${String(i + 1).padStart(5, '0')}`;
    const pubId = crypto.randomUUID();

    insertInc.run(
      pubId,
      refCode,
      crypto.randomUUID(),
      cat.id,
      sec.user.id,
      prof?.id ?? null,
      stateId,
      sec.lga.id,
      sec.wp?.ward_id ?? null,
      sec.wp?.pu_id ?? null,
      title,
      desc,
      sev,
      life,
      ver,
      affected,
      sev === 'critical' ? 1 : 0,
      'Control Room coordination & human verification.',
      sec.wp?.latitude ?? sec.lga.center_lat,
      sec.wp?.longitude ?? sec.lga.center_lng,
      ts,
      ts,
      new Date(Date.now() + 30 * 60000).toISOString(),
      ts
    );

    const incRow = db.prepare('SELECT * FROM incidents WHERE public_id = ?').get(pubId);
    createdIncidents.push({ incRow, sec });
    db.prepare(`
      INSERT INTO incident_status_histories (incident_id, changed_by_user_id, from_lifecycle_status, to_lifecycle_status, from_verification_status, to_verification_status, reason, created_at)
      VALUES (?, ?, 'submitted', ?, 'submitted', ?, 'Operational Control Room review log.', ?)
    `).run(incRow.id, manager?.id || sec.user.id, life, ver, ts);
  }

  // 3 Resolved/Acknowledged Demo SOS Alerts (history populated without triggering active blaring siren on boot)
  const sosSpecs = [
    [createdIncidents[4], 'thugs_intimidation', 'Security patrol deployed and perimeter confirmed calm.'],
    [createdIncidents[7], 'agent_safety_threat', 'Agent relocated safely; LGA coordinator checked in.'],
    [createdIncidents[10], 'polling_unit_disruption', 'Dispute resolved peacefully; voting resumed smoothly.'],
  ];
  for (const [entry, emType, ackNotes] of sosSpecs) {
    const { incRow, sec } = entry;
    const prof = db.prepare('SELECT id FROM observer_profiles WHERE user_id = ?').get(sec.user.id);
    db.prepare(`
      INSERT INTO emergency_alerts (public_id, incident_id, reporter_user_id, observer_profile_id, state_id, lga_id, ward_id, polling_unit_id, emergency_type, priority, status, summary, latitude, longitude, location_consent_granted, triggered_at, acknowledged_by_user_id, acknowledged_at, acknowledgment_notes, is_internal_non_official, created_at)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'emergency', 'acknowledged', ?, ?, ?, 1, ?, ?, ?, ?, 1, ?)
    `).run(
      crypto.randomUUID(),
      incRow.id,
      sec.user.id,
      prof?.id ?? null,
      stateId,
      sec.lga.id,
      sec.wp?.ward_id ?? null,
      sec.wp?.pu_id ?? null,
      emType,
      incRow.description,
      incRow.latitude,
      incRow.longitude,
      incRow.created_at,
      manager?.id || superAdmin?.id || sec.user.id,
      new Date().toISOString(),
      ackNotes,
      incRow.created_at
    );
  }

  // Non-Official Result Document Observations across ALL 5 Election Races & 12 Jigawa LGAs on PUs id > 5 (leaving id=1 free for automated test)
  const targetPartyTotals = {
    APC: 4856980,
    ADC: 2060890,
    PDP: 1000780,
    NDC: 978990,
    NNPP: 877890,
    APM: 230000,
    ACCORD: 86000,
  };
  const raceSpecs = [
    ['presidential', 25],
    ['governorship', 24],
    ['senatorial', 19],
    ['house_of_reps', 17],
    ['state_assembly', 15],
  ];
  const lgaWeights = [11, 10, 8, 9, 9, 10, 7, 9, 6, 8, 6, 7]; // sums to 100
  const activeSectors = sectors.slice(0, 12).filter((s) => s.wp?.pu_id && s.wp.pu_id > 5);

  const insertResultStmt = db.prepare(`
    INSERT INTO result_document_submissions (public_id, submitted_by_user_id, state_id, lga_id, ward_id, polling_unit_id, election_type, accredited_voters_observed, total_valid_votes_observed, party_tallies_json, verification_status, discrepancy_flag, discrepancy_notes, is_internal_non_official, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', ?, ?, 1, ?)
  `);

  const raceTotalsAllocated = { APC: 0, ADC: 0, PDP: 0, NDC: 0, NNPP: 0, APM: 0, ACCORD: 0 };
  for (let rIdx = 0; rIdx < raceSpecs.length; rIdx += 1) {
    const [electionType, racePct] = raceSpecs[rIdx];
    const isLastRace = rIdx === raceSpecs.length - 1;
    const raceBudget = {};
    for (const [code, grandTotal] of Object.entries(targetPartyTotals)) {
      const share = isLastRace ? (grandTotal - raceTotalsAllocated[code]) : Math.floor((grandTotal * racePct) / 100);
      raceTotalsAllocated[code] += share;
      raceBudget[code] = share;
    }

    const sectorAllocated = { APC: 0, ADC: 0, PDP: 0, NDC: 0, NNPP: 0, APM: 0, ACCORD: 0 };
    for (let i = 0; i < activeSectors.length; i += 1) {
      const sec = activeSectors[i];
      const isLastSector = i === activeSectors.length - 1;
      const weight = lgaWeights[i % lgaWeights.length];
      const tallies = {};
      let valid = 0;
      for (const [code, raceTotal] of Object.entries(raceBudget)) {
        const v = isLastSector ? (raceTotal - sectorAllocated[code]) : Math.floor((raceTotal * weight) / 100);
        sectorAllocated[code] += v;
        tallies[code] = v;
        valid += v;
      }
      const acc = Math.round(valid * 1.05);
      const offsetMins = (raceSpecs.length - rIdx) * 14 + (activeSectors.length - i);
      const ts = new Date(Date.now() - offsetMins * 60000).toISOString();

      // Include one conflicting peer submission on sector 4 governorship before its authoritative row
      if (electionType === 'governorship' && i === 4) {
        const peerTallies = { ...tallies, APC: tallies.APC - 15 };
        const peerValid = valid - 15;
        insertResultStmt.run(
          crypto.randomUUID(),
          sectors[3].user.id,
          stateId,
          sec.lga.id,
          sec.wp.ward_id,
          sec.wp.pu_id,
          electionType,
          acc,
          peerValid,
          JSON.stringify(peerTallies),
          1,
          `Peer submission reported ${valid} valid votes; flagged for human verification.`,
          new Date(Date.now() - (offsetMins + 1) * 60000).toISOString()
        );
        insertResultStmt.run(
          crypto.randomUUID(),
          sec.user.id,
          stateId,
          sec.lga.id,
          sec.wp.ward_id,
          sec.wp.pu_id,
          electionType,
          acc,
          valid,
          JSON.stringify(tallies),
          1,
          `Peer submission reported ${peerValid} valid votes; flagged for human verification.`,
          ts
        );
      } else {
        insertResultStmt.run(
          crypto.randomUUID(),
          sec.user.id,
          stateId,
          sec.lga.id,
          sec.wp.ward_id,
          sec.wp.pu_id,
          electionType,
          acc,
          valid,
          JSON.stringify(tallies),
          0,
          null,
          ts
        );
      }
    }
  }

  // 4 Verified Evidence Files
  fs.mkdirSync(config.evidenceDir, { recursive: true });
  const tinyJpeg = Buffer.from([0xff, 0xd8, 0xff, 0xe0, 0x00, 0x10, 0x4a, 0x46, 0x49, 0x46, 0x00, 0x01, 0xff, 0xd9]);
  const evHash = crypto.createHash('sha256').update(tinyJpeg).digest('hex');
  for (let i = 0; i < 4; i += 1) {
    const sec = sectors[i % sectors.length];
    const filename = `demo-evidence-${i + 1}.jpg`;
    fs.writeFileSync(path.join(config.evidenceDir, filename), tinyJpeg);
    const evPub = crypto.randomUUID();
    const ts = new Date(Date.now() - (50 - i * 8) * 60000).toISOString();
    db.prepare(`
      INSERT INTO evidence_files (public_id, client_uuid, uploader_user_id, incident_id, state_id, lga_id, ward_id, original_filename, stored_path, mime_type, size_bytes, sha256_hash, description, captured_at, is_internal_non_official, created_at)
      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'image/jpeg', ?, ?, ?, ?, 1, ?)
    `).run(evPub, crypto.randomUUID(), sec.user.id, createdIncidents[i]?.incRow?.id ?? null, stateId, sec.lga.id, sec.wp?.ward_id ?? null, filename, filename, tinyJpeg.length, evHash, `Field verification photo (${sec.lga.name})`, ts, ts);
    const evRow = db.prepare('SELECT id FROM evidence_files WHERE public_id = ?').get(evPub);
    db.prepare(`
      INSERT INTO evidence_custody_logs (evidence_file_id, actor_user_id, action, sha256_at_event, notes, created_at)
      VALUES (?, ?, 'uploaded', ?, 'SHA-256 checksum verified on intake', ?)
    `).run(evRow.id, sec.user.id, evHash, ts);
  }

  // 7 Additional Lively Group Chat Messages (WhatsApp-style conversation across Jigawa LGAs)
  const chatSeed = [
    [0, 'accreditation', 'Good morning colleagues! Dutse PU-01 started BVAS accreditation smoothly at 08:30 WAT.', null],
    [1, 'accreditation', 'Same in Hadejia Central — queues are calm and priority line for elders is set up.', 'first'],
    [2, 'logistics', 'Gumel Ward 02 agents: quick question, did everyone get the afternoon backup battery pack?', null],
    [3, 'logistics', 'Yes! Kazaure Ward 01 received ours from the LGA coordinator an hour ago.', 'prev'],
    [4, 'safety', 'Ringim axis is peaceful. Security patrol is visible outside the perimeter.', null],
    [5, 'general', 'Remember to upload clear photos via Evidence Vault and keep every report marked Non-Official.', null],
    [0, 'general', 'Copy that! All Jigawa updates flowing smoothly on the Control Room dashboard.', null],
  ];

  let firstChatId = null;
  let prevChatId = null;
  for (let i = 0; i < chatSeed.length; i += 1) {
    const [secIdx, topic, body, replyRef] = chatSeed[i];
    const sec = sectors[secIdx % sectors.length];
    const ts = new Date(Date.now() - (35 - i * 4) * 60000).toISOString();
    const replyId = replyRef === 'first' ? firstChatId : replyRef === 'prev' ? prevChatId : null;
    const pub = crypto.randomUUID();
    db.prepare(`
      INSERT INTO chat_messages (public_id, chat_channel_id, user_id, reply_to_message_id, topic, body, is_pinned, is_internal_non_official, created_at)
      VALUES (?, ?, ?, ?, ?, ?, 0, 1, ?)
    `).run(pub, channelId, sec.user.id, replyId, topic, body, ts);
    const rowId = db.prepare('SELECT id FROM chat_messages WHERE public_id = ?').get(pub).id;
    if (firstChatId === null) firstChatId = rowId;
    prevChatId = rowId;
  }

  // Record authentic hash-chained audit events for presentation Audit Ledger
  appendAuditLog(db, {
    userId: superAdmin?.id || manager?.id || null,
    action: 'system.jigawa_baseline_seeded',
    auditableType: 'State',
    auditableId: stateId,
    after: { lgas: 27, wards: 287, polling_units: 4509, observers: sectors.length },
  });
  appendAuditLog(db, {
    userId: manager?.id || null,
    action: 'incidents.presentation_demo_ready',
    auditableType: 'Incident',
    after: { incidents_seeded: createdIncidents.length, sos_acknowledged: sosSpecs.length },
  });
}

module.exports = { seedDatabase };
