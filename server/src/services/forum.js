const crypto = require('node:crypto');
const { appendAuditLog, isAccountActive } = require('./security');

const FORUM_TOPICS = {
  general: 'General Q&A',
  logistics: 'Logistics & Materials',
  accreditation: 'Accreditation / BVAS',
  safety: 'Safety & Escalation',
  guidance: 'Control Room Guidance',
};

function canPost(user) {
  return Boolean(isAccountActive(user) && user.role !== 'auditor' && user.role !== 'management_viewer');
}

function canModerate(user) {
  return Boolean(
    isAccountActive(user)
    && ['super_admin', 'state_director', 'control_room_manager', 'legal_compliance_officer'].includes(user.role)
  );
}

function getDefaultChannel(db) {
  let channel = db.prepare("SELECT * FROM chat_channels WHERE slug = 'jigawa-polling-agents-forum'").get();
  if (!channel) {
    const state = db.prepare("SELECT id FROM states WHERE code = 'JG'").get();
    db.prepare(`
      INSERT INTO chat_channels (public_id, slug, name, description, state_id, is_active, created_at)
      VALUES (?, 'jigawa-polling-agents-forum', 'Jigawa State Polling Agents General Forum', 'Unified group chat forum for all authorised Jigawa polling agents across 27 LGAs.', ?, 1, ?)
    `).run(crypto.randomUUID(), state?.id ?? null, new Date().toISOString());
    channel = db.prepare("SELECT * FROM chat_channels WHERE slug = 'jigawa-polling-agents-forum'").get();
  }
  return channel;
}

function formatDateLabel(iso) {
  const dt = new Date(iso);
  const now = new Date();
  const sameDay = (a, b) => a.getUTCFullYear() === b.getUTCFullYear() && a.getUTCMonth() === b.getUTCMonth() && a.getUTCDate() === b.getUTCDate();
  if (sameDay(dt, now)) return 'Today';
  const yesterday = new Date(now.getTime() - 86400000);
  if (sameDay(dt, yesterday)) return 'Yesterday';
  return dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
}

function formatTimeLabel(iso) {
  const dt = new Date(iso);
  return `${String(dt.getHours()).padStart(2, '0')}:${String(dt.getMinutes()).padStart(2, '0')}`;
}

function formatMessage(row, viewer) {
  const hidden = Boolean(row.is_moderated_hidden);
  return {
    id: row.id,
    public_id: row.public_id,
    topic: row.topic,
    topic_label: FORUM_TOPICS[row.topic] || row.topic,
    body: hidden ? '[Message hidden by Control Room moderator]' : row.body,
    is_pinned: Boolean(row.is_pinned),
    is_moderated_hidden: hidden,
    is_mine: Number(row.user_id) === Number(viewer.id),
    author_id: Number(row.user_id),
    author_name: row.author_name || 'E-Mora Member',
    author_role: String(row.author_role || 'member').replace(/_/g, ' '),
    author_observer_code: row.observer_code || null,
    author_lga: row.author_lga || 'State Control Room',
    reply_to: row.reply_to_message_id
      ? {
          id: row.reply_to_message_id,
          public_id: row.reply_public_id,
          author_name: row.reply_author_name || 'Agent',
          excerpt: row.reply_hidden ? '[Hidden message]' : String(row.reply_body || '').slice(0, 90),
        }
      : null,
    created_at: row.created_at,
    time_label: formatTimeLabel(row.created_at),
    date_label: formatDateLabel(row.created_at),
  };
}

