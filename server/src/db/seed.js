const fs = require('node:fs');
const crypto = require('node:crypto');
const config = require('../config');
const { hashPassword } = require('../services/security');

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

    db.exec('COMMIT;');
  } catch (err) {
    db.exec('ROLLBACK;');
    throw err;
  }
}

module.exports = { seedDatabase };
