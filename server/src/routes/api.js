const express = require('express');
const crypto = require('node:crypto');
const multer = require('multer');
const config = require('../config');
const { authenticate, extractToken, requirePermission } = require('../middleware/auth');
const {
  appendAuditLog,
  isAccountActive,
  isAccountLocked,
  issueToken,
  revokeToken,
  verifyAuditChain,
  verifyPassword,
} = require('../services/security');
const { canAccessRecord, geoWhereClause, hasPermission } = require('../services/scope');
const { getGeographyMapData, getIncidentsGeoJson, importGeographyCsv } = require('../services/geography');
const {
  createIncident,
  createObservation,
  requestAiAdvisory,
  submitResultDocument,
  transitionIncident,
} = require('../services/incidents');
const { acknowledgeAlert, EMERGENCY_TYPES, listAlertsFor, triggerEmergencySos } = require('../services/emergency');
const { listMessages, moderateHide, postMessage, togglePin } = require('../services/forum');
const { recordEvidenceDownload, uploadEvidence } = require('../services/evidence');
const { broadcastTallyUpdate, getLiveTally, getPartyDetails, tallyEvents } = require('../services/tally');

const maxUploadBytes = process.env.VERCEL ? 4 * 1024 * 1024 : 10 * 1024 * 1024;
const upload = multer({
  storage: multer.memoryStorage(),
  limits: { fileSize: maxUploadBytes },
});

function respond(res, data, status = 200, extraMeta = {}) {
  return res.status(status).json({
    data,
    meta: {
      is_internal_non_official: true,
      disclaimer: config.disclaimer,
      ...extraMeta,
    },
  });
}