function listMessages(db, viewer, filters = {}) {
  const channel = getDefaultChannel(db);
  const limit = Math.max(1, Math.min(100, Number(filters.limit || 60)));
  const afterId = Number(filters.after_id || 0);
  const topic = filters.topic && Object.hasOwn(FORUM_TOPICS, filters.topic) ? filters.topic : null;

  const baseSelect = `
    SELECT m.*, u.name as author_name, u.role as author_role, op.observer_code, l.name as author_lga,
           rm.public_id as reply_public_id, rm.body as reply_body, rm.is_moderated_hidden as reply_hidden,
           ru.name as reply_author_name
    FROM chat_messages m
    JOIN users u ON u.id = m.user_id
    LEFT JOIN observer_profiles op ON op.user_id = u.id
    LEFT JOIN local_government_areas l ON l.id = u.assigned_lga_id
    LEFT JOIN chat_messages rm ON rm.id = m.reply_to_message_id
    LEFT JOIN users ru ON ru.id = rm.user_id
    WHERE m.chat_channel_id = ?
  `;
  const params = [channel.id];
  let sql = baseSelect;
  if (topic) {
    sql += ' AND m.topic = ?';
    params.push(topic);
  }

  let rows;
  if (afterId > 0) {
    sql += ' AND m.id > ? ORDER BY m.id ASC LIMIT ?';
    params.push(afterId, limit);
    rows = db.prepare(sql).all(...params);
  } else {
    sql += ' ORDER BY m.id DESC LIMIT ?';
    params.push(limit);
    rows = db.prepare(sql).all(...params).reverse();
  }

  const pinnedRows = db
    .prepare(`${baseSelect} AND m.is_pinned = 1 AND m.is_moderated_hidden = 0 ORDER BY m.id DESC LIMIT 5`)
    .all(channel.id);

  const participantsCount = db.prepare("SELECT COUNT(*) as c FROM users WHERE account_status = 'active'").get().c;

  return {
    channel: {
      public_id: channel.public_id,
      slug: channel.slug,
      name: channel.name,
      description: channel.description,
    },
    topics: FORUM_TOPICS,
    can_post: canPost(viewer),
    can_moderate: canModerate(viewer),
    participants_count: participantsCount,
    pinned: pinnedRows.map((r) => formatMessage(r, viewer)),
    messages: rows.map((r) => formatMessage(r, viewer)),
  };
}

function postMessage(db, actor, data) {
  if (!canPost(actor)) {
    const err = new Error('Your role has read-only access and cannot post in the Polling Agents Forum.');
    err.statusCode = 403;
    throw err;
  }

  const body = String(data.body || '').trim();
  if (!body || body.length > 2000) {
    const err = new Error('Message body is required (1 to 2000 characters).');
    err.statusCode = 422;
    throw err;
  }

  const channel = getDefaultChannel(db);
  const topic = data.topic && Object.hasOwn(FORUM_TOPICS, data.topic) ? data.topic : 'general';
  const replyToId = data.reply_to_message_id ? Number(data.reply_to_message_id) : null;

  if (replyToId) {
    const target = db.prepare('SELECT id FROM chat_messages WHERE id = ? AND chat_channel_id = ?').get(replyToId, channel.id);
    if (!target) {
      const err = new Error('Referenced reply message does not belong to this forum channel.');
      err.statusCode = 422;
      throw err;
    }
  }

  const publicId = crypto.randomUUID();
  const now = new Date().toISOString();
  db.prepare(`
    INSERT INTO chat_messages (public_id, chat_channel_id, user_id, reply_to_message_id, topic, body, is_pinned, is_moderated_hidden, is_internal_non_official, created_at)
    VALUES (?, ?, ?, ?, ?, ?, 0, 0, 1, ?)
  `).run(publicId, channel.id, actor.id, replyToId, topic, body, now);

  const row = db.prepare(`
    SELECT m.*, u.name as author_name, u.role as author_role, op.observer_code, l.name as author_lga,
           rm.public_id as reply_public_id, rm.body as reply_body, rm.is_moderated_hidden as reply_hidden,
           ru.name as reply_author_name
    FROM chat_messages m
    JOIN users u ON u.id = m.user_id
    LEFT JOIN observer_profiles op ON op.user_id = u.id
    LEFT JOIN local_government_areas l ON l.id = u.assigned_lga_id
    LEFT JOIN chat_messages rm ON rm.id = m.reply_to_message_id
    LEFT JOIN users ru ON ru.id = rm.user_id
    WHERE m.public_id = ?
  `).get(publicId);

  return formatMessage(row, actor);
}

