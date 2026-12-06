const crypto = require('node:crypto');
const config = require('../config');
const { appendAuditLog } = require('./security');
const { canAccessRecord, geoWhereClause, hasPermission } = require('./scope');

function createObservation(db, actor, data) {
  const clientUuid = String(data.client_uuid || crypto.randomUUID());
  const existing = db.prepare('SELECT * FROM observations WHERE client_uuid = ?').get(clientUuid);
  if (existing) return { observation: existing, deduplicated: true };

  const profile = db.prepare('SELECT * FROM observer_profiles WHERE user_id = ?').get(actor.id);
  const stateId = data.state_id || profile?.state_id || actor.assigned_state_id || db.prepare('SELECT id FROM states LIMIT 1').get().id;
  const lgaId = data.lga_id || profile?.lga_id || actor.assigned_lga_id || db.prepare('SELECT id FROM local_government_areas WHERE state_id = ? LIMIT 1').get(stateId).id;
  const wardId = data.ward_id || profile?.ward_id || actor.assigned_ward_id || null;
  const puId = data.polling_unit_id || profile?.polling_unit_id || null;
  const consent = data.location_consent_granted ? 1 : 0;
  const now = new Date().toISOString();
  const publicId = crypto.randomUUID();

  db.prepare(`
    INSERT INTO observations (public_id, client_uuid, user_id, observer_profile_id, state_id, lga_id, ward_id, polling_unit_id, category, urgency, description, original_captured_at, received_at, latitude, longitude, location_consent_granted, verification_status, is_internal_non_official, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', 1, ?)
  `).run(
    publicId,
    clientUuid,
    actor.id,
    profile?.id ?? null,
    stateId,
    lgaId,
    wardId,
    puId,
    String(data.category || 'general_observation'),
    String(data.urgency || 'low'),
    String(data.description || ''),
    String(data.original_captured_at || now),
    now,
    consent && data.latitude != null ? Number(data.latitude) : null,
    consent && data.longitude != null ? Number(data.longitude) : null,
    consent,
    now
  );

  const created = db.prepare('SELECT * FROM observations WHERE public_id = ?').get(publicId);
  appendAuditLog(db, {
    userId: actor.id,
    action: 'observation.created',
    auditableType: 'Observation',
    auditableId: created.id,
    after: { public_id: publicId, category: created.category, lga_id: lgaId },
  });

  return { observation: created, deduplicated: false };
}

function createIncident(db, actor, data) {
  const clientUuid = String(data.client_uuid || crypto.randomUUID());
  const existing = db.prepare('SELECT * FROM incidents WHERE client_uuid = ?').get(clientUuid);
  if (existing) return { incident: existing, deduplicated: true };

  const cat = db.prepare('SELECT * FROM incident_categories WHERE id = ?').get(Number(data.incident_category_id || 1))
    || db.prepare('SELECT * FROM incident_categories LIMIT 1').get();
  const profile = db.prepare('SELECT * FROM observer_profiles WHERE user_id = ?').get(actor.id);
  const stateId = data.state_id || profile?.state_id || actor.assigned_state_id || db.prepare('SELECT id FROM states LIMIT 1').get().id;
  const lgaId = data.lga_id || profile?.lga_id || actor.assigned_lga_id || db.prepare('SELECT id FROM local_government_areas WHERE state_id = ? LIMIT 1').get(stateId).id;
  const wardId = data.ward_id || profile?.ward_id || actor.assigned_ward_id || null;
  const puId = data.polling_unit_id || profile?.polling_unit_id || null;
  const consent = data.location_consent_granted ? 1 : 0;
  const now = new Date();
  const nextId = (db.prepare('SELECT MAX(id) as m FROM incidents').get().m || 0) + 1;
  const referenceCode = `EMR-INC-${now.getUTCFullYear()}-${String(nextId).padStart(5, '0')}`;
  const publicId = crypto.randomUUID();
  const slaDue = new Date(now.getTime() + (cat.default_sla_minutes || 60) * 60 * 1000).toISOString();

  db.prepare(`
    INSERT INTO incidents (public_id, reference_code, client_uuid, incident_category_id, reporter_user_id, observer_profile_id, state_id, lga_id, ward_id, polling_unit_id, title, description, severity, lifecycle_status, verification_status, people_affected_aggregate, immediate_safety_concern, requested_response, latitude, longitude, location_consent_granted, original_reported_at, received_at, sla_due_at, is_internal_non_official, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', 'submitted', ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
  `).run(
    publicId,
    referenceCode,
    clientUuid,
    cat.id,
    actor.id,
    profile?.id ?? null,
    stateId,
    lgaId,
    wardId,
    puId,
    String(data.title || cat.name),
    String(data.description || ''),
    String(data.severity || cat.default_severity || 'medium'),
    Number(data.people_affected_aggregate || 0),
    data.immediate_safety_concern ? 1 : 0,
    data.requested_response ? String(data.requested_response) : null,
    consent && data.latitude != null ? Number(data.latitude) : null,
    consent && data.longitude != null ? Number(data.longitude) : null,
    consent,
    String(data.original_reported_at || now.toISOString()),
    now.toISOString(),
    slaDue,
    now.toISOString()
  );

  const created = db.prepare('SELECT * FROM incidents WHERE public_id = ?').get(publicId);

  db.prepare(`
    INSERT INTO incident_status_histories (incident_id, changed_by_user_id, from_lifecycle_status, to_lifecycle_status, from_verification_status, to_verification_status, reason, created_at)
    VALUES (?, ?, NULL, 'submitted', NULL, 'submitted', 'Initial report submitted.', ?)
  `).run(created.id, actor.id, now.toISOString());

  appendAuditLog(db, {
    userId: actor.id,
    action: 'incident.reported',
    auditableType: 'Incident',
    auditableId: created.id,
    after: { reference_code: referenceCode, severity: created.severity, lga_id: lgaId },
  });

  return { incident: created, deduplicated: false };
}