function createApiRouter(db) {
  const router = express.Router();
  const requireAuth = authenticate(db);

  // Public health check
  router.get('/health', (_req, res) => {
    const counts = {
      lgas: db.prepare('SELECT COUNT(*) as c FROM local_government_areas').get().c,
      wards: db.prepare('SELECT COUNT(*) as c FROM wards').get().c,
      polling_units: db.prepare('SELECT COUNT(*) as c FROM polling_units').get().c,
    };
    return respond(res, {
      status: 'healthy',
      runtime: `Node.js ${process.version}`,
      serverless: Boolean(process.env.VERCEL),
      organization: config.organization,
      state: 'Jigawa State (JG)',
      geography: counts,
      timestamp: new Date().toISOString(),
    });
  });

  // Public Read-Only Live Party Vote Tally & Real-Time SSE Stream (Non-Official)
  router.get('/public/live-tally', (req, res) => {
    const electionType = String(req.query.election_type || 'all');
    return respond(res, getLiveTally(db, { electionType }));
  });

  router.get('/public/live-tally/party/:code', (req, res, next) => {
    try {
      const electionType = String(req.query.election_type || 'all');
      return respond(res, getPartyDetails(db, req.params.code, { electionType }));
    } catch (e) {
      return next(e);
    }
  });

  router.get('/public/live-tally/stream', (req, res) => {
    const electionType = String(req.query.election_type || 'all');
    res.setHeader('Content-Type', 'text/event-stream');
    res.setHeader('Cache-Control', 'no-cache');
    res.setHeader('X-Accel-Buffering', 'no');
    if (!process.env.VERCEL) {
      res.setHeader('Connection', 'keep-alive');
    }
    res.flushHeaders?.();

    const sendSnapshot = () => {
      try {
        const payload = getLiveTally(db, { electionType });
        res.write(`event: tally\ndata: ${JSON.stringify(payload)}\n\n`);
      } catch (_) {}
    };

    if (process.env.VERCEL) {
      res.write('retry: 4000\n\n');
      sendSnapshot();
      return res.end();
    }

    sendSnapshot();
    const onUpdate = () => sendSnapshot();
    tallyEvents.on('updated', onUpdate);
    const heartbeat = setInterval(() => {
      try {
        res.write(': ping\n\n');
      } catch (_) {}
    }, 20000);

    req.on('close', () => {
      clearInterval(heartbeat);
      tallyEvents.off('updated', onUpdate);
      res.end();
    });
  });

  // Authentication
  router.post('/auth/login', (req, res) => {
    const email = String(req.body?.email || '').trim().toLowerCase();
    const password = String(req.body?.password || '');
    const deviceName = String(req.body?.device_name || 'web');
    const ip = req.ip;
    const ua = req.get('user-agent') || '';
    const now = new Date().toISOString();

    if (!email || !password) {
      return res.status(422).json({ message: 'Email and password are required.' });
    }

    const user = db.prepare('SELECT * FROM users WHERE LOWER(email) = ?').get(email);
    const logAttempt = (uid, ok, reason = null) => {
      db.prepare(
        'INSERT INTO login_histories (user_id, email, ip_address, user_agent, succeeded, failure_reason, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)'
      ).run(uid, email, ip, ua, ok ? 1 : 0, reason, now);
    };

    if (!user) {
      logAttempt(null, false, 'unknown_email');
      return res.status(401).json({ message: 'Invalid credentials.' });
    }
    if (!isAccountActive(user)) {
      logAttempt(user.id, false, 'account_inactive');
      return res.status(403).json({ message: 'Account is pending approval, suspended, or expired.' });
    }
    if (isAccountLocked(user)) {
      logAttempt(user.id, false, 'account_locked');
      return res.status(423).json({ message: 'Account temporarily locked due to failed login attempts.' });
    }
    if (!verifyPassword(password, user.password_hash)) {
      const attempts = (user.failed_login_attempts || 0) + 1;
      const lockedUntil = attempts >= 5 ? new Date(Date.now() + 15 * 60 * 1000).toISOString() : null;
      db.prepare('UPDATE users SET failed_login_attempts = ?, locked_until = ? WHERE id = ?').run(attempts, lockedUntil, user.id);
      logAttempt(user.id, false, 'invalid_password');
      return res.status(attempts >= 5 ? 423 : 401).json({
        message: attempts >= 5 ? 'Account locked for 15 minutes after 5 failed attempts.' : 'Invalid credentials.',
      });
    }

    db.prepare('UPDATE users SET failed_login_attempts = 0, locked_until = NULL, last_login_at = ?, last_login_ip = ? WHERE id = ?')
      .run(now, ip, user.id);
    logAttempt(user.id, true, null);

    const token = issueToken(db, user.id, deviceName);
    appendAuditLog(db, { userId: user.id, action: 'auth.login', auditableType: 'User', auditableId: user.id, ipAddress: ip });

    res.cookie('emora_session', token, {
      httpOnly: true,
      sameSite: 'lax',
      path: '/',
      maxAge: 12 * 60 * 60 * 1000,
    });

    return respond(res, {
      token,
      user: {
        id: user.id,
        public_id: user.public_id,
        name: user.name,
        email: user.email,
        role: user.role,
        assigned_state_id: user.assigned_state_id,
        assigned_lga_id: user.assigned_lga_id,
        assigned_ward_id: user.assigned_ward_id,
        can_access_admin: hasPermission(user, 'admin.panel'),
      },
    });
  });

  router.post('/auth/logout', requireAuth, (req, res) => {
    revokeToken(db, req.rawToken || extractToken(req));
    res.clearCookie('emora_session', { path: '/' });
    appendAuditLog(db, { userId: req.user.id, action: 'auth.logout', auditableType: 'User', auditableId: req.user.id, ipAddress: req.ip });
    return respond(res, { logged_out: true });
  });

  router.get('/auth/me', requireAuth, (req, res) => {
    const profile = db.prepare(`
      SELECT op.observer_code, l.name as lga_name, w.name as ward_name, p.name as pu_name, p.code as pu_code
      FROM observer_profiles op
      LEFT JOIN local_government_areas l ON l.id = op.lga_id
      LEFT JOIN wards w ON w.id = op.ward_id
      LEFT JOIN polling_units p ON p.id = op.polling_unit_id
      WHERE op.user_id = ?
    `).get(req.user.id);

    return respond(res, {
      id: req.user.id,
      public_id: req.user.public_id,
      name: req.user.name,
      email: req.user.email,
      role: req.user.role,
      assigned_state_id: req.user.assigned_state_id,
      assigned_lga_id: req.user.assigned_lga_id,
      assigned_ward_id: req.user.assigned_ward_id,
      can_access_admin: hasPermission(req.user, 'admin.panel'),
      can_moderate_forum: ['super_admin', 'state_director', 'control_room_manager', 'legal_compliance_officer'].includes(req.user.role),
      observer_profile: profile || null,
    });
  });

  // Geography & GIS
  router.get('/geography/states', requireAuth, (_req, res) => {
    return respond(res, db.prepare('SELECT * FROM states ORDER BY name ASC').all());
  });

  router.get('/geography/lgas', requireAuth, (req, res) => {
    const stateId = req.query.state_id ? Number(req.query.state_id) : null;
    const rows = stateId
      ? db.prepare('SELECT * FROM local_government_areas WHERE state_id = ? ORDER BY name ASC').all(stateId)
      : db.prepare('SELECT * FROM local_government_areas ORDER BY name ASC').all();
    return respond(res, rows);
  });

  router.get('/geography/wards', requireAuth, (req, res) => {
    const lgaId = req.query.lga_id ? Number(req.query.lga_id) : null;
    const rows = lgaId
      ? db.prepare('SELECT * FROM wards WHERE lga_id = ? ORDER BY name ASC').all(lgaId)
      : db.prepare('SELECT * FROM wards ORDER BY lga_id ASC, name ASC').all();
    return respond(res, rows);
  });

  router.get('/geography/polling-units', requireAuth, (req, res) => {
    const wardId = req.query.ward_id ? Number(req.query.ward_id) : null;
    const lgaId = req.query.lga_id ? Number(req.query.lga_id) : null;
    let rows;
    if (wardId) {
      rows = db.prepare('SELECT * FROM polling_units WHERE ward_id = ? ORDER BY name ASC').all(wardId);
    } else if (lgaId) {
      rows = db.prepare('SELECT p.* FROM polling_units p JOIN wards w ON w.id = p.ward_id WHERE w.lga_id = ? ORDER BY p.name ASC LIMIT 400').all(lgaId);
    } else {
      rows = db.prepare('SELECT * FROM polling_units ORDER BY id ASC LIMIT 200').all();
    }
    return respond(res, rows);
  });

  router.post('/geography/import-csv', requireAuth, requirePermission('geography.import'), (req, res) => {
    const result = importGeographyCsv(db, req.user, req.body?.csv, req.body?.dry_run !== false);
    return respond(res, result);
  });

  router.get('/gis/config', requireAuth, requirePermission('gis.view'), (_req, res) => {
    const hasGoogleKey = Boolean(config.googleMapsApiKey);
    return respond(res, {
      provider: hasGoogleKey ? 'google_maps' : 'google_style_leaflet',
      google_maps_api_key: hasGoogleKey ? config.googleMapsApiKey : null,
      map_types: ['roadmap', 'satellite', 'hybrid', 'terrain'],
    });
  });

  router.get('/gis/geojson', requireAuth, requirePermission('gis.view'), (req, res, next) => {
    try {
      const geojson = getIncidentsGeoJson(db, req.user, req.query);
      return respond(res, geojson);
    } catch (e) {
      return next(e);
    }
  });

  router.get('/gis/geography', requireAuth, requirePermission('gis.view'), (req, res) => {
    const data = getGeographyMapData(db, req.user, req.query);
    return respond(res, data);
  });

  // Observers
  router.get('/observers/my-assignment', requireAuth, (req, res) => {
    const row = db.prepare(`
      SELECT op.*, s.name as state_name, l.name as lga_name, w.name as ward_name,
             p.id as pu_id, p.name as pu_name, p.code as pu_code,
             cu.name as coordinator_name, cu.phone as coordinator_phone
      FROM observer_profiles op
      JOIN states s ON s.id = op.state_id
      JOIN local_government_areas l ON l.id = op.lga_id
      LEFT JOIN wards w ON w.id = op.ward_id
      LEFT JOIN polling_units p ON p.id = op.polling_unit_id
      LEFT JOIN users cu ON cu.id = op.coordinator_user_id
      WHERE op.user_id = ?
    `).get(req.user.id);

    if (!row) return respond(res, null);
    return respond(res, {
      observer_code: row.observer_code,
      training_status: row.training_status,
      operational_status: row.operational_status,
      state: { name: row.state_name },
      lga: { name: row.lga_name },
      ward: { name: row.ward_name || 'Assigned Ward' },
      polling_unit: {
        id: row.pu_id || row.polling_unit_id || null,
        name: row.pu_name ? `${row.pu_name} (${row.pu_code})` : 'Assigned Polling Unit',
      },
      coordinator: row.coordinator_name
        ? { name: row.coordinator_name, phone: row.coordinator_phone }
        : null,
    });
  });

  router.get('/observers', requireAuth, requirePermission('observers.view'), (req, res) => {
    const scope = geoWhereClause(req.user, 'op', 'user_id');
    const rows = db.prepare(`
      SELECT op.*, u.name, u.email, u.phone, l.name as lga_name, w.name as ward_name, p.name as pu_name
      FROM observer_profiles op
      JOIN users u ON u.id = op.user_id
      JOIN local_government_areas l ON l.id = op.lga_id
      LEFT JOIN wards w ON w.id = op.ward_id
      LEFT JOIN polling_units p ON p.id = op.polling_unit_id
      WHERE ${scope.sql}
      ORDER BY op.id DESC
    `).all(...scope.params);
    return respond(res, rows);
  });

  // Observations
  router.get('/observations', requireAuth, requirePermission('observations.view'), (req, res) => {
    const scope = geoWhereClause(req.user, 'o', 'user_id');
    const rows = db.prepare(`
      SELECT o.*, u.name as observer_name, l.name as lga_name, w.name as ward_name
      FROM observations o
      JOIN users u ON u.id = o.user_id
      JOIN local_government_areas l ON l.id = o.lga_id
      LEFT JOIN wards w ON w.id = o.ward_id
      WHERE ${scope.sql}
      ORDER BY o.id DESC LIMIT 100
    `).all(...scope.params);
    return respond(res, rows);
  });

  router.post('/observations', requireAuth, requirePermission('observations.create'), (req, res) => {
    if (!req.body?.description) {
      return res.status(422).json({ message: 'Observation description is required.' });
    }
    const result = createObservation(db, req.user, req.body);
    return respond(res, result.observation, result.deduplicated ? 200 : 201, { deduplicated: result.deduplicated });
  });

  // Incidents & Categories
  router.get('/incident-categories', requireAuth, (_req, res) => {
    return respond(res, db.prepare('SELECT * FROM incident_categories WHERE is_active = 1 ORDER BY id ASC').all());
  });

  router.get('/incidents', requireAuth, requirePermission('incidents.view'), (req, res) => {
    const scope = geoWhereClause(req.user, 'i', 'reporter_user_id');
    const rows = db.prepare(`
      SELECT i.*, c.name as category_name, l.name as lga_name, w.name as ward_name, u.name as reporter_name, ea.emergency_type, ea.status as emergency_status
      FROM incidents i
      JOIN incident_categories c ON c.id = i.incident_category_id
      JOIN local_government_areas l ON l.id = i.lga_id
      LEFT JOIN wards w ON w.id = i.ward_id
      JOIN users u ON u.id = i.reporter_user_id
      LEFT JOIN emergency_alerts ea ON ea.incident_id = i.id
      WHERE ${scope.sql}
      ORDER BY i.id DESC LIMIT 100
    `).all(...scope.params);
    return respond(res, rows);
  });

  router.post('/incidents', requireAuth, requirePermission('incidents.create'), (req, res) => {
    if (!req.body?.title || !req.body?.description) {
      return res.status(422).json({ message: 'Incident title and description are required.' });
    }
    const result = createIncident(db, req.user, req.body);
    return respond(res, result.incident, result.deduplicated ? 200 : 201, { deduplicated: result.deduplicated });
  });

  router.get('/incidents/:publicId', requireAuth, requirePermission('incidents.view'), (req, res) => {
    const incident = db.prepare(`
      SELECT i.*, c.name as category_name, l.name as lga_name, w.name as ward_name, u.name as reporter_name
      FROM incidents i
      JOIN incident_categories c ON c.id = i.incident_category_id
      JOIN local_government_areas l ON l.id = i.lga_id
      LEFT JOIN wards w ON w.id = i.ward_id
      JOIN users u ON u.id = i.reporter_user_id
      WHERE i.public_id = ?
    `).get(req.params.publicId);

    if (!incident) return res.status(404).json({ message: 'Incident not found.' });
    if (!canAccessRecord(req.user, incident, 'reporter_user_id')) {
      return res.status(403).json({ message: 'Out of geographic scope.' });
    }

    const histories = db.prepare('SELECT h.*, u.name as actor_name FROM incident_status_histories h JOIN users u ON u.id = h.changed_by_user_id WHERE h.incident_id = ? ORDER BY h.id ASC').all(incident.id);
    const comments = db.prepare('SELECT c.*, u.name as author_name FROM incident_comments c JOIN users u ON u.id = c.user_id WHERE c.incident_id = ? ORDER BY c.id ASC').all(incident.id);
    return respond(res, { ...incident, status_histories: histories, comments });
  });

  router.post('/incidents/:publicId/transition', requireAuth, (req, res, next) => {
    try {
      if (req.user.role === 'auditor' || !(hasPermission(req.user, 'incidents.update') || hasPermission(req.user, 'incidents.review'))) {
        return res.status(403).json({ message: 'Not authorised to transition incidents.' });
      }
      const incident = db.prepare('SELECT * FROM incidents WHERE public_id = ?').get(req.params.publicId);
      if (!incident) return res.status(404).json({ message: 'Incident not found.' });
      const updated = transitionIncident(db, incident, req.user, req.body || {});
      return respond(res, updated);
    } catch (e) {
      return next(e);
    }
  });

  router.post('/incidents/:publicId/ai-advisory', requireAuth, requirePermission('ai.advisory.trigger'), async (req, res) => {
    const incident = db.prepare('SELECT * FROM incidents WHERE public_id = ?').get(req.params.publicId);
    if (!incident) return res.status(404).json({ message: 'Incident not found.' });
    const advisory = await requestAiAdvisory(db, incident, req.user);
    return respond(res, advisory);
  });

  // Emergency SOS Alerts
  router.get('/emergency-alerts/types', requireAuth, (_req, res) => respond(res, EMERGENCY_TYPES));

  router.get('/emergency-alerts', requireAuth, requirePermission('incidents.view'), (req, res) => {
    const items = listAlertsFor(db, req.user, {
      status: req.query.status ? String(req.query.status) : null,
      mine_only: req.query.mine === '1',
    });
    return respond(res, items, 200, { total: items.length });
  });

  router.get('/emergency-alerts/active', requireAuth, requirePermission('incidents.view'), (req, res) => {
    const items = listAlertsFor(db, req.user, { status: 'active' });
    return respond(res, items, 200, { count: items.length });
  });

  router.post('/emergency-alerts', requireAuth, requirePermission('incidents.create'), (req, res, next) => {
    try {
      const result = triggerEmergencySos(db, req.user, req.body || {});
      return respond(
        res,
        { alert: result.alert, incident: result.incident },
        result.deduplicated ? 200 : 201,
        { deduplicated: result.deduplicated }
      );
    } catch (e) {
      return next(e);
    }
  });

  router.post('/emergency-alerts/:publicId/acknowledge', requireAuth, (req, res, next) => {
    try {
      const updated = acknowledgeAlert(db, req.params.publicId, req.user, req.body?.notes || null);
      return respond(res, updated);
    } catch (e) {
      return next(e);
    }
  });

  // Polling Agents Shared Group Chat Forum
  router.get('/forum/messages', requireAuth, (req, res) => {
    return respond(res, listMessages(db, req.user, req.query));
  });

  router.post('/forum/messages', requireAuth, (req, res, next) => {
    try {
      const msg = postMessage(db, req.user, req.body || {});
      return respond(res, msg, 201);
    } catch (e) {
      return next(e);
    }
  });

  router.post('/forum/messages/:publicId/pin', requireAuth, (req, res, next) => {
    try {
      return respond(res, togglePin(db, req.params.publicId, req.user));
    } catch (e) {
      return next(e);
    }
  });

  router.post('/forum/messages/:publicId/moderate', requireAuth, (req, res, next) => {
    try {
      const reason = String(req.body?.reason || '').trim();
      if (reason.length < 3) {
        return res.status(422).json({ message: 'Moderation reason is required (min 3 characters).' });
      }
      return respond(res, moderateHide(db, req.params.publicId, req.user, reason));
    } catch (e) {
      return next(e);
    }
  });

  // Evidence Vault
  router.get('/evidence', requireAuth, requirePermission('evidence.view'), (req, res) => {
    const scope = geoWhereClause(req.user, 'e', 'uploader_user_id');
    const rows = db.prepare(`
      SELECT e.*, u.name as uploader_name, l.name as lga_name
      FROM evidence_files e
      JOIN users u ON u.id = e.uploader_user_id
      JOIN local_government_areas l ON l.id = e.lga_id
      WHERE ${scope.sql}
      ORDER BY e.id DESC LIMIT 50
    `).all(...scope.params);
    return respond(res, rows);
  });

  router.post('/evidence', requireAuth, requirePermission('evidence.upload'), upload.single('file'), (req, res, next) => {
    try {
      const row = uploadEvidence(db, req.user, req.file, req.body || {}, req.ip);
      return respond(res, row, 201);
    } catch (e) {
      return next(e);
    }
  });

  router.get('/evidence/:publicId/download', requireAuth, requirePermission('evidence.download_original'), (req, res, next) => {
    try {
      const { row, filePath } = recordEvidenceDownload(db, req.params.publicId, req.user, req.ip);
      res.setHeader('Content-Type', row.mime_type);
      res.setHeader('Content-Disposition', `attachment; filename="${row.original_filename.replace(/"/g, '')}"`);
      return res.sendFile(filePath);
    } catch (e) {
      return next(e);
    }
  });

  router.get('/evidence/:publicId/custody', requireAuth, requirePermission('evidence.view'), (req, res) => {
    const ev = db.prepare('SELECT * FROM evidence_files WHERE public_id = ?').get(req.params.publicId);
    if (!ev) return res.status(404).json({ message: 'Evidence not found.' });
    if (!canAccessRecord(req.user, ev, 'uploader_user_id')) {
      return res.status(403).json({ message: 'Access denied.' });
    }
    const logs = db.prepare('SELECT l.*, u.name as actor_name FROM evidence_custody_logs l JOIN users u ON u.id = l.actor_user_id WHERE l.evidence_file_id = ? ORDER BY l.id ASC').all(ev.id);
    return respond(res, logs);
  });

  // Result Document Review
  router.get('/result-documents', requireAuth, requirePermission('results.view'), (req, res) => {
    const scope = geoWhereClause(req.user, 'r', 'submitted_by_user_id');
    const rows = db.prepare(`
      SELECT r.*, u.name as submitter_name, l.name as lga_name, w.name as ward_name, p.name as pu_name, p.code as pu_code
      FROM result_document_submissions r
      JOIN users u ON u.id = r.submitted_by_user_id
      JOIN local_government_areas l ON l.id = r.lga_id
      JOIN wards w ON w.id = r.ward_id
      JOIN polling_units p ON p.id = r.polling_unit_id
      WHERE ${scope.sql}
      ORDER BY r.id DESC LIMIT 50
    `).all(...scope.params);
    return respond(res, rows);
  });

  router.post('/result-documents', requireAuth, requirePermission('results.submit'), (req, res, next) => {
    try {
      const row = submitResultDocument(db, req.user, req.body || {});
      broadcastTallyUpdate();
      return respond(res, row, 201);
    } catch (e) {
      return next(e);
    }
  });

  // Batch Sync for Flutter Offline Queue
  router.post('/sync/batch', requireAuth, (req, res) => {
    const entityType = String(req.body?.entity_type || '');
    const items = Array.isArray(req.body?.items) ? req.body.items : [];
    let accepted = 0;
    let deduplicated = 0;
    let rejected = 0;
    const results = [];

    if (entityType === 'observations') {
      if (!hasPermission(req.user, 'observations.create')) return res.status(403).json({ message: 'Forbidden' });
      for (const item of items) {
        try {
          const r = createObservation(db, req.user, item);
          if (r.deduplicated) deduplicated += 1;
          else accepted += 1;
          results.push({
            client_uuid: r.observation.client_uuid,
            public_id: r.observation.public_id,
            deduplicated: r.deduplicated,
            status: 'synced',
          });
        } catch (_) {
          rejected += 1;
        }
      }
    } else if (entityType === 'incidents') {
      if (!hasPermission(req.user, 'incidents.create')) return res.status(403).json({ message: 'Forbidden' });
      for (const item of items) {
        try {
          const r = createIncident(db, req.user, item);
          if (r.deduplicated) deduplicated += 1;
          else accepted += 1;
          results.push({
            client_uuid: r.incident.client_uuid,
            public_id: r.incident.public_id,
            reference_code: r.incident.reference_code,
            deduplicated: r.deduplicated,
            status: 'synced',
          });
        } catch (_) {
          rejected += 1;
        }
      }
    } else {
      return res.status(422).json({ message: 'entity_type must be observations or incidents.' });
    }

    return respond(res, {
      batch_uuid: crypto.randomUUID(),
      items_received: items.length,
      items_accepted: accepted,
      items_deduplicated: deduplicated,
      items_rejected: rejected,
      results,
    });
  });

  // Executive Dashboard Summary & Exports
  router.get('/dashboard/summary', requireAuth, requirePermission('dashboard.view'), (req, res) => {
    const obsScope = geoWhereClause(req.user, 'o', 'user_id');
    const incScope = geoWhereClause(req.user, 'i', 'reporter_user_id');
    const obsScope2 = geoWhereClause(req.user, '', 'user_id');
    const incScope2 = geoWhereClause(req.user, '', 'reporter_user_id');

    const totalObservers = db.prepare('SELECT COUNT(*) as c FROM observer_profiles').get().c;
    const activeObservers = db.prepare("SELECT COUNT(*) as c FROM observer_profiles WHERE operational_status = 'active'").get().c;
    const lgasCount = db.prepare('SELECT COUNT(*) as c FROM local_government_areas').get().c;
    const wardsCount = db.prepare('SELECT COUNT(*) as c FROM wards').get().c;
    const puCount = db.prepare('SELECT COUNT(*) as c FROM polling_units').get().c;

    const obsReceived = db.prepare(`SELECT COUNT(*) as c FROM observations WHERE ${obsScope2.sql}`).get(...obsScope2.params).c;
    const obsVerified = db.prepare(`SELECT COUNT(*) as c FROM observations WHERE ${obsScope2.sql} AND verification_status = 'verified'`).get(...obsScope2.params).c;
    const incOpen = db.prepare(`SELECT COUNT(*) as c FROM incidents WHERE ${incScope2.sql} AND lifecycle_status NOT IN ('resolved', 'closed')`).get(...incScope2.params).c;
    const incCritical = db.prepare(`SELECT COUNT(*) as c FROM incidents WHERE ${incScope2.sql} AND severity = 'critical'`).get(...incScope2.params).c;
    const incResolved = db.prepare(`SELECT COUNT(*) as c FROM incidents WHERE ${incScope2.sql} AND lifecycle_status IN ('resolved', 'closed')`).get(...incScope2.params).c;
    const activeSos = db.prepare(`SELECT COUNT(*) as c FROM emergency_alerts WHERE ${geoWhereClause(req.user, '', 'reporter_user_id').sql} AND status = 'active'`).get(...geoWhereClause(req.user, '', 'reporter_user_id').params).c;
    const evidenceCount = db.prepare(`SELECT COUNT(*) as c FROM evidence_files WHERE ${geoWhereClause(req.user, '', 'uploader_user_id').sql}`).get(...geoWhereClause(req.user, '', 'uploader_user_id').params).c;

    const byLga = db.prepare(`
      SELECT l.name, COUNT(i.id) as count
      FROM local_government_areas l
      LEFT JOIN incidents i ON i.lga_id = l.id AND (${incScope.sql})
      GROUP BY l.id, l.name
      ORDER BY count DESC, l.name ASC
      LIMIT 10
    `).all(...incScope.params);

    const recentActivity = db.prepare(`
      SELECT o.public_id, o.category as label, o.urgency as severity, o.created_at, u.name as actor, l.name as lga_name
      FROM observations o
      JOIN users u ON u.id = o.user_id
      JOIN local_government_areas l ON l.id = o.lga_id
      WHERE ${obsScope.sql}
      ORDER BY o.id DESC LIMIT 8
    `).all(...obsScope.params);

    return respond(res, {
      is_internal_non_official: true,
      disclaimer: config.disclaimer,
      observers: { total: totalObservers, active: activeObservers, inactive: totalObservers - activeObservers },
      geography: { participating_lgas: lgasCount, participating_wards: wardsCount, polling_units: puCount },
      observations: { received: obsReceived, verified: obsVerified, awaiting_review: obsReceived - obsVerified },
      incidents: { open: incOpen, critical: incCritical, resolved: incResolved, active_sos: activeSos },
      evidence_submitted: evidenceCount,
      incidents_by_lga: byLga,
      recent_activity: recentActivity,
    });
  });

  router.get('/reports/export', requireAuth, requirePermission('reports.export'), (req, res) => {
    const scope = geoWhereClause(req.user, 'i', 'reporter_user_id');
    const rows = db.prepare(`
      SELECT i.reference_code, i.title, c.name as category, l.name as lga, w.name as ward, i.severity, i.lifecycle_status, i.verification_status, i.original_reported_at
      FROM incidents i
      JOIN incident_categories c ON c.id = i.incident_category_id
      JOIN local_government_areas l ON l.id = i.lga_id
      LEFT JOIN wards w ON w.id = i.ward_id
      WHERE ${scope.sql}
      ORDER BY i.id DESC LIMIT 500
    `).all(...scope.params);

    appendAuditLog(db, {
      userId: req.user.id,
      action: 'report.exported',
      auditableType: 'Report',
      after: { format: String(req.query.format || 'csv'), rows: rows.length },
      ipAddress: req.ip,
    });

    const headerBanner = 'INTERNAL PARTY OBSERVATION — NON-OFFICIAL DATA (NOT AFFILIATED WITH INEC)';
    if (req.query.format === 'json') {
      return respond(res, { banner: headerBanner, rows });
    }

    const csvLines = [
      `"${headerBanner}"`,
      'Reference,Title,Category,LGA,Ward,Severity,Lifecycle Status,Verification Status,Reported At',
      ...rows.map((r) => [r.reference_code, r.title, r.category, r.lga, r.ward || '', r.severity, r.lifecycle_status, r.verification_status, r.original_reported_at]
        .map((v) => `"${String(v ?? '').replace(/"/g, '""')}"`)
        .join(',')),
    ];

    res.setHeader('Content-Type', 'text/csv; charset=utf-8');
    res.setHeader('Content-Disposition', 'attachment; filename="emora-internal-report.csv"');
    return res.send(csvLines.join('\n'));
  });

  // Notifications & Announcements
  router.get('/notifications', requireAuth, (req, res) => {
    const rows = db.prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 30').all(req.user.id);
    return respond(res, rows);
  });

  router.get('/announcements', requireAuth, (_req, res) => {
    const rows = db.prepare('SELECT * FROM operational_announcements ORDER BY published_at DESC LIMIT 20').all();
    return respond(res, rows);
  });

  // Audit Logs
  router.get('/audit-logs', requireAuth, requirePermission('audit.view'), (_req, res) => {
    const rows = db.prepare(`
      SELECT a.*, u.name as actor_name, u.role as actor_role
      FROM audit_logs a
      LEFT JOIN users u ON u.id = a.user_id
      ORDER BY a.id DESC LIMIT 100
    `).all();
    return respond(res, rows);
  });

  router.post('/audit-logs/verify-chain', requireAuth, requirePermission('audit.view'), (_req, res) => {
    return respond(res, verifyAuditChain(db));
  });

  return router;
}

module.exports = { createApiRouter };