function togglePin(db, publicId, actor) {
  if (!canModerate(actor)) {
    const err = new Error('Only authorised Control Room moderators may pin or unpin messages.');
    err.statusCode = 403;
    throw err;
  }
  const msg = db.prepare('SELECT * FROM chat_messages WHERE public_id = ?').get(publicId);
  if (!msg) {
    const err = new Error('Message not found.');
    err.statusCode = 404;
    throw err;
  }
  const nextPin = msg.is_pinned ? 0 : 1;
  db.prepare('UPDATE chat_messages SET is_pinned = ? WHERE id = ?').run(nextPin, msg.id);
  appendAuditLog(db, {
    userId: actor.id,
    action: 'chat.message_pinned',
    auditableType: 'ChatMessage',
    auditableId: msg.id,
    before: { is_pinned: Boolean(msg.is_pinned) },
    after: { is_pinned: Boolean(nextPin) },
  });

  const row = db.prepare(`
    SELECT m.*, u.name as author_name, u.role as author_role, op.observer_code, l.name as author_lga,
           rm.public_id as reply_public_id, rm.body as reply_body, rm.is_moderated_hidden as reply_hidden,
           ru.name as reply_author_name
    FROM chat_messages m
    JOIN users u ON u.id = m.user_id
    LEFT JOIN observer_profiles op ON op.user_id = u.id
    LEFT JOIN local_government_areas l ON l.id = u.assigned_lga_id
    LEFT JOIN chat_messages rm ON rm.id = m.reply_to_message_id
    LEFT JOIN users ru ON ru.id = rm.user_id
    WHERE m.id = ?
  `).get(msg.id);
  return formatMessage(row, actor);
}

function moderateHide(db, publicId, actor, reason) {
  if (!canModerate(actor)) {
    const err = new Error('Only authorised Control Room moderators may moderate messages.');
    err.statusCode = 403;
    throw err;
  }
  const msg = db.prepare('SELECT * FROM chat_messages WHERE public_id = ?').get(publicId);
  if (!msg) {
    const err = new Error('Message not found.');
    err.statusCode = 404;
    throw err;
  }
  db.prepare(
    'UPDATE chat_messages SET is_moderated_hidden = 1, is_pinned = 0, moderated_by_user_id = ?, moderation_reason = ? WHERE id = ?'
  ).run(actor.id, String(reason || 'Moderated by Control Room'), msg.id);

  appendAuditLog(db, {
    userId: actor.id,
    action: 'chat.message_moderated',
    auditableType: 'ChatMessage',
    auditableId: msg.id,
    before: { is_moderated_hidden: false },
    after: { is_moderated_hidden: true, reason },
  });

  const row = db.prepare(`
    SELECT m.*, u.name as author_name, u.role as author_role, op.observer_code, l.name as author_lga,
           rm.public_id as reply_public_id, rm.body as reply_body, rm.is_moderated_hidden as reply_hidden,
           ru.name as reply_author_name
    FROM chat_messages m
    JOIN users u ON u.id = m.user_id
    LEFT JOIN observer_profiles op ON op.user_id = u.id
    LEFT JOIN local_government_areas l ON l.id = u.assigned_lga_id
    LEFT JOIN chat_messages rm ON rm.id = m.reply_to_message_id
    LEFT JOIN users ru ON ru.id = rm.user_id
    WHERE m.id = ?
  `).get(msg.id);
  return formatMessage(row, actor);
}

module.exports = {
  FORUM_TOPICS,
  canPost,
  canModerate,
  listMessages,
  postMessage,
  togglePin,
  moderateHide,
};