function transitionIncident(db, incident, actor, { lifecycle_status, verification_status, reason, resolution_notes }) {
  if (!canAccessRecord(actor, incident, 'reporter_user_id')) {
    const err = new Error('Out of geographic scope for this incident.');
    err.statusCode = 403;
    throw err;
  }

  const targetLife = lifecycle_status || incident.lifecycle_status;
  const targetVer = verification_status || incident.verification_status;

  if (targetLife === 'closed') {
    if (!hasPermission(actor, 'incidents.close.approve')) {
      const err = new Error('Dual-control closure requires closure approval permission.');
      err.statusCode = 403;
      throw err;
    }
    if (Number(incident.reporter_user_id) === Number(actor.id) || (incident.resolved_by_user_id && Number(incident.resolved_by_user_id) === Number(actor.id))) {
      const err = new Error('Dual-control policy prevents the reporter or resolution proposer from unilaterally approving final closure.');
      err.statusCode = 422;
      throw err;
    }
  }

  const now = new Date().toISOString();
  const resolvedAt = targetLife === 'resolved' ? now : incident.resolved_at;
  const resolvedBy = targetLife === 'resolved' ? actor.id : incident.resolved_by_user_id;
  const closureBy = targetLife === 'closed' ? actor.id : incident.closure_approved_by;
  const closureAt = targetLife === 'closed' ? now : incident.closure_approved_at;
  const notes = resolution_notes || (targetLife === 'resolved' ? reason : incident.resolution_notes);

  db.prepare(`
    UPDATE incidents
    SET lifecycle_status = ?, verification_status = ?, resolved_at = ?, resolved_by_user_id = ?, resolution_notes = ?, closure_approved_by = ?, closure_approved_at = ?
    WHERE id = ?
  `).run(targetLife, targetVer, resolvedAt, resolvedBy, notes, closureBy, closureAt, incident.id);

  db.prepare(`
    INSERT INTO incident_status_histories (incident_id, changed_by_user_id, from_lifecycle_status, to_lifecycle_status, from_verification_status, to_verification_status, reason, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?)
  `).run(incident.id, actor.id, incident.lifecycle_status, targetLife, incident.verification_status, targetVer, reason || 'Status updated.', now);

  appendAuditLog(db, {
    userId: actor.id,
    action: 'incident.transitioned',
    auditableType: 'Incident',
    auditableId: incident.id,
    before: { lifecycle_status: incident.lifecycle_status, verification_status: incident.verification_status },
    after: { lifecycle_status: targetLife, verification_status: targetVer, reason },
  });

  return db.prepare('SELECT * FROM incidents WHERE id = ?').get(incident.id);
}

