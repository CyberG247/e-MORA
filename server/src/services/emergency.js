const crypto = require('node:crypto');
const { appendAuditLog } = require('./security');
const { createIncident } = require('./incidents');
const { canAccessRecord, coordinateTierFor, geoWhereClause, hasPermission } = require('./scope');

const EMERGENCY_TYPES = {
  thugs_intimidation: 'Thugs / Armed Intimidation',
  ballot_box_snatching: 'Ballot Box Snatching / Stealing',
  election_violence: 'Election Violence / Physical Assault',
  polling_unit_disruption: 'Polling Unit Disruption / Destruction',
  agent_safety_threat: 'Polling Agent Immediate Safety Threat',
  other_emergency: 'Other Critical Election Emergency',
};

function resolveEmergencyGeography(db, actor, data) {
  const profile = db.prepare('SELECT * FROM observer_profiles WHERE user_id = ?').get(actor.id);
  const reqPu = data.polling_unit_id
    ? db.prepare(`
        SELECT p.id, p.ward_id, w.lga_id, l.state_id
        FROM polling_units p
        JOIN wards w ON w.id = p.ward_id
        JOIN local_government_areas l ON l.id = w.lga_id
        WHERE p.id = ?
      `).get(Number(data.polling_unit_id))
    : null;

  const fallbackStateId = db.prepare('SELECT id FROM states LIMIT 1').get().id;

  if (actor.role === 'field_observer') {
    const stateId = profile?.state_id || actor.assigned_state_id || fallbackStateId;
    const lgaId = profile?.lga_id || actor.assigned_lga_id || reqPu?.lga_id || db.prepare('SELECT id FROM local_government_areas WHERE state_id = ? LIMIT 1').get(stateId).id;
    const wardId = profile?.ward_id || actor.assigned_ward_id || (reqPu && reqPu.lga_id === lgaId ? reqPu.ward_id : null);
    const puId = reqPu && reqPu.lga_id === lgaId ? reqPu.id : (profile?.polling_unit_id ?? null);
    return { stateId, lgaId, wardId, puId };
  }

  if (actor.role === 'lga_coordinator' || actor.role === 'ward_coordinator') {
    const stateId = actor.assigned_state_id || fallbackStateId;
    const lgaId = actor.assigned_lga_id || reqPu?.lga_id || Number(data.lga_id);
    const wardId = actor.role === 'ward_coordinator'
      ? actor.assigned_ward_id
      : (data.ward_id ? Number(data.ward_id) : (reqPu?.ward_id ?? null));
    const puId = reqPu && reqPu.lga_id === lgaId ? reqPu.id : null;
    return { stateId, lgaId, wardId, puId };
  }

  const stateId = reqPu?.state_id || actor.assigned_state_id || fallbackStateId;
  const lgaId = reqPu?.lga_id || Number(data.lga_id) || actor.assigned_lga_id || db.prepare('SELECT id FROM local_government_areas WHERE state_id = ? LIMIT 1').get(stateId).id;
  const wardId = reqPu?.ward_id || (data.ward_id ? Number(data.ward_id) : null) || actor.assigned_ward_id || null;
  const puId = reqPu?.id ?? null;
  return { stateId, lgaId, wardId, puId };
}

function formatAlertRow(row, tier = 'exact') {
  let lat = null;
  let lng = null;
  if (tier === 'exact') {
    lat = row.latitude;
    lng = row.longitude;
  } else if (tier === 'ward_centroid') {
    lat = row.ward_lat ?? null;
    lng = row.ward_lng ?? null;
  }

  return {
    id: row.id,
    public_id: row.public_id,
    incident_id: row.incident_id,
    reference_code: row.reference_code,
    emergency_type: row.emergency_type,
    type_label: EMERGENCY_TYPES[row.emergency_type] || row.emergency_type,
    priority: row.priority,
    status: row.status,
    summary: row.summary,
    lga_id: row.lga_id,
    lga_name: row.lga_name,
    ward_name: row.ward_name,
    polling_unit_name: row.pu_name,
    polling_unit_code: row.pu_code,
    reporter_name: row.reporter_name,
    reporter_phone: row.reporter_phone,
    observer_code: row.observer_code,
    acknowledged_by_name: row.acknowledged_by_name || null,
    acknowledged_at: row.acknowledged_at || null,
    coordinate_precision: tier,
    latitude: lat,
    longitude: lng,
    triggered_at: row.triggered_at,
    is_internal_non_official: true,
  };
}

