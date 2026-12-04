const crypto = require('node:crypto');

function hashPassword(password) {
  const salt = crypto.randomBytes(16).toString('hex');
  const derived = crypto.scryptSync(password, salt, 64).toString('hex');
  return `${salt}:${derived}`;
}

function verifyPassword(password, storedHash) {
  if (!storedHash || !storedHash.includes(':')) return false;
  const [salt, expectedHex] = storedHash.split(':');
  const derived = crypto.scryptSync(password, salt, 64);
  const expected = Buffer.from(expectedHex, 'hex');
  if (derived.length !== expected.length) return false;
  return crypto.timingSafeEqual(derived, expected);
}

function hashToken(rawToken) {
  return crypto.createHash('sha256').update(String(rawToken)).digest('hex');
}

function issueToken(db, userId, deviceName = 'web') {
  const rawToken = crypto.randomBytes(32).toString('hex');
  const tokenHash = hashToken(rawToken);
  const now = new Date();
  const expires = new Date(now.getTime() + 12 * 60 * 60 * 1000);

  db.prepare(
    'INSERT INTO auth_tokens (user_id, token_hash, device_name, expires_at, created_at) VALUES (?, ?, ?, ?, ?)'
  ).run(userId, tokenHash, deviceName, expires.toISOString(), now.toISOString());

  return rawToken;
}

function resolveToken(db, rawToken) {
  if (!rawToken) return null;
  const row = db
    .prepare(
      `SELECT u.*, t.id as token_id, t.expires_at as token_expires_at
       FROM auth_tokens t
       JOIN users u ON u.id = t.user_id
       WHERE t.token_hash = ?`
    )
    .get(hashToken(rawToken));

  if (!row) return null;
  if (new Date(row.token_expires_at) <= new Date()) {
    db.prepare('DELETE FROM auth_tokens WHERE id = ?').run(row.token_id);
    return null;
  }

  db.prepare('UPDATE auth_tokens SET last_used_at = ? WHERE id = ?').run(
    new Date().toISOString(),
    row.token_id
  );
  return row;
}

function revokeToken(db, rawToken) {
  if (!rawToken) return;
  db.prepare('DELETE FROM auth_tokens WHERE token_hash = ?').run(hashToken(rawToken));
}

function isAccountActive(user) {
  if (!user || user.account_status !== 'active') return false;
  if (user.expires_at && new Date(user.expires_at) <= new Date()) return false;
  return true;
}

function isAccountLocked(user) {
  return Boolean(user?.locked_until && new Date(user.locked_until) > new Date());
}

function computeAuditHash(payload) {
  const canonical = JSON.stringify({
    user_id: payload.user_id ?? null,
    action: payload.action,
    auditable_type: payload.auditable_type ?? null,
    auditable_id: payload.auditable_id ?? null,
    before_json: payload.before_json ?? null,
    after_json: payload.after_json ?? null,
    prev_hash: payload.prev_hash,
    created_at: payload.created_at,
  });
  return crypto.createHash('sha256').update(canonical).digest('hex');
}

function appendAuditLog(db, { userId = null, action, auditableType = null, auditableId = null, before = null, after = null, ipAddress = null }) {
  const prevRow = db.prepare('SELECT entry_hash FROM audit_logs ORDER BY id DESC LIMIT 1').get();
  const prevHash = prevRow ? prevRow.entry_hash : '0'.repeat(64);
  const createdAt = new Date().toISOString();
  const beforeJson = before !== null ? JSON.stringify(before) : null;
  const afterJson = after !== null ? JSON.stringify(after) : null;

  const entryHash = computeAuditHash({
    user_id: userId,
    action,
    auditable_type: auditableType,
    auditable_id: auditableId,
    before_json: beforeJson,
    after_json: afterJson,
    prev_hash: prevHash,
    created_at: createdAt,
  });

  db.prepare(
    `INSERT INTO audit_logs (user_id, action, auditable_type, auditable_id, before_json, after_json, ip_address, prev_hash, entry_hash, created_at)
     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)`
  ).run(
    userId,
    action,
    auditableType,
    auditableId,
    beforeJson,
    afterJson,
    ipAddress,
    prevHash,
    entryHash,
    createdAt
  );

  return entryHash;
}

function verifyAuditChain(db) {
  const rows = db.prepare('SELECT * FROM audit_logs ORDER BY id ASC').all();
  let expectedPrev = '0'.repeat(64);

  for (const row of rows) {
    if (row.prev_hash !== expectedPrev) {
      return { valid: false, checked: rows.length, broken_id: row.id, reason: 'prev_hash_mismatch' };
    }
    const recomputed = computeAuditHash({
      user_id: row.user_id,
      action: row.action,
      auditable_type: row.auditable_type,
      auditable_id: row.auditable_id,
      before_json: row.before_json,
      after_json: row.after_json,
      prev_hash: row.prev_hash,
      created_at: row.created_at,
    });
    if (recomputed !== row.entry_hash) {
      return { valid: false, checked: rows.length, broken_id: row.id, reason: 'entry_hash_mismatch' };
    }
    expectedPrev = row.entry_hash;
  }

  return { valid: true, checked: rows.length, broken_id: null, reason: null };
}

module.exports = {
  hashPassword,
  verifyPassword,
  issueToken,
  resolveToken,
  revokeToken,
  isAccountActive,
  isAccountLocked,
  appendAuditLog,
  verifyAuditChain,
};
