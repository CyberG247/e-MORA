const fs = require('node:fs');
const path = require('node:path');
const crypto = require('node:crypto');
const config = require('../config');
const { appendAuditLog } = require('./security');
const { canAccessRecord } = require('./scope');

const EICAR_SIGNATURE = 'X5O!P%@AP[4\\PZX54(P^)7CC)7}$EICAR-STANDARD-ANTIVIRUS-TEST-FILE!$H+H*';

function detectMagicMime(buffer) {
  if (!buffer || buffer.length < 4) return null;
  if (buffer[0] === 0xff && buffer[1] === 0xd8 && buffer[2] === 0xff) return 'image/jpeg';
  if (buffer[0] === 0x89 && buffer[1] === 0x50 && buffer[2] === 0x4e && buffer[3] === 0x47) return 'image/png';
  if (buffer.subarray(0, 4).toString('ascii') === '%PDF') return 'application/pdf';
  if (buffer.length >= 12 && buffer.subarray(4, 8).toString('ascii') === 'ftyp') return 'video/mp4';
  return null;
}

function uploadEvidence(db, actor, file, data = {}, ipAddress = null) {
  if (!file || !file.buffer || file.buffer.length === 0) {
    const err = new Error('Evidence file is required.');
    err.statusCode = 422;
    throw err;
  }

  const rawText = file.buffer.toString('latin1');
  if (rawText.includes(EICAR_SIGNATURE)) {
    const err = new Error('Security scan rejected file due to malware signature (EICAR).');
    err.statusCode = 422;
    throw err;
  }

  const detectedMime = detectMagicMime(file.buffer);
  if (!detectedMime) {
    const err = new Error('Unsupported or spoofed file type. Only valid JPEG, PNG, PDF, or MP4 files are permitted.');
    err.statusCode = 422;
    throw err;
  }

  const clientUuid = String(data.client_uuid || crypto.randomUUID());
  const existing = db.prepare('SELECT * FROM evidence_files WHERE client_uuid = ?').get(clientUuid);
  if (existing) return existing;

  const profile = db.prepare('SELECT * FROM observer_profiles WHERE user_id = ?').get(actor.id);
  const stateId = data.state_id || profile?.state_id || actor.assigned_state_id || db.prepare('SELECT id FROM states LIMIT 1').get().id;
  const lgaId = data.lga_id || profile?.lga_id || actor.assigned_lga_id || db.prepare('SELECT id FROM local_government_areas WHERE state_id = ? LIMIT 1').get(stateId).id;
  const wardId = data.ward_id || profile?.ward_id || actor.assigned_ward_id || null;

  const sha256 = crypto.createHash('sha256').update(file.buffer).digest('hex');
  const publicId = crypto.randomUUID();
  const extMap = {
    'image/jpeg': '.jpg',
    'image/png': '.png',
    'application/pdf': '.pdf',
    'video/mp4': '.mp4',
  };
  const ext = extMap[detectedMime] || '.bin';
  fs.mkdirSync(config.evidenceDir, { recursive: true });
  const storedName = `${publicId}${ext}`;
  fs.writeFileSync(path.join(config.evidenceDir, storedName), file.buffer);

  const now = new Date().toISOString();
  db.prepare(`
    INSERT INTO evidence_files (public_id, client_uuid, uploader_user_id, incident_id, state_id, lga_id, ward_id, original_filename, stored_path, mime_type, size_bytes, sha256_hash, description, captured_at, is_internal_non_official, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
  `).run(
    publicId,
    clientUuid,
    actor.id,
    data.incident_id ? Number(data.incident_id) : null,
    stateId,
    lgaId,
    wardId,
    path.basename(file.originalname || `evidence${ext}`),
    storedName,
    detectedMime,
    file.buffer.length,
    sha256,
    String(data.description || 'Field evidence upload'),
    String(data.captured_at || now),
    now
  );

  const created = db.prepare('SELECT * FROM evidence_files WHERE public_id = ?').get(publicId);
  db.prepare(`
    INSERT INTO evidence_custody_logs (evidence_file_id, actor_user_id, action, sha256_at_event, ip_address, notes, created_at)
    VALUES (?, ?, 'uploaded', ?, ?, 'Initial SHA-256 verified upload', ?)
  `).run(created.id, actor.id, sha256, ipAddress, now);

  appendAuditLog(db, {
    userId: actor.id,
    action: 'evidence.uploaded',
    auditableType: 'EvidenceFile',
    auditableId: created.id,
    after: { public_id: publicId, sha256_hash: sha256, mime_type: detectedMime },
    ipAddress,
  });

  return created;
}

function recordEvidenceDownload(db, publicId, actor, ipAddress = null) {
  const row = db.prepare('SELECT * FROM evidence_files WHERE public_id = ?').get(publicId);
  if (!row) {
    const err = new Error('Evidence file not found.');
    err.statusCode = 404;
    throw err;
  }
  if (!canAccessRecord(actor, row, 'uploader_user_id')) {
    const err = new Error('Access denied to this evidence file.');
    err.statusCode = 403;
    throw err;
  }

  const filePath = path.join(config.evidenceDir, row.stored_path);
  if (!fs.existsSync(filePath)) {
    const err = new Error('Stored evidence object is missing.');
    err.statusCode = 404;
    throw err;
  }

  db.prepare(`
    INSERT INTO evidence_custody_logs (evidence_file_id, actor_user_id, action, sha256_at_event, ip_address, notes, created_at)
    VALUES (?, ?, 'downloaded_original', ?, ?, 'Original immutable file accessed', ?)
  `).run(row.id, actor.id, row.sha256_hash, ipAddress, new Date().toISOString());

  appendAuditLog(db, {
    userId: actor.id,
    action: 'evidence.downloaded',
    auditableType: 'EvidenceFile',
    auditableId: row.id,
    ipAddress,
  });

  return { row, filePath };
}

module.exports = {
  uploadEvidence,
  recordEvidenceDownload,
};