function triggerEmergencySos(db, actor, data) {
  const emergencyType = String(data.emergency_type || '');
  if (!Object.hasOwn(EMERGENCY_TYPES, emergencyType)) {
    const err = new Error('Invalid emergency type specified.');
    err.statusCode = 422;
    throw err;
  }

  const clientUuid = String(data.client_uuid || crypto.randomUUID());
  const existingInc = db.prepare('SELECT * FROM incidents WHERE client_uuid = ?').get(clientUuid);
  if (existingInc) {
    const existingAlert = db.prepare(`
      SELECT ea.*, i.reference_code, l.name as lga_name, w.name as ward_name, w.center_lat as ward_lat, w.center_lng as ward_lng,
             p.name as pu_name, p.code as pu_code, u.name as reporter_name, u.phone as reporter_phone, op.observer_code
      FROM emergency_alerts ea
      JOIN incidents i ON i.id = ea.incident_id
      JOIN local_government_areas l ON l.id = ea.lga_id
      LEFT JOIN wards w ON w.id = ea.ward_id
      LEFT JOIN polling_units p ON p.id = ea.polling_unit_id
      JOIN users u ON u.id = ea.reporter_user_id
      LEFT JOIN observer_profiles op ON op.id = ea.observer_profile_id
      WHERE ea.incident_id = ?
    `).get(existingInc.id);

    if (existingAlert) {
      return { alert: formatAlertRow(existingAlert, 'exact'), incident: existingInc, deduplicated: true };
    }
  }

  const typeLabel = EMERGENCY_TYPES[emergencyType];
  const category = db.prepare("SELECT id FROM incident_categories WHERE slug = 'emergency-violence-disruption'").get()
    || db.prepare("SELECT id FROM incident_categories WHERE slug = 'public-safety-concern'").get()
    || db.prepare('SELECT id FROM incident_categories LIMIT 1').get();

  const { stateId, lgaId, wardId, puId } = resolveEmergencyGeography(db, actor, data);
  const summary = String(data.description || '').trim()
    || `URGENT SOS: Polling agent reported ${typeLabel}. Immediate Control Room coordination requested (unverified field SOS).`;

  const { incident } = createIncident(db, actor, {
    client_uuid: clientUuid,
    incident_category_id: category.id,
    state_id: stateId,
    lga_id: lgaId,
    ward_id: wardId,
    polling_unit_id: puId,
    title: `[EMERGENCY SOS] ${typeLabel}`,
    description: summary,
    severity: 'critical',
    immediate_safety_concern: true,
    requested_response: data.requested_response || 'Immediate Control Room priority escalation and observer safety check.',
    location_consent_granted: Boolean(data.location_consent_granted),
    latitude: data.latitude,
    longitude: data.longitude,
    original_reported_at: data.original_reported_at,
  });

  const publicId = crypto.randomUUID();
  const profile = db.prepare('SELECT id FROM observer_profiles WHERE user_id = ?').get(actor.id);
  const now = new Date().toISOString();

  db.prepare(`
    INSERT INTO emergency_alerts (public_id, incident_id, reporter_user_id, observer_profile_id, state_id, lga_id, ward_id, polling_unit_id, emergency_type, priority, status, summary, latitude, longitude, location_consent_granted, triggered_at, is_internal_non_official, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'emergency', 'active', ?, ?, ?, ?, ?, 1, ?)
  `).run(
    publicId,
    incident.id,
    actor.id,
    profile?.id ?? null,
    incident.state_id,
    incident.lga_id,
    incident.ward_id,
    incident.polling_unit_id,
    emergencyType,
    summary,
    incident.latitude,
    incident.longitude,
    incident.location_consent_granted,
    now,
    now
  );

  const alertRow = db.prepare(`
    SELECT ea.*, i.reference_code, l.name as lga_name, w.name as ward_name, w.center_lat as ward_lat, w.center_lng as ward_lng,
           p.name as pu_name, p.code as pu_code, u.name as reporter_name, u.phone as reporter_phone, op.observer_code
    FROM emergency_alerts ea
    JOIN incidents i ON i.id = ea.incident_id
    JOIN local_government_areas l ON l.id = ea.lga_id
    LEFT JOIN wards w ON w.id = ea.ward_id
    LEFT JOIN polling_units p ON p.id = ea.polling_unit_id
    JOIN users u ON u.id = ea.reporter_user_id
    LEFT JOIN observer_profiles op ON op.id = ea.observer_profile_id
    WHERE ea.public_id = ?
  `).get(publicId);

  appendAuditLog(db, {
    userId: actor.id,
    action: 'emergency.sos_triggered',
    auditableType: 'EmergencyAlert',
    auditableId: alertRow.id,
    after: { incident_reference: incident.reference_code, emergency_type: emergencyType, lga_id: alertRow.lga_id },
  });

  // Dispatch scoped database priority notifications
  const candidates = db.prepare(`
    SELECT id, role, assigned_state_id, assigned_lga_id, assigned_ward_id
    FROM users
    WHERE account_status = 'active'
      AND role IN ('super_admin', 'state_director', 'control_room_manager', 'incident_response_officer', 'lga_coordinator', 'ward_coordinator')
  `).all();

  const locationText = [alertRow.lga_name, alertRow.ward_name, alertRow.pu_name ? `${alertRow.pu_name} (${alertRow.pu_code})` : null]
    .filter(Boolean)
    .join(' / ');

  const insertNotif = db.prepare(
    'INSERT INTO notifications (id, user_id, title, body, severity, created_at) VALUES (?, ?, ?, ?, ?, ?)'
  );

  for (const r of candidates) {
    let inScope = false;
    if (r.role === 'super_admin') inScope = true;
    else if (['state_director', 'control_room_manager', 'incident_response_officer'].includes(r.role)) {
      inScope = Number(r.assigned_state_id) === Number(alertRow.state_id);
    } else if (r.role === 'lga_coordinator') {
      inScope = Number(r.assigned_lga_id) === Number(alertRow.lga_id);
    } else if (r.role === 'ward_coordinator') {
      inScope = alertRow.ward_id != null && Number(r.assigned_ward_id) === Number(alertRow.ward_id);
    }
    if (inScope) {
      insertNotif.run(
        crypto.randomUUID(),
        r.id,
        `EMERGENCY SOS: ${typeLabel}`,
        `${incident.reference_code} • ${locationText} — Reported by ${actor.name}. Unverified field SOS requiring immediate attention.`,
        'critical',
        now
      );
    }
  }

  return { alert: formatAlertRow(alertRow, 'exact'), incident, deduplicated: false };
}

