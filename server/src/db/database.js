const fs = require('node:fs');
const path = require('node:path');
const { DatabaseSync } = require('node:sqlite');

function createDatabase(dbPath) {
  if (dbPath !== ':memory:') {
    fs.mkdirSync(path.dirname(dbPath), { recursive: true });
  }

  const db = new DatabaseSync(dbPath);
  db.exec('PRAGMA foreign_keys = ON;');
  if (dbPath !== ':memory:') {
    db.exec('PRAGMA journal_mode = WAL;');
  }

  db.exec(`
    CREATE TABLE IF NOT EXISTS states (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      code TEXT NOT NULL UNIQUE,
      name TEXT NOT NULL UNIQUE,
      is_active INTEGER NOT NULL DEFAULT 1,
      center_lat REAL,
      center_lng REAL,
      data_source TEXT NOT NULL DEFAULT 'E-Mora Internal Record',
      verification_status TEXT NOT NULL DEFAULT 'source_verified',
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS local_government_areas (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      state_id INTEGER NOT NULL REFERENCES states(id) ON DELETE RESTRICT,
      code TEXT NOT NULL,
      name TEXT NOT NULL,
      center_lat REAL,
      center_lng REAL,
      data_source TEXT NOT NULL DEFAULT 'E-Mora Internal Record',
      verification_status TEXT NOT NULL DEFAULT 'source_verified',
      created_at TEXT NOT NULL,
      UNIQUE (state_id, code)
    );

    CREATE TABLE IF NOT EXISTS wards (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      lga_id INTEGER NOT NULL REFERENCES local_government_areas(id) ON DELETE RESTRICT,
      code TEXT NOT NULL,
      name TEXT NOT NULL,
      center_lat REAL,
      center_lng REAL,
      data_source TEXT NOT NULL DEFAULT 'E-Mora Internal Record',
      verification_status TEXT NOT NULL DEFAULT 'unverified',
      created_at TEXT NOT NULL,
      UNIQUE (lga_id, code)
    );

    CREATE TABLE IF NOT EXISTS polling_units (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      ward_id INTEGER NOT NULL REFERENCES wards(id) ON DELETE RESTRICT,
      code TEXT NOT NULL,
      name TEXT NOT NULL,
      latitude REAL,
      longitude REAL,
      location_notes TEXT,
      data_source TEXT NOT NULL DEFAULT 'E-Mora Internal Record',
      verification_status TEXT NOT NULL DEFAULT 'unverified',
      is_active INTEGER NOT NULL DEFAULT 1,
      created_at TEXT NOT NULL,
      UNIQUE (ward_id, code)
    );

    CREATE INDEX IF NOT EXISTS pu_ward_idx ON polling_units(ward_id);

    CREATE TABLE IF NOT EXISTS users (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      public_id TEXT NOT NULL UNIQUE,
      name TEXT NOT NULL,
      email TEXT NOT NULL UNIQUE,
      phone TEXT,
      password_hash TEXT NOT NULL,
      role TEXT NOT NULL,
      account_status TEXT NOT NULL DEFAULT 'active',
      assigned_state_id INTEGER REFERENCES states(id),
      assigned_lga_id INTEGER REFERENCES local_government_areas(id),
      assigned_ward_id INTEGER REFERENCES wards(id),
      failed_login_attempts INTEGER NOT NULL DEFAULT 0,
      locked_until TEXT,
      expires_at TEXT,
      last_login_at TEXT,
      last_login_ip TEXT,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS auth_tokens (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
      token_hash TEXT NOT NULL UNIQUE,
      device_name TEXT,
      expires_at TEXT NOT NULL,
      last_used_at TEXT,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS login_histories (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      user_id INTEGER REFERENCES users(id) ON DELETE SET NULL,
      email TEXT NOT NULL,
      ip_address TEXT,
      user_agent TEXT,
      succeeded INTEGER NOT NULL DEFAULT 0,
      failure_reason TEXT,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS observer_profiles (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      public_id TEXT NOT NULL UNIQUE,
      user_id INTEGER NOT NULL UNIQUE REFERENCES users(id) ON DELETE CASCADE,
      observer_code TEXT NOT NULL UNIQUE,
      state_id INTEGER NOT NULL REFERENCES states(id),
      lga_id INTEGER NOT NULL REFERENCES local_government_areas(id),
      ward_id INTEGER REFERENCES wards(id),
      polling_unit_id INTEGER REFERENCES polling_units(id),
      coordinator_user_id INTEGER REFERENCES users(id),
      training_status TEXT NOT NULL DEFAULT 'completed',
      operational_status TEXT NOT NULL DEFAULT 'active',
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS incident_categories (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      slug TEXT NOT NULL UNIQUE,
      name TEXT NOT NULL,
      description TEXT,
      default_severity TEXT NOT NULL DEFAULT 'medium',
      default_sla_minutes INTEGER NOT NULL DEFAULT 60,
      requires_legal_review INTEGER NOT NULL DEFAULT 0,
      is_active INTEGER NOT NULL DEFAULT 1
    );

    CREATE TABLE IF NOT EXISTS observations (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      public_id TEXT NOT NULL UNIQUE,
      client_uuid TEXT NOT NULL UNIQUE,
      user_id INTEGER NOT NULL REFERENCES users(id),
      observer_profile_id INTEGER REFERENCES observer_profiles(id),
      state_id INTEGER NOT NULL REFERENCES states(id),
      lga_id INTEGER NOT NULL REFERENCES local_government_areas(id),
      ward_id INTEGER REFERENCES wards(id),
      polling_unit_id INTEGER REFERENCES polling_units(id),
      category TEXT NOT NULL,
      urgency TEXT NOT NULL DEFAULT 'low',
      description TEXT NOT NULL,
      original_captured_at TEXT NOT NULL,
      received_at TEXT NOT NULL,
      latitude REAL,
      longitude REAL,
      location_consent_granted INTEGER NOT NULL DEFAULT 0,
      verification_status TEXT NOT NULL DEFAULT 'submitted',
      is_internal_non_official INTEGER NOT NULL DEFAULT 1,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS incidents (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      public_id TEXT NOT NULL UNIQUE,
      reference_code TEXT NOT NULL UNIQUE,
      client_uuid TEXT NOT NULL UNIQUE,
      incident_category_id INTEGER NOT NULL REFERENCES incident_categories(id),
      reporter_user_id INTEGER NOT NULL REFERENCES users(id),
      observer_profile_id INTEGER REFERENCES observer_profiles(id),
      state_id INTEGER NOT NULL REFERENCES states(id),
      lga_id INTEGER NOT NULL REFERENCES local_government_areas(id),
      ward_id INTEGER REFERENCES wards(id),
      polling_unit_id INTEGER REFERENCES polling_units(id),
      title TEXT NOT NULL,
      description TEXT NOT NULL,
      severity TEXT NOT NULL DEFAULT 'medium',
      lifecycle_status TEXT NOT NULL DEFAULT 'submitted',
      verification_status TEXT NOT NULL DEFAULT 'submitted',
      people_affected_aggregate INTEGER DEFAULT 0,
      immediate_safety_concern INTEGER NOT NULL DEFAULT 0,
      requested_response TEXT,
      latitude REAL,
      longitude REAL,
      location_consent_granted INTEGER NOT NULL DEFAULT 0,
      original_reported_at TEXT NOT NULL,
      received_at TEXT NOT NULL,
      sla_due_at TEXT,
      resolved_at TEXT,
      resolution_notes TEXT,
      resolved_by_user_id INTEGER REFERENCES users(id),
      closure_approved_by INTEGER REFERENCES users(id),
      closure_approved_at TEXT,
      is_internal_non_official INTEGER NOT NULL DEFAULT 1,
      ai_advisory_json TEXT,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS incident_comments (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      incident_id INTEGER NOT NULL REFERENCES incidents(id) ON DELETE CASCADE,
      user_id INTEGER NOT NULL REFERENCES users(id),
      visibility TEXT NOT NULL DEFAULT 'internal',
      body TEXT NOT NULL,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS incident_status_histories (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      incident_id INTEGER NOT NULL REFERENCES incidents(id) ON DELETE CASCADE,
      changed_by_user_id INTEGER NOT NULL REFERENCES users(id),
      from_lifecycle_status TEXT,
      to_lifecycle_status TEXT NOT NULL,
      from_verification_status TEXT,
      to_verification_status TEXT NOT NULL,
      reason TEXT,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS emergency_alerts (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      public_id TEXT NOT NULL UNIQUE,
      incident_id INTEGER NOT NULL REFERENCES incidents(id) ON DELETE CASCADE,
      reporter_user_id INTEGER NOT NULL REFERENCES users(id),
      observer_profile_id INTEGER REFERENCES observer_profiles(id),
      state_id INTEGER NOT NULL REFERENCES states(id),
      lga_id INTEGER NOT NULL REFERENCES local_government_areas(id),
      ward_id INTEGER REFERENCES wards(id),
      polling_unit_id INTEGER REFERENCES polling_units(id),
      emergency_type TEXT NOT NULL,
      priority TEXT NOT NULL DEFAULT 'emergency',
      status TEXT NOT NULL DEFAULT 'active',
      summary TEXT NOT NULL,
      latitude REAL,
      longitude REAL,
      location_consent_granted INTEGER NOT NULL DEFAULT 0,
      triggered_at TEXT NOT NULL,
      acknowledged_by_user_id INTEGER REFERENCES users(id),
      acknowledged_at TEXT,
      acknowledgment_notes TEXT,
      is_internal_non_official INTEGER NOT NULL DEFAULT 1,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS notifications (
      id TEXT PRIMARY KEY,
      user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
      title TEXT NOT NULL,
      body TEXT NOT NULL,
      severity TEXT NOT NULL DEFAULT 'info',
      read_at TEXT,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS evidence_files (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      public_id TEXT NOT NULL UNIQUE,
      client_uuid TEXT NOT NULL UNIQUE,
      uploader_user_id INTEGER NOT NULL REFERENCES users(id),
      incident_id INTEGER REFERENCES incidents(id),
      state_id INTEGER NOT NULL REFERENCES states(id),
      lga_id INTEGER NOT NULL REFERENCES local_government_areas(id),
      ward_id INTEGER REFERENCES wards(id),
      original_filename TEXT NOT NULL,
      stored_path TEXT NOT NULL,
      mime_type TEXT NOT NULL,
      size_bytes INTEGER NOT NULL,
      sha256_hash TEXT NOT NULL,
      description TEXT NOT NULL,
      captured_at TEXT NOT NULL,
      is_internal_non_official INTEGER NOT NULL DEFAULT 1,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS evidence_custody_logs (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      evidence_file_id INTEGER NOT NULL REFERENCES evidence_files(id) ON DELETE CASCADE,
      actor_user_id INTEGER NOT NULL REFERENCES users(id),
      action TEXT NOT NULL,
      sha256_at_event TEXT NOT NULL,
      ip_address TEXT,
      notes TEXT,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS result_document_submissions (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      public_id TEXT NOT NULL UNIQUE,
      submitted_by_user_id INTEGER NOT NULL REFERENCES users(id),
      state_id INTEGER NOT NULL REFERENCES states(id),
      lga_id INTEGER NOT NULL REFERENCES local_government_areas(id),
      ward_id INTEGER NOT NULL REFERENCES wards(id),
      polling_unit_id INTEGER NOT NULL REFERENCES polling_units(id),
      election_type TEXT NOT NULL,
      accredited_voters_observed INTEGER NOT NULL DEFAULT 0,
      total_valid_votes_observed INTEGER NOT NULL DEFAULT 0,
      party_tallies_json TEXT NOT NULL,
      verification_status TEXT NOT NULL DEFAULT 'submitted',
      discrepancy_flag INTEGER NOT NULL DEFAULT 0,
      discrepancy_notes TEXT,
      reviewed_by_user_id INTEGER REFERENCES users(id),
      reviewed_at TEXT,
      is_internal_non_official INTEGER NOT NULL DEFAULT 1,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS chat_channels (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      public_id TEXT NOT NULL UNIQUE,
      slug TEXT NOT NULL UNIQUE,
      name TEXT NOT NULL,
      description TEXT,
      state_id INTEGER REFERENCES states(id),
      is_active INTEGER NOT NULL DEFAULT 1,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS chat_messages (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      public_id TEXT NOT NULL UNIQUE,
      chat_channel_id INTEGER NOT NULL REFERENCES chat_channels(id) ON DELETE CASCADE,
      user_id INTEGER NOT NULL REFERENCES users(id),
      reply_to_message_id INTEGER REFERENCES chat_messages(id) ON DELETE SET NULL,
      topic TEXT NOT NULL DEFAULT 'general',
      body TEXT NOT NULL,
      is_pinned INTEGER NOT NULL DEFAULT 0,
      is_moderated_hidden INTEGER NOT NULL DEFAULT 0,
      moderated_by_user_id INTEGER REFERENCES users(id),
      moderation_reason TEXT,
      is_internal_non_official INTEGER NOT NULL DEFAULT 1,
      created_at TEXT NOT NULL
    );

    CREATE INDEX IF NOT EXISTS chat_msg_chan_id_idx ON chat_messages(chat_channel_id, id);

    CREATE TABLE IF NOT EXISTS operational_announcements (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      title TEXT NOT NULL,
      body TEXT NOT NULL,
      severity TEXT NOT NULL DEFAULT 'info',
      target_state_id INTEGER REFERENCES states(id),
      published_by_user_id INTEGER NOT NULL REFERENCES users(id),
      published_at TEXT NOT NULL,
      created_at TEXT NOT NULL
    );

    CREATE TABLE IF NOT EXISTS audit_logs (
      id INTEGER PRIMARY KEY AUTOINCREMENT,
      user_id INTEGER REFERENCES users(id),
      action TEXT NOT NULL,
      auditable_type TEXT,
      auditable_id INTEGER,
      before_json TEXT,
      after_json TEXT,
      ip_address TEXT,
      prev_hash TEXT NOT NULL,
      entry_hash TEXT NOT NULL UNIQUE,
      created_at TEXT NOT NULL
    );
  `);

  return db;
}

module.exports = { createDatabase };