async function requestAiAdvisory(db, incident, actor) {
  let payload;
  try {
    const controller = new AbortController();
    const timer = setTimeout(() => controller.abort(), 3500);
    const rawBase = config.aiServiceUrl;
    const baseUrl = rawBase.endsWith('/') ? rawBase : `${rawBase}/`;
    const combinedText = `${incident.title || ''}. ${incident.description || ''}`.trim();
    const headers = {
      'Content-Type': 'application/json',
      'X-Emora-Ai-Token': config.aiServiceToken,
    };

    const [catRes, sumRes] = await Promise.all([
      fetch(new URL('api/v1/categorise', baseUrl), {
        method: 'POST',
        headers,
        body: JSON.stringify({
          title: incident.title || null,
          text: combinedText.length >= 3 ? combinedText : 'Field observation incident.',
        }),
        signal: controller.signal,
      }),
      fetch(new URL('api/v1/summarise', baseUrl), {
        method: 'POST',
        headers,
        body: JSON.stringify({
          text: combinedText.length >= 5 ? combinedText : 'Field observation incident report.',
          max_sentences: 2,
        }),
        signal: controller.signal,
      }),
    ]);
    clearTimeout(timer);
    if (catRes.ok || sumRes.ok) {
      const catData = catRes.ok ? await catRes.json() : {};
      const sumData = sumRes.ok ? await sumRes.json() : {};
      payload = {
        is_machine_generated: Boolean(
          catData.machine_generated_advisory ?? sumData.machine_generated_advisory ?? true
        ),
        human_review_required: Boolean(
          catData.requires_human_review ?? sumData.requires_human_review ?? true
        ),
        advisory_notice:
          catData.advisory_disclaimer ||
          sumData.advisory_disclaimer ||
          'Machine-generated advisory assistance only — requires human review.',
        suggested_category: catData.suggested_category || 'other-authorised-observation',
        confidence_hint: catData.confidence_hint ?? null,
        completeness_missing_fields: catData.completeness_missing_fields || [],
        summary: sumData.summary || String(incident.description || '').slice(0, 180),
        disclaimer: config.disclaimer,
      };
    }
  } catch (_) {
    // Graceful local advisory fallback when AI microservice is unreachable
  }

  if (!payload) {
    payload = {
      is_machine_generated: true,
      human_review_required: true,
      advisory_notice: 'Fallback local summary only — requires human review and never alters verification status.',
      suggested_category: 'public-safety-concern',
      summary: String(incident.description || '').slice(0, 180),
      disclaimer: config.disclaimer,
    };
  }

  db.prepare('UPDATE incidents SET ai_advisory_json = ? WHERE id = ?').run(JSON.stringify(payload), incident.id);
  appendAuditLog(db, {
    userId: actor.id,
    action: 'incident.ai_advisory_generated',
    auditableType: 'Incident',
    auditableId: incident.id,
    after: { is_machine_generated: true },
  });

  return payload;
}

function submitResultDocument(db, actor, data) {
  const pu = db.prepare(`
    SELECT p.id, p.ward_id, w.lga_id, l.state_id
    FROM polling_units p
    JOIN wards w ON w.id = p.ward_id
    JOIN local_government_areas l ON l.id = w.lga_id
    WHERE p.id = ?
  `).get(Number(data.polling_unit_id));

  if (!pu) {
    const err = new Error('Polling unit not found.');
    err.statusCode = 422;
    throw err;
  }

  const publicId = crypto.randomUUID();
  const now = new Date().toISOString();
  const totalVotes = Number(data.total_valid_votes_observed || 0);
  const tallies = typeof data.party_tallies === 'string' ? data.party_tallies : JSON.stringify(data.party_tallies || {});

  const prior = db
    .prepare(
      `SELECT id, total_valid_votes_observed FROM result_document_submissions
       WHERE polling_unit_id = ? AND election_type = ? AND submitted_by_user_id != ?`
    )
    .all(pu.id, String(data.election_type || 'governorship'), actor.id);

  let discrepancy = 0;
  let discrepancyNotes = null;
  const conflict = prior.find((r) => Number(r.total_valid_votes_observed) !== totalVotes);
  if (conflict) {
    discrepancy = 1;
    discrepancyNotes = `Observed tally (${totalVotes}) differs from peer internal submission (${conflict.total_valid_votes_observed}); requires human review.`;
    db.prepare('UPDATE result_document_submissions SET discrepancy_flag = 1, discrepancy_notes = ? WHERE id = ?').run(
      discrepancyNotes,
      conflict.id
    );
  }

  db.prepare(`
    INSERT INTO result_document_submissions (public_id, submitted_by_user_id, state_id, lga_id, ward_id, polling_unit_id, election_type, accredited_voters_observed, total_valid_votes_observed, party_tallies_json, verification_status, discrepancy_flag, discrepancy_notes, is_internal_non_official, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'submitted', ?, ?, 1, ?)
  `).run(
    publicId,
    actor.id,
    pu.state_id,
    pu.lga_id,
    pu.ward_id,
    pu.id,
    String(data.election_type || 'governorship'),
    Number(data.accredited_voters_observed || 0),
    totalVotes,
    tallies,
    discrepancy,
    discrepancyNotes,
    now
  );

  const row = db.prepare('SELECT * FROM result_document_submissions WHERE public_id = ?').get(publicId);
  appendAuditLog(db, {
    userId: actor.id,
    action: 'result_document.submitted',
    auditableType: 'ResultDocumentSubmission',
    auditableId: row.id,
    after: { polling_unit_id: pu.id, discrepancy_flag: discrepancy === 1 },
  });

  return row;
}

module.exports = {
  createObservation,
  createIncident,
  transitionIncident,
  requestAiAdvisory,
  submitResultDocument,
};