function listAlertsFor(db, user, filters = {}) {
  const tier = coordinateTierFor(user);
  const scope = geoWhereClause(user, 'ea', 'reporter_user_id');
  let sql = `
    SELECT ea.*, i.reference_code, l.name as lga_name, w.name as ward_name, w.center_lat as ward_lat, w.center_lng as ward_lng,
           p.name as pu_name, p.code as pu_code, u.name as reporter_name, u.phone as reporter_phone, op.observer_code,
           ack.name as acknowledged_by_name
    FROM emergency_alerts ea
    JOIN incidents i ON i.id = ea.incident_id
    JOIN local_government_areas l ON l.id = ea.lga_id
    LEFT JOIN wards w ON w.id = ea.ward_id
    LEFT JOIN polling_units p ON p.id = ea.polling_unit_id
    JOIN users u ON u.id = ea.reporter_user_id
    LEFT JOIN observer_profiles op ON op.id = ea.observer_profile_id
    LEFT JOIN users ack ON ack.id = ea.acknowledged_by_user_id
    WHERE ${scope.sql}
  `;
  const params = [...scope.params];

  if (filters.status) {
    sql += ' AND ea.status = ?';
    params.push(String(filters.status));
  }
  if (filters.mine_only) {
    sql += ' AND ea.reporter_user_id = ?';
    params.push(user.id);
  }
  sql += ' ORDER BY ea.triggered_at DESC LIMIT 30';

  return db.prepare(sql).all(...params).map((row) => formatAlertRow(row, tier));
}

function acknowledgeAlert(db, publicId, actor, notes = null) {
  const alert = db.prepare('SELECT * FROM emergency_alerts WHERE public_id = ?').get(publicId);
  if (!alert) {
    const err = new Error('Emergency alert not found.');
    err.statusCode = 404;
    throw err;
  }

  if (
    actor.role === 'auditor'
    || !(hasPermission(actor, 'incidents.update') || hasPermission(actor, 'incidents.review') || hasPermission(actor, 'incidents.assign'))
    || !canAccessRecord(actor, alert, 'reporter_user_id')
  ) {
    const err = new Error('You are not authorised to acknowledge this emergency alert.');
    err.statusCode = 403;
    throw err;
  }

  if (alert.status === 'acknowledged') {
    return listAlertsFor(db, actor, {}).find((a) => a.public_id === publicId) || alert;
  }

  const now = new Date().toISOString();
  const safeNotes = notes || 'Control Room acknowledged emergency SOS and silenced active alarm.';

  db.prepare(`
    UPDATE emergency_alerts
    SET status = 'acknowledged', acknowledged_by_user_id = ?, acknowledged_at = ?, acknowledgment_notes = ?
    WHERE id = ?
  `).run(actor.id, now, safeNotes, alert.id);

  db.prepare(
    'INSERT INTO incident_comments (incident_id, user_id, visibility, body, created_at) VALUES (?, ?, ?, ?, ?)'
  ).run(alert.incident_id, actor.id, 'internal', `Control Room acknowledged Emergency SOS: ${safeNotes}`, now);

  appendAuditLog(db, {
    userId: actor.id,
    action: 'emergency.sos_acknowledged',
    auditableType: 'EmergencyAlert',
    auditableId: alert.id,
    before: { status: alert.status },
    after: { status: 'acknowledged', notes: safeNotes },
  });

  return listAlertsFor(db, actor, {}).find((a) => a.public_id === publicId);
}

module.exports = {
  EMERGENCY_TYPES,
  triggerEmergencySos,
  listAlertsFor,
  acknowledgeAlert,
};
